"""Table-level cleaning, normalization, and deduplication."""

from __future__ import annotations

import logging
from typing import Any, Callable

import pandas as pd

from src.clean.normalizers import (
    clean_address,
    clean_null,
    clean_serial_numbers,
    extract_history_date,
    match_canonical,
    normalize_id,
    parse_date,
    parse_item_description,
    parse_money,
)
from src.config import (
    CANONICAL_MODES,
    CANONICAL_SLOTS,
    CANONICAL_SOURCE_TYPES,
    CANONICAL_STATUSES,
    CANONICAL_TERMS,
    CANONICAL_VAT_TYPES,
    CANONICAL_YN,
    ITEMS_CATALOG,
    STAGE_DEFINITIONS,
    TAX_RATES,
)

logger = logging.getLogger(__name__)

ColumnCleaner = Callable[[Any], Any]

# Declarative per-table column cleaning specs
_TABLE_CLEANERS: dict[str, dict[str, ColumnCleaner]] = {
    "deals": {
        "dealId": normalize_id,
        "orderNumber": normalize_id,
        "clientId": normalize_id,
        "items": clean_null,
        "status": lambda v: match_canonical(v, CANONICAL_STATUSES["deals"]),
    },
    "reviews": {
        "dealId": normalize_id,
        "terms": lambda v: match_canonical(v, CANONICAL_TERMS),
        "paymentMode": lambda v: match_canonical(v, CANONICAL_MODES),
        "taxProfile": lambda v: match_canonical(v, TAX_RATES.keys()),
        "total": parse_money,
        "validatedBy": normalize_id,
        "approvedBy": normalize_id,
    },
    "purchase_orders": {
        "poNumber": normalize_id,
        "dealId": normalize_id,
        "supplierId": normalize_id,
        "items": clean_null,
        "sourceType": lambda v: match_canonical(v, CANONICAL_SOURCE_TYPES),
        "status": lambda v: match_canonical(v, CANONICAL_STATUSES["purchase_orders"]),
        "longDescription": lambda v: match_canonical(v, ITEMS_CATALOG.keys()),
    },
    "receiving_reports": {
        "rrNumber": normalize_id,
        "poNumber": normalize_id,
        "drNumber": normalize_id,
        "items": clean_null,
        "serialNumbers": clean_serial_numbers,
        "status": lambda v: match_canonical(v, CANONICAL_STATUSES["receiving_reports"]),
        "longDescription": lambda v: match_canonical(v, ITEMS_CATALOG.keys()),
        "history": clean_null,
    },
    "invoices": {
        "invoiceNumber": normalize_id,
        "dealId": normalize_id,
        "items": clean_null,
        "vatType": lambda v: match_canonical(v, CANONICAL_VAT_TYPES),
        "withholding": parse_money,
        "total": parse_money,
        "grossProfit": parse_money,
    },
    "deliveries": {
        "deliveryId": normalize_id,
        "invoiceNumber": normalize_id,
        "scheduleDate": parse_date,
        "slot": lambda v: match_canonical(v, CANONICAL_SLOTS),
        "address": clean_address,
        "status": lambda v: match_canonical(v, CANONICAL_STATUSES["deliveries"]),
    },
    "payments": {
        "paymentId": normalize_id,
        "invoiceNumber": normalize_id,
        "amount": parse_money,
        "method": lambda v: match_canonical(v, CANONICAL_MODES),
        "paidAt": parse_date,
        "dueDate": parse_date,
        "has2307": lambda v: match_canonical(v, CANONICAL_YN),
        "paidAmount": parse_money,
        "unpaidAmount": parse_money,
        "latestPaymentDate": parse_date,
        "appliedTaxes": parse_money,
        "salesman": normalize_id,
        "creditTerms": lambda v: match_canonical(v, CANONICAL_TERMS),
    },
}


def _enrich_parsed_items(df: pd.DataFrame, include_price: bool = True) -> pd.DataFrame:
    """Parse free-text 'items' column into structured itemName, quantity, and unitPrice."""
    if "items" not in df.columns:
        return df

    parsed = df["items"].map(parse_item_description)
    df["itemName"] = [p[0] for p in parsed]
    df["quantity"] = [p[1] for p in parsed]
    if include_price:
        df["unitPrice"] = [p[2] for p in parsed]
    return df


def clean_table(table_name: str, raw_df: pd.DataFrame) -> tuple[pd.DataFrame, dict[str, int]]:
    """Clean, normalize, enrich, and deduplicate a single table DataFrame."""
    if table_name not in _TABLE_CLEANERS:
        raise ValueError(f"Unknown table name: {table_name}")

    df = raw_df.copy()
    rows_in = len(df)

    # Apply column-specific cleaners
    for col, cleaner in _TABLE_CLEANERS[table_name].items():
        if col in df.columns:
            df[col] = df[col].map(cleaner)

    # Enrich structured item columns where applicable
    if table_name in {"deals", "purchase_orders", "invoices"}:
        df = _enrich_parsed_items(df, include_price=True)
    elif table_name == "receiving_reports":
        df = _enrich_parsed_items(df, include_price=False)
        if "history" in df.columns:
            df["receivedDate"] = df["history"].map(extract_history_date)

    # Deduplicate exact records (ignoring lineage column _source_row)
    data_cols = [c for c in df.columns if c != "_source_row"]
    before_dedup = len(df)
    df = df.drop_duplicates(subset=data_cols, keep="first").reset_index(drop=True)
    exact_dupes_removed = before_dedup - len(df)

    # Also deduplicate by primary key if duplicates remain after normalization
    pk_col = STAGE_DEFINITIONS[table_name][2]
    pk_dupes_removed = 0
    if pk_col in df.columns:
        before_pk = len(df)
        non_null_pk = df[pk_col].notna()
        deduped_valid_pk = df[non_null_pk].drop_duplicates(subset=[pk_col], keep="first")
        null_pk_rows = df[~non_null_pk]
        df = pd.concat([deduped_valid_pk, null_pk_rows], ignore_index=True)
        pk_dupes_removed = before_pk - len(df)

    stats = {
        "rows_in": rows_in,
        "exact_dupes_removed": exact_dupes_removed,
        "pk_dupes_removed": pk_dupes_removed,
        "rows_out": len(df),
    }
    logger.info("Cleaned %s: %s", table_name, stats)
    return df, stats


def clean_all(
    raw_tables: dict[str, pd.DataFrame],
) -> tuple[dict[str, pd.DataFrame], dict[str, dict[str, int]]]:
    """Clean all extracted tables and return cleaned DataFrames plus per-table stats."""
    cleaned: dict[str, pd.DataFrame] = {}
    stats: dict[str, dict[str, int]] = {}
    for table_name, raw_df in raw_tables.items():
        cleaned_df, table_stats = clean_table(table_name, raw_df)
        cleaned[table_name] = cleaned_df
        stats[table_name] = table_stats
    return cleaned, stats
