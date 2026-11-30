"""Pure normalization helpers for nulls, IDs, typos, currency, dates, and item text."""

from __future__ import annotations

import difflib
import re
from datetime import date, datetime
from typing import Any, Iterable, Optional

from src.config import ITEMS_CATALOG, NULL_SENTINELS

WORD_NUMBERS: dict[str, int] = {
    "zero": 0,
    "one": 1,
    "two": 2,
    "three": 3,
    "four": 4,
    "five": 5,
    "six": 6,
    "seven": 7,
    "eight": 8,
    "nine": 9,
    "ten": 10,
}

DATE_FORMATS: tuple[str, ...] = (
    "%Y-%m-%d",
    "%d/%m/%Y",
    "%b %d, %Y",
    "%d-%b-%y",
    "%B %d, %Y",
)

# Regex patterns matching the 4 free-text item formats + receiving_reports format
_ITEM_PATTERNS: tuple[re.Pattern[str], ...] = (
    # "{qty} pcs {name} @ {price}"
    re.compile(r"^\s*(?P<qty>[^ ]+)\s+pcs\s+(?P<name>.+?)\s*@\s*(?:P|PHP|₱)?\s*(?P<price>[\d,]+(?:\.\d+)?)\s*$", re.IGNORECASE),
    # "{qty}x {name} ({price} each)" (tolerates transposed spaces like "45 0each")
    re.compile(r"^\s*(?P<qty>[^ ]+?)x\s+(?P<name>.+?)\s*\(\s*(?:P|PHP|₱)?\s*(?P<price>[\d,\s]+(?:\.\d+)?)\s*each\s*\)\s*$", re.IGNORECASE),
    # "{name} x{qty} @ P{price}"
    re.compile(r"^\s*(?P<name>.+?)\s+x(?P<qty>[^ ]+)\s*@\s*(?:P|PHP|₱)?\s*(?P<price>[\d,]+(?:\.\d+)?)\s*$", re.IGNORECASE),
    # "{name} - {qty} units"
    re.compile(r"^\s*(?P<name>.+?)\s*-\s*(?P<qty>-?\d+|[a-zA-Z]+)\s+units\s*$", re.IGNORECASE),
    # "{name} x{qty}" (receiving_reports)
    re.compile(r"^\s*(?P<name>.+?)\s+x(?P<qty>-?\d+|[a-zA-Z]+)\s*$", re.IGNORECASE),
)


def clean_null(value: Any) -> Optional[str]:
    """Convert sentinel blanks ('', 'N/A', 'null', '-', None) to None; strip otherwise."""
    if value is None:
        return None
    if isinstance(value, float) and str(value) == "nan":
        return None
    text = re.sub(r"\s+", " ", str(value)).strip()
    if text.lower() in NULL_SENTINELS:
        return None
    return text


def normalize_id(value: Any) -> Optional[str]:
    """Normalize identifier strings (uppercase, stripped, no internal spaces)."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None
    return re.sub(r"\s+", "", cleaned).upper()


def match_canonical(value: Any, choices: Iterable[str], cutoff: float = 0.72) -> Optional[str]:
    """Match a noisy/typo string against canonical choices using exact + fuzzy matching."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None

    choice_list = list(choices)
    lower_map = {c.lower(): c for c in choice_list}

    # Exact case-insensitive match
    if cleaned.lower() in lower_map:
        return lower_map[cleaned.lower()]

    # Compact match (handles spaces inserted/removed like "Net3 0" -> "Net 30")
    compact_map = {re.sub(r"\s+", "", c.lower()): c for c in choice_list}
    compact_val = re.sub(r"\s+", "", cleaned.lower())
    if compact_val in compact_map:
        return compact_map[compact_val]

    # Fuzzy match for character transpositions (e.g., "Cehck" -> "Check")
    matches = difflib.get_close_matches(cleaned.lower(), list(lower_map.keys()), n=1, cutoff=cutoff)
    if matches:
        return lower_map[matches[0]]

    return cleaned


def parse_money(value: Any) -> Optional[float]:
    """Parse dirty currency strings ('₱38,000.00', 'PHP 3,480.00', '228,000') to float."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None
    numeric = re.sub(r"(?i)php|₱|,|\s+", "", cleaned).strip()
    try:
        return round(float(numeric), 2)
    except ValueError:
        return None


def parse_date(value: Any) -> Optional[date]:
    """Parse multi-format date strings into a Python date object."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None

    # Normalize title case for uppercase month names like "OCT 10, 2026"
    normalized = cleaned.title() if cleaned.isupper() else cleaned
    for fmt in DATE_FORMATS:
        try:
            return datetime.strptime(normalized, fmt).date()
        except ValueError:
            continue
    return None


def _parse_quantity_token(token: str) -> Optional[int]:
    """Parse numeric or word quantity tokens (e.g., 'two' -> 2, '-2' -> -2)."""
    t = token.strip().lower()
    if t in WORD_NUMBERS:
        return WORD_NUMBERS[t]
    try:
        return int(float(t))
    except ValueError:
        return None


def parse_item_description(value: Any) -> tuple[Optional[str], Optional[int], Optional[float]]:
    """Extract (canonical_item_name, quantity, unit_price) from free-text item strings."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None, None, None

    for pattern in _ITEM_PATTERNS:
        m = pattern.match(cleaned)
        if not m:
            continue
        raw_name = m.group("name").strip()
        raw_qty = m.group("qty").strip()
        raw_price = m.groupdict().get("price")

        canonical_name = match_canonical(raw_name, ITEMS_CATALOG.keys(), cutoff=0.70)
        qty = _parse_quantity_token(raw_qty)
        price: Optional[float] = None
        if raw_price is not None:
            price = parse_money(raw_price)
        elif canonical_name in ITEMS_CATALOG:
            price = ITEMS_CATALOG[canonical_name]

        return canonical_name, qty, price

    return None, None, None


def clean_serial_numbers(value: Any) -> Optional[str]:
    """Normalize semicolon-delimited serial numbers."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None
    parts = [p.strip().upper() for p in cleaned.split(";") if p.strip()]
    return ";".join(parts) if parts else None


def clean_address(value: Any) -> Optional[str]:
    """Normalize street address casing and spacing."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None
    return cleaned.title() if cleaned.isupper() or cleaned.islower() else cleaned


def extract_history_date(value: Any) -> Optional[date]:
    """Extract the leading date from receiving_reports.history strings."""
    cleaned = clean_null(value)
    if cleaned is None:
        return None
    # Match everything before "receive..." (handles typos like "receive dagainst")
    m = re.match(r"^\s*(.+?)\s+r[a-z]+\s+", cleaned, re.IGNORECASE)
    if m:
        return parse_date(m.group(1))
    return None
