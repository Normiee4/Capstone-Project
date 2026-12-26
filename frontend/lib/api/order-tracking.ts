import { apiBlob, apiRequest } from "./client"
import type {
  AddCommentPayload,
  ApprovePayload,
  CreateChequePayload,
  Collection,
  ConfirmDeliveryResponse,
  ApproveTechnicalResponse,
  ApproveResponse,
  CreatePoPayload,
  CreateProductPayload,
  CreateProductResponse,
  CreateSupplierPayload,
  DealDetail,
  DealListResponse,
  GeneratePoResponse,
  HoldResponse,
  InvoicePreview,
  InvoiceSelections,
  ImportFailureList,
  IssueInvoicePayload,
  IssueInvoiceResponse,
  LookupItem,
  MentionList,
  MovableStage,
  MoveStagePayload,
  MoveStageResponse,
  MyStage,
  DepartmentOption,
  StageAssignmentList,
  StageDashboard,
  StageAssignmentRow,
  PrintableCheque,
  PrintableDocument,
  PrintableDocumentType,
  Product,
  PurchaseOrderLookup,
  PurchaseOrderPreview,
  ReceivePayload,
  ReceiveResponse,
  ReceivingReport,
  ReasonPayload,
  RecordPaymentPayload,
  RecordPaymentResponse,
  ReturnResponse,
  ScheduleDeliveryPayload,
  StageKey,
  DealStatus,
  Delivery,
  DeliveryBoard,
  DeliveryStickers,
  StageComment,
  Supplier,
  SupplierCheque,
  TechnicalDetail,
  TimelineResponse,
  UnpaidDeal,
  UnpaidReport,
  UserRef,
  UpdatePoTermsPayload,
  ValidatePayload,
  ValidateResponse,
  StageHandlerResponse,
} from "@/lib/order-tracking/types"

export type HandledBy = "me" | "none"

export interface DealListParams {
  stage?: StageKey | null
  status?: DealStatus | null
  q?: string
  page?: number
  per_page?: number
  handled_by?: HandledBy | null // needs stage (v7.5)
}

export const orderTrackingApi = {
  list(params?: DealListParams) {
    const query = new URLSearchParams()
    // shortcut: backend stage filter matches stage existence, upgrade when backend filters by active stage
    if (params?.stage) query.set("stage", params.stage)
    if (params?.status) query.set("status", params.status)
    if (params?.q) query.set("q", params.q)
    if (params?.handled_by) query.set("handled_by", params.handled_by)
    if (params?.page) query.set("page", String(params.page))
    if (params?.per_page) query.set("per_page", String(params.per_page))
    const suffix = query.toString() ? `?${query.toString()}` : ""
    return apiRequest<DealListResponse>(`/order-tracking/deals${suffix}`)
  },

  importFailures() {
    return apiRequest<ImportFailureList>(
      "/order-tracking/import-failures?status=needs_fixing"
    )
  },

  retryImport(failureId: number) {
    return apiRequest<unknown>(
      `/order-tracking/import-failures/${failureId}/retry`,
      { method: "POST" }
    )
  },

  async get(dealId: string) {
    const res = await apiRequest<{ data: DealDetail } | DealDetail>(
      `/order-tracking/deals/${dealId}`
    )
    return "data" in res ? res.data : res
  },

  async timeline(dealId: string) {
    const res = await apiRequest<TimelineResponse>(
      `/order-tracking/deals/${dealId}/timeline`
    )
    return res.data
  },

  dashboard() {
    return apiRequest<StageDashboard>("/order-tracking/dashboard")
  },

  async myStages() {
    const res = await apiRequest<{ data: MyStage[] } | MyStage[]>(
      "/order-tracking/my-stages"
    )
    return Array.isArray(res) ? res : res.data
  },

  stageAssignments(departmentId?: number) {
    const query = departmentId
      ? `?${new URLSearchParams({ department_id: String(departmentId) })}`
      : ""
    return apiRequest<StageAssignmentList>(
      `/order-tracking/stage-assignments${query}`
    )
  },

  async departments() {
    const res = await apiRequest<{ data: DepartmentOption[] }>("/departments")
    return res.data.map(({ department_id, name }) => ({ department_id, name }))
  },

  updateStageAssignment(userId: number, assigned: boolean) {
    return apiRequest<StageAssignmentRow>(
      `/order-tracking/stage-assignments/${userId}`,
      { method: "PUT", body: { assigned } }
    )
  },

  async lookup(type: string, params?: Record<string, string>) {
    const query = new URLSearchParams(params).toString()
    const res = await apiRequest<{ data: LookupItem[] } | LookupItem[]>(
      `/order-tracking/lookups/${type}${query ? `?${query}` : ""}`
    )
    return Array.isArray(res) ? res : res.data
  },

  validate(dealId: string, payload: ValidatePayload) {
    return apiRequest<ValidateResponse>(
      `/order-tracking/deals/${dealId}/accounting/validate`,
      { method: "POST", body: payload }
    )
  },

  approve(dealId: string, payload: ApprovePayload) {
    return apiRequest<ApproveResponse>(
      `/order-tracking/deals/${dealId}/accounting/approve`,
      { method: "POST", body: payload }
    )
  },

  async unpaidDeals(dealId: string) {
    const res = await apiRequest<{ data: UnpaidDeal[] }>(
      `/order-tracking/deals/${dealId}/accounting/unpaid-deals`
    )
    return res.data
  },

  hold(dealId: string, payload: ReasonPayload) {
    return apiRequest<HoldResponse>(
      `/order-tracking/deals/${dealId}/accounting/hold`,
      { method: "POST", body: payload }
    )
  },

  release(dealId: string) {
    return apiRequest<HoldResponse>(
      `/order-tracking/deals/${dealId}/accounting/release`,
      { method: "POST" }
    )
  },

  return(dealId: string, payload: ReasonPayload) {
    return apiRequest<ReturnResponse>(
      `/order-tracking/deals/${dealId}/accounting/return`,
      { method: "POST", body: payload }
    )
  },

  async listPurchaseOrders(dealId: string) {
    const res = await apiRequest<{ data: PurchaseOrderPreview[] }>(
      `/order-tracking/deals/${dealId}/purchase-orders`
    )
    return res.data
  },

  createPurchaseOrder(dealId: string, payload: CreatePoPayload) {
    return apiRequest<PurchaseOrderPreview>(
      `/order-tracking/deals/${dealId}/purchase-orders`,
      { method: "POST", body: payload }
    )
  },

  updatePurchaseOrderTerms(poId: number, payload: UpdatePoTermsPayload) {
    return apiRequest<PurchaseOrderPreview>(
      `/order-tracking/purchase-orders/${poId}`,
      { method: "PATCH", body: payload }
    )
  },

  async searchSuppliers(q: string) {
    const query = new URLSearchParams({ q, per_page: "10" })
    const res = await apiRequest<{ data: Supplier[] }>(
      `/order-tracking/suppliers?${query}`
    )
    return res.data
  },

  createSupplier(payload: CreateSupplierPayload) {
    return apiRequest<Supplier>("/order-tracking/suppliers", {
      method: "POST",
      body: payload,
    })
  },

  async searchProducts(q: string, supplierId: number | null) {
    const query = new URLSearchParams({ q, per_page: "10" })
    if (supplierId != null) query.set("supplier_id", String(supplierId))
    const res = await apiRequest<{ data: Product[] }>(
      `/order-tracking/products?${query}`
    )
    return res.data
  },

  createProduct(payload: CreateProductPayload) {
    return apiRequest<CreateProductResponse>("/order-tracking/products", {
      method: "POST",
      body: payload,
    })
  },

  previewPurchaseOrder(poId: number) {
    return apiRequest<PurchaseOrderPreview>(
      `/order-tracking/purchase-orders/${poId}/preview`
    )
  },

  generatePurchaseOrder(poId: number) {
    return apiRequest<GeneratePoResponse>(
      `/order-tracking/purchase-orders/${poId}/generate`,
      { method: "POST" }
    )
  },

  lookupPurchaseOrder(poNumber: string) {
    return apiRequest<PurchaseOrderLookup>(
      `/order-tracking/purchase-orders/lookup/${encodeURIComponent(poNumber)}`
    )
  },

  async receivingReports(dealId: string) {
    const res = await apiRequest<{ data: ReceivingReport[] }>(
      `/order-tracking/deals/${dealId}/receiving-reports`
    )
    return res.data
  },

  // "post: false" saves the report without counting the items as received.
  receiveReport(
    payload: ReceivePayload & { po_number: string; post: boolean }
  ) {
    return apiRequest<ReceiveResponse>(`/order-tracking/receiving-reports`, {
      method: "POST",
      body: payload,
    })
  },

  updateReceivingReport(rrId: number, payload: ReceivePayload) {
    return apiRequest<ReceiveResponse>(
      `/order-tracking/receiving-reports/${rrId}`,
      { method: "PATCH", body: payload }
    )
  },

  postReceivingReport(rrId: number) {
    return apiRequest<ReceiveResponse>(
      `/order-tracking/receiving-reports/${rrId}/post`,
      { method: "POST" }
    )
  },

  technical(dealId: string) {
    return apiRequest<TechnicalDetail>(
      `/order-tracking/deals/${dealId}/technical`
    )
  },

  approveTechnical(dealId: string) {
    return apiRequest<ApproveTechnicalResponse>(
      `/order-tracking/deals/${dealId}/technical/approve`,
      { method: "POST" }
    )
  },

  // A POST, but it only computes: the server writes nothing.
  previewInvoice(dealId: string, payload: InvoiceSelections) {
    return apiRequest<InvoicePreview>(
      `/order-tracking/deals/${dealId}/invoice/preview`,
      { method: "POST", body: payload }
    )
  },

  issueInvoice(dealId: string, payload: IssueInvoicePayload) {
    return apiRequest<IssueInvoiceResponse>(
      `/order-tracking/deals/${dealId}/invoice/issue`,
      { method: "POST", body: payload }
    )
  },

  scheduleDelivery(dealId: string, payload: ScheduleDeliveryPayload) {
    return apiRequest<Delivery>(`/order-tracking/deals/${dealId}/deliveries`, {
      method: "POST",
      body: payload,
    })
  },

  confirmDelivery(
    deliveryId: number,
    payload: { proofPhoto: File; codCollectedAmount: string | null }
  ) {
    const form = new FormData()
    form.append("proof_photo", payload.proofPhoto)
    if (payload.codCollectedAmount !== null) {
      form.append("cod_collected_amount", payload.codCollectedAmount)
    }
    return apiRequest<ConfirmDeliveryResponse>(
      `/order-tracking/deliveries/${deliveryId}/confirm`,
      { method: "POST", body: form }
    )
  },

  // 404 until the deal has a delivery.
  deliveryStickers(dealId: string) {
    return apiRequest<DeliveryStickers>(
      `/order-tracking/deals/${dealId}/delivery/stickers`
    )
  },

  deliveryProofPhoto(dealId: string) {
    return apiBlob(`/order-tracking/deals/${dealId}/delivery/proof-photo`)
  },

  deliveryBoard(date: string) {
    return apiRequest<DeliveryBoard>(
      `/order-tracking/deliveries?${new URLSearchParams({ date })}`
    )
  },

  deliveryBoardCsv(date: string) {
    return apiBlob(
      `/order-tracking/deliveries?${new URLSearchParams({ date, format: "csv" })}`
    )
  },

  // 404 until the deal has an invoice.
  collection(dealId: string) {
    return apiRequest<Collection>(`/order-tracking/deals/${dealId}/collection`)
  },

  recordPayment(dealId: string, payload: RecordPaymentPayload) {
    return apiRequest<RecordPaymentResponse>(
      `/order-tracking/deals/${dealId}/payments`,
      { method: "POST", body: payload }
    )
  },

  record2307(dealId: string, receivedOn: string) {
    return apiRequest<Collection>(
      `/order-tracking/deals/${dealId}/collection/2307`,
      { method: "POST", body: { received_on: receivedOn } }
    )
  },

  unpaidReport(asOf: string) {
    return apiRequest<UnpaidReport>(
      `/order-tracking/reports/unpaid?${new URLSearchParams({ as_of: asOf })}`
    )
  },

  unpaidReportCsv(asOf: string) {
    return apiBlob(
      `/order-tracking/reports/unpaid?${new URLSearchParams({ as_of: asOf, format: "csv" })}`
    )
  },

  async comments(dealId: string) {
    const res = await apiRequest<{ data: StageComment[] }>(
      `/order-tracking/deals/${dealId}/comments`
    )
    return res.data
  },

  addComment(dealId: string, stage: StageKey, payload: AddCommentPayload) {
    return apiRequest<StageComment>(
      `/order-tracking/deals/${dealId}/stages/${stage}/comments`,
      { method: "POST", body: payload }
    )
  },

  // Claim (your id), release (null) or reassign (someone else's id), v7.5.
  async setStageHandler(
    dealId: string,
    stage: StageKey,
    userId: number | null
  ) {
    const res = await apiRequest<StageHandlerResponse>(
      `/order-tracking/deals/${dealId}/stages/${stage}/handler`,
      { method: "PUT", body: { user_id: userId } }
    )
    return res.data
  },

  async stageAssignees(dealId: string, stage: StageKey) {
    const res = await apiRequest<{ data: UserRef[] }>(
      `/order-tracking/deals/${dealId}/stages/${stage}/assignees`
    )
    return res.data
  },

  mentions(page: number) {
    return apiRequest<MentionList>(
      `/order-tracking/mentions?${new URLSearchParams({ page: String(page) })}`
    )
  },

  async cheques(poId: number) {
    const res = await apiRequest<{ data: SupplierCheque[] }>(
      `/order-tracking/purchase-orders/${poId}/cheques`
    )
    return res.data
  },

  createCheque(poId: number, payload: CreateChequePayload) {
    return apiRequest<SupplierCheque>(
      `/order-tracking/purchase-orders/${poId}/cheques`,
      { method: "POST", body: payload }
    )
  },

  printCheque(chequeId: string) {
    return apiRequest<PrintableCheque>(
      `/order-tracking/cheques/${chequeId}/print`
    )
  },

  moveStage(dealId: string, stage: MovableStage, payload: MoveStagePayload) {
    return apiRequest<MoveStageResponse>(
      `/order-tracking/deals/${dealId}/stages/${stage}/move`,
      { method: "POST", body: payload }
    )
  },

  document(dealId: string, type: PrintableDocumentType) {
    return apiRequest<PrintableDocument>(
      `/order-tracking/deals/${dealId}/documents/${type}`
    )
  },
}
