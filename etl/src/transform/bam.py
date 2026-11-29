"""Transform cleaned Deal-to-Cash tables into append-only BAM stage events and deal summaries."""

from __future__ import annotations

import json
import logging
from datetime import date
from typing import Any, Optional

import pandas as pd

from src.config import STAGE_DEFINITIONS, TABLE_NAMES

logger = logging.getLogger(__name__)


def _to_json_safe(val: Any) -> Any:
    """Convert pandas/date values into JSON-serializable primitives."""
    if val is None or (isinstance(val, float) and pd.isna(val)):
        return None
    if isinstance(val, date):
        return val.isoformat()
    if hasattr(val, "item"):
        return val.item()
    return val


def _row_payload(row: pd.Series, exclude: set[str]) -> str:
    """Serialize non-excluded row fields into a compact JSON string."""
    payload = {
        k: _to_json_safe(v)
        for k, v in row.items()
        if k not in exclude and _to_json_safe(v) is not None
    }
    return json.dumps(payload, sort_keys=True)


def _build_deal_lookup(tables: dict[str, pd.DataFrame]) -> tuple[dict[str, str], dict[str, str]]:
    """Build lookup maps: poNumber -> dealId and invoiceNumber -> dealId."""
    po_to_deal: dict[str, str] = {}
    po_df = tables.get("purchase_orders")
    if po_df is not None:
        for _, row in po_df.iterrows():
            po_num = _to_json_safe(row.get("poNumber"))
            deal_id = _to_json_safe(row.get("dealId"))
            if po_num and deal_id:
                po_to_deal[str(po_num)] = str(deal_id)

    inv_to_deal: dict[str, str] = {}
    inv_df = tables.get("invoices")
    if inv_df is not None:
        for _, row in inv_df.iterrows():
            inv_num = _to_json_safe(row.get("invoiceNumber"))
            deal_id = _to_json_safe(row.get("dealId"))
            if inv_num and deal_id:
                inv_to_deal[str(inv_num)] = str(deal_id)

    return po_to_deal, inv_to_deal


def _resolve_deal_id(
    table_name: str,
    row: pd.Series,
    po_to_deal: dict[str, str],
    inv_to_deal: dict[str, str],
) -> Optional[str]:
    """Resolve the root dealId for any stage record."""
    if "dealId" in row and _to_json_safe(row["dealId"]):
        return str(row["dealId"])
    if table_name == "receiving_reports":
        po_num = _to_json_safe(row.get("poNumber"))
        return po_to_deal.get(str(po_num)) if po_num else None
    if table_name in {"deliveries", "payments"}:
        inv_num = _to_json_safe(row.get("invoiceNumber"))
        return inv_to_deal.get(str(inv_num)) if inv_num else None
    return None


def _extract_event_date(table_name: str, row: pd.Series) -> Optional[str]:
    """Pick the most relevant stage date in ISO format."""
    date_cols = {
        "receiving_reports": ("receivedDate",),
        "deliveries": ("scheduleDate",),
        "payments": ("latestPaymentDate", "paidAt", "dueDate"),
    }.get(table_name, ())
    for col in date_cols:
        val = _to_json_safe(row.get(col))
        if val:
            return str(val)
    return None


def _extract_event_amount(table_name: str, row: pd.Series) -> Optional[float]:
    """Pick the primary monetary amount for a stage event."""
    col = {
        "reviews": "total",
        "invoices": "total",
        "payments": "paidAmount",
    }.get(table_name)
    if not col:
        return None
    val = _to_json_safe(row.get(col))
    return float(val) if val is not None else None


def _extract_event_status(table_name: str, row: pd.Series) -> Optional[str]:
    """Pick a meaningful stage status."""
    if "status" in row and _to_json_safe(row["status"]):
        return str(row["status"])
    if table_name == "reviews":
        return "Approved" if _to_json_safe(row.get("approvedBy")) else "Validated"
    if table_name == "invoices":
        return str(_to_json_safe(row.get("vatType")) or "Issued")
    if table_name == "payments":
        unpaid = _to_json_safe(row.get("unpaidAmount"))
        paid = _to_json_safe(row.get("paidAmount"))
        if unpaid is not None and float(unpaid) == 0.0:
            return "Paid"
        if paid is not None and float(paid) > 0.0:
            return "Partial"
        return "Unpaid"
    return None


def build_bam_outputs(
    tables: dict[str, pd.DataFrame],
) -> tuple[pd.DataFrame, pd.DataFrame]:
    """Build append-only bam_stage_events and read-optimized bam_deal_summary."""
    po_to_deal, inv_to_deal = _build_deal_lookup(tables)

    events: list[dict[str, Any]] = []
    for table_name in TABLE_NAMES:
        df = tables.get(table_name)
        if df is None or df.empty:
            continue
        stage_order, stage_name, pk_col = STAGE_DEFINITIONS[table_name]

        for _, row in df.iterrows():
            entity_id = _to_json_safe(row.get(pk_col))
            deal_id = _resolve_deal_id(table_name, row, po_to_deal, inv_to_deal)
            if not entity_id or not deal_id:
                continue

            events.append(
                {
                    "event_id": f"{deal_id}::{stage_name}::{entity_id}",
                    "deal_id": deal_id,
                    "stage_order": stage_order,
                    "stage_name": stage_name,
                    "source_table": table_name,
                    "entity_id": str(entity_id),
                    "status": _extract_event_status(table_name, row),
                    "event_date": _extract_event_date(table_name, row),
                    "amount": _extract_event_amount(table_name, row),
                    "details_json": _row_payload(row, exclude={"_source_row"}),
                }
            )

    events_df = pd.DataFrame(events)
    if not events_df.empty:
        events_df = (
            events_df.drop_duplicates(subset=["event_id"], keep="first")
            .sort_values(["deal_id", "stage_order", "entity_id"])
            .reset_index(drop=True)
        )

    summary_df = _build_deal_summary(tables, events_df)
    logger.info(
        "Transformed BAM outputs: %d stage events across %d deals",
        len(events_df),
        len(summary_df),
    )
    return events_df, summary_df


def _build_deal_summary(
    tables: dict[str, pd.DataFrame],
    events_df: pd.DataFrame,
) -> pd.DataFrame:
    """Project current stage and financial summary per deal without mutating stage events."""
    deals_df = tables.get("deals", pd.DataFrame())
    if deals_df.empty or events_df.empty:
        return pd.DataFrame()

    deal_meta = deals_df.set_index("dealId", drop=False)
    invoices_df = tables.get("invoices", pd.DataFrame())
    payments_df = tables.get("payments", pd.DataFrame())

    inv_by_deal = (
        invoices_df.groupby("dealId")["total"].sum().to_dict()
        if not invoices_df.empty and "dealId" in invoices_df.columns
        else {}
    )
    inv_to_deal = _build_deal_lookup(tables)[1]

    paid_by_deal: dict[str, float] = {}
    unpaid_by_deal: dict[str, float] = {}
    if not payments_df.empty:
        for _, p_row in payments_df.iterrows():
            inv_num = _to_json_safe(p_row.get("invoiceNumber"))
            deal_id = inv_to_deal.get(str(inv_num)) if inv_num else None
            if not deal_id:
                continue
            paid = _to_json_safe(p_row.get("paidAmount"))
            if paid is None:
                paid = _to_json_safe(p_row.get("amount"))
            unpaid = _to_json_safe(p_row.get("unpaidAmount"))
            if paid is not None:
                paid_by_deal[deal_id] = round(paid_by_deal.get(deal_id, 0.0) + float(paid), 2)
            if unpaid is not None:
                unpaid_by_deal[deal_id] = round(unpaid_by_deal.get(deal_id, 0.0) + float(unpaid), 2)

    summaries: list[dict[str, Any]] = []
    for deal_id, grp in events_df.groupby("deal_id", sort=True):
        grp_sorted = grp.sort_values("stage_order")
        latest = grp_sorted.iloc[-1]
        stage_map = {row["source_table"]: row["entity_id"] for _, row in grp_sorted.iterrows()}
        stages_completed = " -> ".join(grp_sorted["stage_name"].tolist())
        unique_stages = int(grp_sorted["stage_order"].nunique())

        meta = deal_meta.loc[deal_id] if deal_id in deal_meta.index else None
        if isinstance(meta, pd.DataFrame):
            meta = meta.iloc[0]

        summaries.append(
            {
                "deal_id": deal_id,
                "client_id": _to_json_safe(meta.get("clientId")) if meta is not None else None,
                "order_number": _to_json_safe(meta.get("orderNumber")) if meta is not None else None,
                "current_stage_order": int(latest["stage_order"]),
                "current_stage_name": str(latest["stage_name"]),
                "stages_completed": stages_completed,
                "stage_count": unique_stages,
                "is_complete": unique_stages == len(TABLE_NAMES),
                "deal_status": _to_json_safe(meta.get("status")) if meta is not None else None,
                "po_number": stage_map.get("purchase_orders"),
                "rr_number": stage_map.get("receiving_reports"),
                "invoice_number": stage_map.get("invoices"),
                "delivery_id": stage_map.get("deliveries"),
                "payment_id": stage_map.get("payments"),
                "invoiced_total": _to_json_safe(inv_by_deal.get(deal_id)),
                "paid_amount": paid_by_deal.get(deal_id),
                "unpaid_amount": unpaid_by_deal.get(deal_id),
            }
        )

    return pd.DataFrame(summaries)


def transform_all(
    cleaned_tables: dict[str, pd.DataFrame],
) -> dict[str, Any]:
    """Arrange cleaned tables into BAM stage tables, stage events, and deal summaries."""
    events_df, summary_df = build_bam_outputs(cleaned_tables)
    return {
        "tables": cleaned_tables,
        "bam_stage_events": events_df,
        "bam_deal_summary": summary_df,
    }
