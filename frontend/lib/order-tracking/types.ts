export type StageKey =
  | "lead_crm"
  | "accounting"
  | "purchasing"
  | "inventory"
  | "technical"
  | "invoice"
  | "delivery"
  | "collection"

export type StageStatus =
  | "not_started"
  | "in_progress"
  | "partial"
  | "done"
  | "returned"
  | "not_required"

export type DealStatus = "active" | "completed" | "cancelled"

export interface StageSummary {
  stage: StageKey
  status: StageStatus
}

export interface StageDetail extends StageSummary {
  started_at: string | null
  completed_at: string | null
}

export interface DealListItem {
  id: number
  deal_number: string
  bitrix_deal_id: string | null
  status: DealStatus
  imported_at: string | null
  stages: StageSummary[] // always all 8, canonical order
}

export interface DealListResponse {
  data: DealListItem[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: {
    current_page: number
    from: number | null
    last_page: number
    path: string
    per_page: number
    to: number | null
    total: number
  }
}

export interface DealItemLine {
  deal_item_id: number
  product_name: string
  quantity: number
  unit_price: string // decimal string, 2dp
}

export interface AccountingReview {
  deal_review_id: number
  deal_id: number
  payment_mode_id: number
  payment_term_id: number | null
  vat_type_id: number
  sale_category: "products" | "services"
  is_government: boolean
  withholding_2307_rate_id: number | null
  subtotal: string // gross
  vat_amount: string
  withholding_amount: string
  total: string // amount due (gross − withholding)
  validated_by: number | null
  validated_at: string | null
  approved_by: number | null
  approved_at: string | null
}

export interface DealDetail {
  id: number
  deal_number: string
  bitrix_deal_id: string | null
  bitrix_client_ref: string
  status: DealStatus
  overall_status: DealStatus
  imported_at: string | null
  sales_owner_user_id: number | null
  items: DealItemLine[]
  stages: StageDetail[]
  accounting_review: AccountingReview | null
}

export type TimelineEventType =
  | "deal.imported"
  | "check.failed"
  | "review.validated"
  | "review.approved"
  | "review.returned"
  | "po.drafted"
  | "po.generated"
  | "rr.generated"

export interface TimelineEvent {
  event_id: number
  type: TimelineEventType
  stage: StageKey
  user_id: number | null // null = system
  occurred_at: string
  reason?: string | null // only review.returned
  deal_review_id?: number | null
}

export interface TimelineResponse {
  data: {
    deal_id: number
    timeline: TimelineEvent[] // ascending — reverse before render
    stages: StageDetail[]
    accounting_review: AccountingReview | null
  }
}

export interface MyStage {
  stage: StageKey
}

export interface LookupItem {
  id: number
  name: string
  is_active: boolean
  type?: "client" | "supplier" // payment-terms only
  days?: number | null // payment-terms only
}

export interface ValidatePayload {
  payment_mode_id: number
  payment_term_id: number | null
  vat_type_id: number
  sale_category: "products" | "services"
  is_government: boolean
}

export interface ValidationWarning {
  code: string
  message: string
}

export interface ValidateResponse {
  review: AccountingReview
  warnings: ValidationWarning[]
}

// 422 body for a failed validation check
export interface ValidateFailure {
  check_name: string
  reason: string
}

export interface ApproveResponse {
  deal_review_id: number
  deal_id: number
  approved_by: number
  approved_at: string
  stages: { accounting: StageStatus; purchasing: StageStatus }
}

export interface ReturnPayload {
  reason: string
}

export interface ReturnResponse {
  deal_id: number
  stage: "accounting"
  status: "returned"
  reason: string
  returned_by: number
  returned_at: string
}

// 422 body for a failed CoR check (create, generate, lookup, receive).
export interface CheckFailure {
  check_name: string
  reason: string
}

export type PoStatus =
  | "draft"
  | "generated"
  | "partially_received"
  | "received"
  | "superseded"
  | "cancelled"

export type PoSourceType = "customer_order" | "reserved" | "restock"

export interface PurchaseOrderItem {
  po_item_id: number
  deal_item_id: number
  product_name: string
  quantity: number
  unit_cost: string // decimal string, 2dp
  line_total: string // decimal string, 2dp
}

// Shape returned by list, create, preview and generate (spec v1.10 / v1.15).
export interface PurchaseOrderPreview {
  po_id: number
  po_number: string
  deal_id: number
  deal_number: string
  source_type: PoSourceType
  supplier_name: string | null
  payment_term_id: number | null
  status: PoStatus
  items: PurchaseOrderItem[]
  total: string // decimal string, 2dp
}

export interface GeneratePoResponse extends PurchaseOrderPreview {
  stages: { purchasing: StageStatus; inventory: StageStatus }
}

export interface CreatePoPayload {
  po_number: string
  source_type: PoSourceType
  supplier_name?: string | null
  payment_term_id?: number | null
  items: { deal_item_id: number; quantity: number; unit_cost: number }[]
}

// GET /purchase-orders/lookup/{po_number} — costs are never returned.
export interface PoLookupItem {
  po_item_id: number
  product_name: string
  quantity_ordered: number
  quantity_received: number
  quantity_open: number
}

export interface PurchaseOrderLookup {
  po_id: number
  po_number: string
  deal_id: number
  deal_number: string
  source_type: PoSourceType
  supplier_name: string | null
  status: PoStatus
  items: PoLookupItem[]
}

export interface ReceivePayload {
  po_number: string
  dr_number?: string | null
  items: { po_item_id: number; quantity: number; serials?: string[] }[]
}

export interface ReceiveReportItem {
  rr_item_id: number
  po_item_id: number
  product_name: string
  quantity_received: number
  serials: string[]
}

export interface ReceiveResponse {
  rr_id: number
  rr_number: string
  po_id: number
  po_number: string
  deal_id: number
  dr_number: string | null
  status: "complete" | "partial"
  items: ReceiveReportItem[]
  po_status: PoStatus
  stages: { inventory: StageStatus }
}
