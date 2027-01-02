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
  | "ready" // work finished, waiting for "Move to next stage" (v6.0)
  | "done"
  | "returned"
  | "not_required"

export type DealStatus = "active" | "completed" | "cancelled"

export interface StageSummary {
  stage: StageKey
  status: StageStatus
  // Who handles this stage of the deal (deal-handlers.md, v7.5); null when unclaimed.
  handler: UserRef | null
}

export interface StageDetail extends StageSummary {
  started_at: string | null
  completed_at: string | null
}

export interface DealListItem {
  id: number
  deal_number: string
  client_name: string | null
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
  // A catalog product with the same name or used for it before.
  suggested_product: Pick<
    Product,
    "product_id" | "item_code" | "description"
  > | null
}

export interface ImportFailure {
  import_failure_id: number
  bitrix_deal_id: string
  deal_number: string | null
  failed_check: string
  reason: string
  attempts: number
  last_attempt_at: string
}

export interface ImportFailureList {
  data: ImportFailure[]
  total: number
}

export interface AccountingReview {
  deal_review_id: number
  deal_id: number
  remarks: string | null
  service_only: boolean
  validated_by: number | null
  validated_by_name: string | null
  validated_at: string | null
  approved_by: number | null
  approved_by_name: string | null
  approved_at: string | null
  hold_reason: string | null
  held_by: number | null
  held_by_name: string | null
  held_at: string | null // set while the deal is on hold
}

export type SaleCategory = "products" | "services"

export interface InvoiceSelections {
  payment_mode_id: number
  payment_term_id: number | null
  vat_type_id: number
  sale_category: SaleCategory
  is_government: boolean
}

interface InvoiceAmounts {
  gross: string
  vat_amount: string
  net: string
  withholding_amount: string
  total: string // amount due (gross - withholding)
}

// Selections are null only on invoices made before v3.0 without a review.
export interface SalesInvoice extends InvoiceAmounts {
  invoice_id: number
  invoice_number: string
  si_date: string
  status: "draft" | "issued"
  payment_mode_id: number | null
  payment_term_id: number | null
  vat_type_id: number
  sale_category: SaleCategory | null
  is_government: boolean
  document_type: InvoiceDocumentType
  dr_number: string | null // null for a warranty receipt
}

// si = sales invoice issued with a delivery receipt; wr = warranty receipt.
export type InvoiceDocumentType = "si" | "wr"

export interface InvoicePreview extends InvoiceSelections, InvoiceAmounts {
  deal_id: number
  deal_number: string
  gross_profit: string
}

export interface IssueInvoicePayload extends InvoiceSelections {
  document_type: InvoiceDocumentType
  invoice_number?: string // left out for a warranty receipt: the server numbers it
  si_date: string
}

export interface IssueInvoiceResponse extends InvoicePreview {
  invoice_id: number
  invoice_number: string
  si_date: string
  document_type: InvoiceDocumentType
  dr_number: string | null
  stages: { invoice: StageStatus; delivery: StageStatus }
}

// Stages that have a "Move to next stage" action.
export type MovableStage =
  | "accounting"
  | "purchasing"
  | "inventory"
  | "technical"
  | "invoice"
  | "delivery"
  | "collection"

export interface MoveStagePayload {
  technical_required?: boolean // Inventory only
}

export type DeliverySlot = "AM" | "PM"
export type DeliveryStatus = "scheduled" | "delivered"

export interface ScheduleDeliveryPayload {
  schedule_date: string // Y-m-d
  slot: DeliverySlot
  address: string
  personnel: string[]
  box_count?: number
  vehicle_type?: string
  remarks?: string
}

export interface Delivery {
  delivery_id: number
  deal_id: number
  invoice_id: number | null
  schedule_date: string
  slot: DeliverySlot
  address: string
  personnel: string[]
  cod_collected_amount: string | null
  delivered_at: string | null
  status: DeliveryStatus
  box_count: number
  vehicle_type: string | null
  remarks: string | null
  has_proof_photo: boolean
}

export interface ConfirmDeliveryResponse extends Delivery {
  stages: { delivery: StageStatus; collection: StageStatus }
}

export interface DeliverySticker {
  sequence: number
  box: string // "2/3"
  delivery_id: number
  to: string | null
  where: string
  invoice_number: string | null
  document_type: InvoiceDocumentType | null
  from: string | null
}

export interface DeliveryStickers {
  delivery_id: number
  deal_number: string
  box_count: number
  stickers: DeliverySticker[]
}

export interface DeliveryBoardRow {
  delivery_id: number
  deal_id: number
  deal_number: string
  client_name: string | null
  address: string
  sales_agent: string | null
  payment_mode: string | null
  document_type: InvoiceDocumentType | null
  invoice_number: string | null
  si_date: string | null
  schedule_date: string
  slot: DeliverySlot
  box_count: number
  personnel: string[]
  vehicle_type: string | null
  remarks: string | null
  status: DeliveryStatus
  delivered_at: string | null
  has_proof_photo: boolean
}

export interface DeliveryBoard {
  date: string
  data: DeliveryBoardRow[]
}

export interface TechnicalItem {
  deal_item_id: number
  product_name: string
  quantity: number
}

export interface TechnicalDetail {
  deal_id: number
  deal_number: string
  status: StageStatus
  started_at: string | null
  completed_at: string | null
  duration_seconds: number | null
  items: TechnicalItem[]
}

export interface ApproveTechnicalResponse {
  deal_id: number
  approved_by: number
  approved_at: string
  stages: { technical: StageStatus; invoice: StageStatus }
}

export type CollectionStatus = "unpaid" | "partial" | "paid"
export type Cert2307Status = "not_required" | "pending" | "received"

export interface Payment {
  payment_id: number
  amount: string
  payment_mode: string | null
  paid_at: string
  collection_receipt_number: string | null
  reference_no: string | null
  bank: string | null
  card_term: string | null
  approval_code: string | null
  cheque_date: string | null
  remarks: string | null
  recorded_by: { id: number; name: string }
}

export interface Collection {
  invoice_id: number
  invoice_number: string
  document_type: InvoiceDocumentType
  si_date: string
  payment_term: string | null
  due_date: string
  amount_due: string
  withholding_amount: string
  paid_amount: string
  unpaid_amount: string
  latest_payment_date: string | null
  cert_2307_received_on: string | null
  cert_2307_status: Cert2307Status
  status: CollectionStatus
  aging: string | null // "3 DAYS OVERDUE", "DUE TODAY", "5 DAYS BEFORE DUE"
  sales_agent: string | null
  payments: Payment[] // newest first
}

export interface RecordPaymentPayload {
  amount: string
  payment_mode_id: number
  paid_at: string
  collection_receipt_number?: string
  reference_no?: string
  bank?: string
  approval_code?: string
  card_term?: string
  cheque_date?: string
  remarks?: string
}

export interface RecordPaymentResponse {
  payment: Payment
  collection: Collection
}

export interface UnpaidReportRow {
  deal_id: number
  deal_number: string
  customer: string | null
  status: Exclude<CollectionStatus, "paid">
  invoice_number: string
  document_type: InvoiceDocumentType
  dr_number: string | null
  sales_date: string
  credit_term: string | null
  due_date: string
  credit_amount: string
  paid: string
  unpaid: string
  salesman: string | null
  remarks: string | null
  cert_2307_status: Cert2307Status
  aging: string | null
}

export interface UnpaidReport {
  as_of: string
  data: UnpaidReportRow[]
}

export interface UserRef {
  id: number
  name: string
}

export interface StageComment {
  comment_id: number
  deal_id: number
  stage: StageKey
  body: string
  user: UserRef
  mentions: { id: number; name: string | null }[]
  created_at: string // Y-m-d H:i:s
}

export interface AddCommentPayload {
  body: string
  mentions?: number[]
}

export interface Mention extends StageComment {
  deal_number: string
}

export interface MentionList {
  data: Mention[]
  links: DealListResponse["links"]
  meta: DealListResponse["meta"]
}

export interface SupplierCheque {
  cheque_id: number
  po_id: number
  po_number: string
  cheque_number: string
  cheque_date: string
  bank: string | null
  payee: string | null
  amount: string
  created_by: UserRef
  created_at: string
}

export interface PrintableCheque extends SupplierCheque {
  amount_in_words: string // "... PESOS AND 50/100 ONLY"
}

export interface CreateChequePayload {
  cheque_number: string
  cheque_date: string
  amount: string
  bank?: string
}

export interface MoveStageResponse {
  deal_id: number
  stage: MovableStage
  // null when Collection closes the deal.
  next_stage: StageKey | null
  stages: Record<StageKey, StageStatus>
}

export type PrintableDocumentType =
  "sales-invoice" | "delivery-receipt" | "warranty-receipt"

export interface PrintableDocumentItem {
  line_no: number
  item_code: string | null
  description: string
  quantity: number
  serials: string[]
  unit_price?: string // not on a delivery receipt
  amount?: string
}

export interface SalesInvoiceTotals {
  vatable_sales: string
  vat_amount: string
  zero_rated_sales: string
  vat_exempt_sales: string
  total_sales: string
  less_vat: string
  net_of_vat: string
  withholding_amount: string
  amount_due: string
}

export interface WarrantyReceiptTotals {
  grand_total: string
  less_vat: string
  payable: string
  withholding_amount: string
  amount_due: string
}

export interface PrintableDocument {
  document_type: PrintableDocumentType
  number: string
  date: string
  invoice_number: string
  dr_number: string | null
  deal_id: number
  deal_number: string
  sale_remark: string
  client: {
    name: string | null
    contact: string | null
    phone: string | null
    email: string | null
    address: string | null
    tin: string | null
  }
  sales_agent: string | null
  terms: string | null
  payment_mode: string | null
  items: PrintableDocumentItem[]
  totals: SalesInvoiceTotals | WarrantyReceiptTotals | null
}

export interface UnpaidDeal {
  deal_id: number
  deal_number: string
  invoice_number: string
  si_date: string
  total: string
}

export interface DealDetail {
  id: number
  deal_number: string
  bitrix_deal_id: string | null
  bitrix_client_ref: string
  client: {
    name: string | null
    contact: string | null
    phone: string | null
    email: string | null
    address: string | null
  }
  sales_agent: string | null
  status: DealStatus
  overall_status: DealStatus
  imported_at: string | null
  sales_owner_user_id: number | null
  items: DealItemLine[]
  stages: StageDetail[]
  accounting_review: AccountingReview | null
  sales_invoice: SalesInvoice | null
}

export type TimelineEventType =
  | "deal.imported"
  | "check.failed"
  | "review.validated"
  | "review.approved"
  | "review.returned"
  | "review.held"
  | "review.released"
  | "po.drafted"
  | "po.terms_updated"
  | "po.generated"
  | "rr.started"
  | "rr.generated"
  | "rr.cost_mismatch"
  | "delivery.scheduled"
  | "delivery.confirmed"
  | "payment.recorded"
  | "collection.2307_received"
  | "collection.completed"
  | "comment.added"
  | "cheque.created"
  | "technical.approved"
  | "invoice.issued"
  | "stage.moved"
  | "stage.mirrored"
  | "stage.claimed"
  | "stage.released"
  | "stage.reassigned"
  | "deal.cancelled"

export interface TimelineEvent {
  event_id: number
  type: TimelineEventType
  stage: StageKey
  user_id: number | null // null = system
  user_name: string | null
  occurred_at: string
  reason?: string | null // review.returned, review.held; "unassigned" on stage.released
  bitrix_stage_id?: string | null // only stage.mirrored
  deal_review_id?: number | null
  // Only stage.claimed, stage.released and stage.reassigned (v7.5).
  from_user_id?: number | null
  from_user_name?: string | null
  to_user_id?: number | null
  to_user_name?: string | null
}

export interface TimelineResponse {
  data: {
    deal_id: number
    timeline: TimelineEvent[] // ascending — reverse before render
    stages: StageDetail[]
    accounting_review: AccountingReview | null
  }
}

// The stage dashboard on the workspace Overview (dashboards.md, v7.4).
export type DashboardKpiUnit = "count" | "hours" | "money"

export interface DashboardKpi {
  key: string
  label: string
  unit: DashboardKpiUnit
  /** count: integer; hours: one decimal or null; money: "1234.50". */
  value: number | string | null
  previous: number | string | null
  detail: string | null
  alert: boolean
}

export interface NeedsActionDeal {
  deal_id: number
  deal_number: string
  client_name: string | null
  stage: StageKey | null
  stage_status: StageStatus | null
  waiting_since: string
  waiting_days: number
  handler_user_id: number | null
  handler_name: string | null
}

// Who handles the deals open at a head's stage (v7.5).
export interface StageWorkload {
  unclaimed: number
  people: { user_id: number; name: string; open: number }[]
}

export interface StageDashboard {
  role: "dept_head" | "employee" | string | null
  stage: StageKey | null
  assigned: boolean | null
  period: { from: string; to: string; days: number }
  kpis: DashboardKpi[]
  needs_action: NeedsActionDeal[]
  workload: StageWorkload | null
}

export interface StageHandlerResponse {
  data: {
    deal_id: number
    stage: StageKey
    status: StageStatus
    handler: UserRef | null
  }
}

// What the user may do on a stage (v7.2). The server lists only stages where
// one flag is true.
export interface MyStage {
  stage: StageKey
  can_act: boolean
  can_approve: boolean
  can_move: boolean
}

export interface StageAssignmentRow {
  user_id: number
  name: string
  assigned: boolean
}

export interface DepartmentOption {
  department_id: number
  name: string
}

export interface StageAssignmentList {
  // The department's stage; null when the department has none.
  stage: StageKey | null
  data: StageAssignmentRow[]
}

export interface LookupItem {
  id: number
  name: string
  is_active: boolean
  type?: "client" | "supplier" // payment-terms only
  days?: number | null // payment-terms only
  code?: string // brands and categories only
}

export interface ValidatePayload {
  remarks: string | null
}

export interface ValidationWarning {
  code: string
  message: string
}

export interface ValidateResponse {
  review: AccountingReview
  warnings: ValidationWarning[]
}

export interface ApproveResponse {
  deal_review_id: number
  deal_id: number
  approved_by: number
  approved_at: string
  stages: Partial<Record<StageKey, StageStatus>>
}

export interface ApprovePayload {
  service_only: boolean
}

export interface HoldResponse {
  review: AccountingReview
}

export interface ReasonPayload {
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

// 422 body for a failed CoR check (validate, create, generate, lookup, receive, invoice).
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

export type PoSourceType = "customer_order" | "restock"

export interface PurchaseOrderItem {
  po_item_id: number
  deal_item_id: number | null // null on restock POs
  product_id: number | null // null on POs made before the catalog
  item_code: string | null
  description: string
  quantity_ordered: number
  unit_cost: string // decimal string, 2dp
  total: string // decimal string, 2dp
  quantity_received: number
}

// Shape returned by list, create, update, preview and generate (spec v2.0).
export interface PurchaseOrderPreview {
  po_id: number
  po_number: string
  deal_id: number | null
  deal_number: string | null
  source_type: PoSourceType
  supplier_id: number | null
  supplier_name: string | null
  payment_term_id: number | null
  ewt: boolean
  request_date: string | null // YYYY-MM-DD
  encoded_by: number | null
  delivery_days: number | null
  ship_to: string | null
  po_paid: boolean
  salesperson_name: string | null
  deal_remark: string | null
  status: PoStatus
  items: PurchaseOrderItem[]
  total: string // decimal string, 2dp
}

export interface GeneratePoResponse extends PurchaseOrderPreview {
  stages: { purchasing: StageStatus; inventory: StageStatus }
}

export interface CreatePoPayload {
  po_number: string
  source_type: "customer_order"
  supplier_id: number
  salesperson_name: string
  deal_remark: string
  payment_term_id?: number | null // left out = the supplier's default
  ewt: boolean
  request_date: string | null
  delivery_days: number | null
  ship_to: string | null
  items: {
    deal_item_id: number
    product_id: number
    quantity_ordered: number
    unit_cost: number
  }[]
}

// Only draft POs accept this; at least one field is required.
export interface UpdatePoTermsPayload {
  payment_term_id?: number | null
  ewt?: boolean
}

export interface Supplier {
  supplier_id: number
  supplier_code: string
  name: string
  address_1: string | null
  address_2: string | null
  phone: string | null
  mobile: string | null
  contact_person_1: string | null
  contact_person_2: string | null
  email: string | null
  tin: string | null
  default_payment_term_id: number | null
  default_ewt: boolean
}

export interface CreateSupplierPayload {
  name: string
  contact_person_1: string | null
  mobile: string | null
  email: string | null
  tin: string | null
  address_1: string | null
  default_payment_term_id: number | null
  default_ewt: boolean
}

export interface Product {
  product_id: number
  item_code: string
  brand_id: number
  category_id: number
  description: string
  cost_type: string | null
  is_serialized: boolean
  is_bundle: boolean
  reorder_limit: number
  default_selling_price: string | null
  quantity_on_hand: number
  quantity_available: number // on hand, minus units held for other deals
  suggested_unit_cost?: string | null // only when searched with supplier_id
}

export interface CreateProductPayload {
  brand_id: number
  category_id: number
  description: string
  is_serialized: boolean
}

export interface CreateProductResponse {
  product: Product
  warnings: ValidationWarning[]
}

export interface PoLookupItem {
  po_item_id: number
  item_code: string | null
  is_serialized: boolean
  product_name: string
  unit_cost: string
  quantity_ordered: number
  quantity_received: number
  quantity_open: number
}

export interface PurchaseOrderLookup {
  po_id: number
  po_number: string
  deal_id: number | null // null on restock POs
  deal_number: string | null
  source_type: PoSourceType
  supplier_name: string | null
  status: PoStatus
  active_report: ReceivingReport | null // saved but not posted yet
  items: PoLookupItem[]
}

export interface ReceivePayload {
  dr_number: string | null
  supplier_invoice_number: string | null
  items: {
    po_item_id: number
    quantity: number
    unit_cost: string
    serials: string[]
  }[]
}

export type ReceivingReportStatus = "active" | "partial" | "posted"

export interface ReceivingReportItem {
  rr_item_id: number
  po_item_id: number
  product_name: string
  quantity_received: number
  unit_cost: string
  total: string
  serials: string[]
}

export interface ReceivingReport {
  rr_id: number
  rr_number: string
  po_id: number
  po_number: string
  deal_id: number | null
  dr_number: string | null
  supplier_invoice_number: string | null
  status: ReceivingReportStatus
  posted_by: number | null
  posted_at: string | null
  items: ReceivingReportItem[]
}

export interface ReceiveResponse extends ReceivingReport {
  po_status: PoStatus
  stages: { inventory: StageStatus } | null // null on restock POs
  warnings: ValidationWarning[]
}
