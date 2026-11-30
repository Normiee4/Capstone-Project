"""Unit tests for data cleaning and normalization helpers."""

from datetime import date

import pandas as pd

from src.clean.cleaner import clean_table
from src.clean.normalizers import (
    clean_null,
    match_canonical,
    normalize_id,
    parse_date,
    parse_item_description,
    parse_money,
)
from src.config import CANONICAL_MODES, CANONICAL_TERMS


def test_clean_null_sentinels() -> None:
    for raw in ["", "  ", "N/A", "null", "NULL", "-", None]:
        assert clean_null(raw) is None
    assert clean_null("  Agreed  ") == "Agreed"


def test_normalize_id() -> None:
    assert normalize_id("  si-2026-1031 ") == "SI-2026-1031"
    assert normalize_id("s-003") == "S-003"
    assert normalize_id("N/A") is None


def test_match_canonical_fixes_typos() -> None:
    assert match_canonical("Cehck", CANONICAL_MODES) == "Check"
    assert match_canonical("Net3 0", CANONICAL_TERMS) == "Net 30"
    assert match_canonical("  bank transfer ", CANONICAL_MODES) == "Bank Transfer"


def test_parse_money_formats() -> None:
    assert parse_money("₱38,000.00") == 38000.0
    assert parse_money("PHP 3,480.00") == 3480.0
    assert parse_money("228,000") == 228000.0
    assert parse_money("45 0") == 450.0
    assert parse_money("N/A") is None


def test_parse_date_formats() -> None:
    expected = date(2026, 10, 10)
    assert parse_date("2026-10-10") == expected
    assert parse_date("10/10/2026") == expected
    assert parse_date("OCT 10, 2026") == expected
    assert parse_date("10-Oct-26") == expected
    assert parse_date("-") is None


def test_parse_item_description_variants() -> None:
    assert parse_item_description("3 pcs Router AC1200 @ 2900") == ("Router AC1200", 3, 2900.0)
    assert parse_item_description("4x Laptop 14in i5 (38000 each)") == ("Laptop 14in i5", 4, 38000.0)
    assert parse_item_description("3x Wireless Mouse (45 0each)") == ("Wireless Mouse", 3, 450.0)
    assert parse_item_description("Wireless Mouse - two units") == ("Wireless Mouse", 2, 450.0)
    assert parse_item_description("Wireless Mouse - -2 units") == ("Wireless Mouse", -2, 450.0)
    assert parse_item_description("Toner Cartridge x9") == ("Toner Cartridge", 9, 2300.0)


def test_clean_table_deduplicates_exact_rows() -> None:
    raw = pd.DataFrame(
        [
            {"dealId": "D-1001", "orderNumber": "ORD-1", "clientId": "C001", "items": "2x UPS 650VA (3200 each)", "status": "Agreed", "_source_row": 1},
            {"dealId": "d-1001", "orderNumber": "ord-1", "clientId": "c001", "items": "2x UPS 650VA (3200 each)", "status": " agreed ", "_source_row": 2},
        ]
    )
    cleaned, stats = clean_table("deals", raw)
    assert len(cleaned) == 1
    assert stats["exact_dupes_removed"] == 1
