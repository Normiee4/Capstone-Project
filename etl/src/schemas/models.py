"""Pydantic schemas for normalized Deal-to-Cash records and BAM outputs."""

from __future__ import annotations

from datetime import date, datetime
from typing import Any, Optional

from pydantic import BaseModel, Field


class ParsedItem(BaseModel):
    """Structured representation parsed from free-text item descriptions."""

    item_name: str
    quantity: int
    unit_price: Optional[float] = None
    expected_total: Optional[float] = None


class DealRecord(BaseModel):
    dealId: str
    orderNumber: Optional[str] = None
    clientId: Optional[str] = None
    items: Optional[str] = None
    itemName: Optional[str] = None
    quantity: Optional[int] = None
    unitPrice: Optional[float] = None
    status: Optional[str] = None


class ReviewRecord(BaseModel):
    dealId: str
    terms: Optional[str] = None
    paymentMode: Optional[str] = None
    taxProfile: Optional[str] = None
    total: Optional[float] = None
    validatedBy: Optional[str] = None
    approvedBy: Optional[str] = None


class PurchaseOrderRecord(BaseModel):
    poNumber: str
    dealId: str
    supplierId: Optional[str] = None
    items: Optional[str] = None
    itemName: Optional[str] = None
    quantity: Optional[int] = None
    unitPrice: Optional[float] = None
    sourceType: Optional[str] = None
    status: Optional[str] = None
    longDescription: Optional[str] = None


class ReceivingReportRecord(BaseModel):
    rrNumber: str
    poNumber: str
    drNumber: Optional[str] = None
    items: Optional[str] = None
    itemName: Optional[str] = None
    quantity: Optional[int] = None
    serialNumbers: Optional[str] = None
    status: Optional[str] = None
    longDescription: Optional[str] = None
    history: Optional[str] = None
    receivedDate: Optional[date] = None


class InvoiceRecord(BaseModel):
    invoiceNumber: str
    dealId: str
    items: Optional[str] = None
    itemName: Optional[str] = None
    quantity: Optional[int] = None
    unitPrice: Optional[float] = None
    vatType: Optional[str] = None
    withholding: Optional[float] = None
    total: Optional[float] = None
    grossProfit: Optional[float] = None


class DeliveryRecord(BaseModel):
    deliveryId: str
    invoiceNumber: Optional[str] = None
    scheduleDate: Optional[date] = None
    slot: Optional[str] = None
    address: Optional[str] = None
    status: Optional[str] = None


class PaymentRecord(BaseModel):
    paymentId: str
    invoiceNumber: Optional[str] = None
    amount: Optional[float] = None
    method: Optional[str] = None
    paidAt: Optional[date] = None
    dueDate: Optional[date] = None
    has2307: Optional[str] = None
    paidAmount: Optional[float] = None
    unpaidAmount: Optional[float] = None
    latestPaymentDate: Optional[date] = None
    appliedTaxes: Optional[float] = None
    salesman: Optional[str] = None
    creditTerms: Optional[str] = None


class BamStageEvent(BaseModel):
    """Append-only stage event for Business Activity Monitoring.

    Each stage transition appends a new event rather than overwriting prior stage rows.
    """

    event_id: str
    deal_id: str
    stage_order: int = Field(ge=1, le=7)
    stage_name: str
    source_table: str
    entity_id: str
    status: Optional[str] = None
    event_date: Optional[date] = None
    amount: Optional[float] = None
    details_json: str


class BamDealSummary(BaseModel):
    """Read-optimized projection of each deal's progress across all BAM stages."""

    deal_id: str
    client_id: Optional[str] = None
    order_number: Optional[str] = None
    current_stage_order: int
    current_stage_name: str
    stages_completed: str
    stage_count: int
    is_complete: bool
    deal_status: Optional[str] = None
    po_number: Optional[str] = None
    rr_number: Optional[str] = None
    invoice_number: Optional[str] = None
    delivery_id: Optional[str] = None
    payment_id: Optional[str] = None
    invoiced_total: Optional[float] = None
    paid_amount: Optional[float] = None
    unpaid_amount: Optional[float] = None


class RejectionRecord(BaseModel):
    """Quarantined record entry written to the validation rejection ledger."""

    table_name: str
    record_id: str
    source_row: Optional[int] = None
    rule_id: str
    error_category: str
    field_name: str
    raw_value: Optional[str] = None
    reason: str
    detected_at: datetime
    raw_record: dict[str, Any]
