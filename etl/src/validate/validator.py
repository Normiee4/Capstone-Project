"""Schema, business-rule, math, and referential-integrity validation with a Rejection Ledger."""

from __future__ import annotations

import json
import logging
from datetime import datetime, timezone
from typing import Any, Optional

import pandas as pd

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
    TABLE_NAMES,
    TAX_RATES,
)
from src.transform.bam import build_bam_outputs

logger = logging.getLogger(__name__)

_REQUIRED_FIELDS: dict[str, tuple[str, ...]] = {
    "deals": ("dealId", "clientId", "status"),
    "reviews": ("dealId", "total"),
    "purchase_orders": ("poNumber", "dealId"),
    "receiving_reports": ("rrNumber", "poNumber"),
    "invoices": ("invoiceNumber", "dealId", "total"),
    "deliveries": ("deliveryId", "invoiceNumber"),
    "payments": ("paymentId", "invoiceNumber", "amount"),
}

_ENUM_CHECKS: dict[str, dict[str, set[str]]] = {
    "deals": {"status": set(CANONICAL_STATUSES["deals"])},
    "reviews": {
        "terms": set(CANONICAL_TERMS),
        "paymentMode": set(CANONICAL_MODES),
        "taxProfile": set(TAX_RATES.keys()),
    },
    "purchase_orders": {
        "sourceType": set(CANONICAL_SOURCE_TYPES),
        "status": set(CANONICAL_STATUSES["purchase_orders"]),
    },
    "receiving_reports": {"status": set(CANONICAL_STATUSES["receiving_reports"])},
    "invoices": {"vatType": set(CANONICAL_VAT_TYPES)},
    "deliveries": {
        "slot": set(CANONICAL_SLOTS),
        "status": set(CANONICAL_STATUSES["deliveries"]),
    },
    "payments": {
        "method": set(CANONICAL_MODES),
        "has2307": set(CANONICAL_YN),
        "creditTerms": set(CANONICAL_TERMS),
    },
}

_NON_NEGATIVE_FIELDS: dict[str, tuple[str, ...]] = {
    "reviews": ("total",),
    "invoices": ("withholding", "total"),
    "payments": ("amount", "paidAmount", "unpaidAmount", "appliedTaxes"),
}

# Foreign key checks: table -> (fk_col, parent_table, parent_pk_col)
_FK_CHECKS: dict[str, tuple[str, str, str]] = {
    "reviews": ("dealId", "deals", "dealId"),
    "purchase_orders": ("dealId", "deals", "dealId"),
    "invoices": ("dealId", "deals", "dealId"),
    "receiving_reports": ("poNumber", "purchase_orders", "poNumber"),
    "deliveries": ("invoiceNumber", "invoices", "invoiceNumber"),
    "payments": ("invoiceNumber", "invoices", "invoiceNumber"),
}


def _is_missing(val: Any) -> bool:
    return val is None or (isinstance(val, float) and pd.isna(val)) or str(val).strip() == ""


def _serialize_row(row: pd.Series) -> str:
    data = {}
    for k, v in row.items():
        if k == "_source_row":
            continue
        if _is_missing(v):
            data[k] = None
        elif hasattr(v, "isoformat"):
            data[k] = v.isoformat()
        elif hasattr(v, "item"):
            data[k] = v.item()
        else:
            data[k] = v
    return json.dumps(data, sort_keys=True)


def _make_rejection(
    table_name: str,
    record_id: str,
    source_row: Optional[int],
    rule_id: str,
    error_category: str,
    field_name: str,
    raw_value: Any,
    reason: str,
    row: pd.Series,
    detected_at: str,
) -> dict[str, Any]:
    return {
        "table_name": table_name,
        "record_id": record_id,
        "source_row": source_row,
        "rule_id": rule_id,
        "error_category": error_category,
        "field_name": field_name,
        "raw_value": None if _is_missing(raw_value) else str(raw_value),
        "reason": reason,
        "detected_at": detected_at,
        "raw_record_json": _serialize_row(row),
    }


def validate_table(
    table_name: str,
    df: pd.DataFrame,
    valid_parent_keys: Optional[dict[str, set[str]]] = None,
    deal_expected_totals: Optional[dict[str, float]] = None,
) -> tuple[pd.DataFrame, list[dict[str, Any]]]:
    """Validate a single cleaned table, returning (valid_df, rejection_entries)."""
    if df.empty:
        return df.copy(), []

    pk_col = STAGE_DEFINITIONS[table_name][2]
    detected_at = datetime.now(timezone.utc).isoformat()
    rejections: list[dict[str, Any]] = []
    valid_mask: list[bool] = []

    for idx, row in df.iterrows():
        row_rejections: list[dict[str, Any]] = []
        pk_val = row.get(pk_col)
        record_id = str(pk_val) if not _is_missing(pk_val) else f"ROW_{idx}"
        source_row = int(row["_source_row"]) if "_source_row" in row and not _is_missing(row["_source_row"]) else None

        # 1. Required fields
        for req_col in _REQUIRED_FIELDS.get(table_name, ()):
            if req_col in row and _is_missing(row[req_col]):
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "REQ_001", "MISSING_REQUIRED_FIELD", req_col, row.get(req_col),
                        f"Required field '{req_col}' is missing or null.", row, detected_at,
                    )
                )

        # 2. Enum checks (on non-null values)
        for enum_col, allowed in _ENUM_CHECKS.get(table_name, {}).items():
            val = row.get(enum_col)
            if not _is_missing(val) and str(val) not in allowed:
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "ENUM_001", "INVALID_ENUM", enum_col, val,
                        f"Value '{val}' is not in allowed set {sorted(allowed)}.", row, detected_at,
                    )
                )

        # 3. Item & Quantity checks
        if "items" in row and not _is_missing(row["items"]):
            item_name = row.get("itemName")
            qty = row.get("quantity")
            if _is_missing(item_name) or str(item_name) not in ITEMS_CATALOG:
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "ITEM_001", "INVALID_ITEM", "items", row.get("items"),
                        f"Could not map '{row.get('items')}' to a known catalog item.", row, detected_at,
                    )
                )
            if _is_missing(qty) or float(qty) <= 0:
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "QTY_001", "INVALID_QUANTITY", "quantity", qty,
                        f"Quantity must be > 0 (got {qty!r} from '{row.get('items')}').", row, detected_at,
                    )
                )

        # 4. Non-negative monetary checks
        for money_col in _NON_NEGATIVE_FIELDS.get(table_name, ()):
            val = row.get(money_col)
            if not _is_missing(val) and float(val) < 0:
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "AMT_001", "NEGATIVE_AMOUNT", money_col, val,
                        f"Monetary field '{money_col}' cannot be negative ({val}).", row, detected_at,
                    )
                )

        # 5. Total math consistency checks
        if table_name == "invoices" and not _is_missing(row.get("total")):
            qty = row.get("quantity")
            unit_price = row.get("unitPrice")
            if not _is_missing(qty) and float(qty) > 0 and not _is_missing(unit_price):
                expected = round(float(qty) * float(unit_price), 2)
                actual = round(float(row["total"]), 2)
                if abs(actual - expected) > 0.01:
                    row_rejections.append(
                        _make_rejection(
                            table_name, record_id, source_row,
                            "MATH_001", "TOTAL_MISMATCH", "total", actual,
                            f"Invoice total {actual:.2f} != expected {expected:.2f} ({int(qty)} x {unit_price:.2f}).",
                            row, detected_at,
                        )
                    )

        if table_name == "reviews" and deal_expected_totals and not _is_missing(row.get("total")):
            deal_id = row.get("dealId")
            if not _is_missing(deal_id) and str(deal_id) in deal_expected_totals:
                expected = deal_expected_totals[str(deal_id)]
                actual = round(float(row["total"]), 2)
                if abs(actual - expected) > 0.01:
                    row_rejections.append(
                        _make_rejection(
                            table_name, record_id, source_row,
                            "MATH_002", "TOTAL_MISMATCH", "total", actual,
                            f"Review total {actual:.2f} != deal expected {expected:.2f}.",
                            row, detected_at,
                        )
                    )

        if table_name == "payments":
            amt = row.get("amount")
            paid_amt = row.get("paidAmount")
            if not _is_missing(amt) and not _is_missing(paid_amt) and abs(float(amt) - float(paid_amt)) > 0.01:
                row_rejections.append(
                    _make_rejection(
                        table_name, record_id, source_row,
                        "MATH_003", "PAYMENT_MISMATCH", "paidAmount", paid_amt,
                        f"Payment amount {float(amt):.2f} != paidAmount {float(paid_amt):.2f}.",
                        row, detected_at,
                    )
                )

        # 6. Referential integrity check
        if valid_parent_keys and table_name in _FK_CHECKS:
            fk_col, parent_table, _ = _FK_CHECKS[table_name]
            fk_val = row.get(fk_col)
            if not _is_missing(fk_val):
                allowed_parents = valid_parent_keys.get(parent_table, set())
                if str(fk_val) not in allowed_parents:
                    row_rejections.append(
                        _make_rejection(
                            table_name, record_id, source_row,
                            "FK_001", "ORPHAN_FOREIGN_KEY", fk_col, fk_val,
                            f"Foreign key {fk_col}='{fk_val}' does not reference a valid {parent_table} record.",
                            row, detected_at,
                        )
                    )

        if row_rejections:
            rejections.extend(row_rejections)
            valid_mask.append(False)
        else:
            valid_mask.append(True)

    valid_df = df.loc[valid_mask].reset_index(drop=True)
    return valid_df, rejections


def validate_all(transformed: dict[str, Any]) -> dict[str, Any]:
    """Validate all tables in stage order, build the Rejection Ledger, and refresh BAM outputs."""
    tables: dict[str, pd.DataFrame] = transformed["tables"]
    valid_tables: dict[str, pd.DataFrame] = {}
    valid_keys: dict[str, set[str]] = {}
    all_rejections: list[dict[str, Any]] = []
    deal_expected_totals: dict[str, float] = {}

    for table_name in TABLE_NAMES:
        df = tables.get(table_name, pd.DataFrame())
        valid_df, rejections = validate_table(
            table_name=table_name,
            df=df,
            valid_parent_keys=valid_keys,
            deal_expected_totals=deal_expected_totals,
        )
        valid_tables[table_name] = valid_df
        all_rejections.extend(rejections)

        pk_col = STAGE_DEFINITIONS[table_name][2]
        if not valid_df.empty and pk_col in valid_df.columns:
            valid_keys[table_name] = {
                str(v) for v in valid_df[pk_col].tolist() if not _is_missing(v)
            }
        else:
            valid_keys[table_name] = set()

        if table_name == "deals" and not valid_df.empty:
            for _, d_row in valid_df.iterrows():
                qty = d_row.get("quantity")
                price = d_row.get("unitPrice")
                if not _is_missing(qty) and not _is_missing(price) and float(qty) > 0:
                    deal_expected_totals[str(d_row["dealId"])] = round(float(qty) * float(price), 2)

        logger.info(
            "Validated %s: %d valid, %d rejection entries",
            table_name,
            len(valid_df),
            len(rejections),
        )

    ledger_df = pd.DataFrame(all_rejections)
    # Re-project BAM outputs strictly from validated tables so no quarantined records leak in
    bam_stage_events, bam_deal_summary = build_bam_outputs(valid_tables)

    return {
        "valid_tables": valid_tables,
        "bam_stage_events": bam_stage_events,
        "bam_deal_summary": bam_deal_summary,
        "rejection_ledger": ledger_df,
    }
