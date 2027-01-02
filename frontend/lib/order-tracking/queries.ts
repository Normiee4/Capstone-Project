"use client"

import {
  keepPreviousData,
  useQuery,
  useQueryClient,
  type QueryClient,
} from "@tanstack/react-query"
import { useMutation } from "@/hooks/use-mutation"
import { ApiError } from "@/lib/api/client"
import { orderTrackingApi, type DealListParams } from "@/lib/api/order-tracking"
import type {
  AddCommentPayload,
  ApprovePayload,
  CreateChequePayload,
  Collection,
  ConfirmDeliveryResponse,
  ApproveTechnicalResponse,
  ApproveResponse,
  StageHandlerResponse,
  CreatePoPayload,
  CreateProductPayload,
  CreateProductResponse,
  CreateSupplierPayload,
  DealDetail,
  DealListResponse,
  Delivery,
  DeliveryBoard,
  DeliveryStickers,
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
  StageComment,
  StageKey,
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
} from "@/lib/order-tracking/types"

export const otKeys = {
  all: ["order-tracking"] as const,
  deals: (p: DealListParams) => [...otKeys.all, "deals", p] as const,
  importFailures: () => [...otKeys.all, "import-failures"] as const,
  deal: (id: string) => [...otKeys.all, "deal", id] as const,
  timeline: (id: string) => [...otKeys.all, "timeline", id] as const,
  myStages: () => [...otKeys.all, "my-stages"] as const,
  dashboard: () => [...otKeys.all, "dashboard"] as const,
  departments: () => ["departments"] as const,
  stageAssignments: (departmentId: number | null) =>
    [...otKeys.all, "stage-assignments", departmentId] as const,
  unpaidDeals: (id: string) => [...otKeys.all, "unpaid-deals", id] as const,
  // Outside "all": refreshing it after the invoice is issued would only fail.
  invoicePreview: (id: string, selections: InvoiceSelections | null) =>
    ["invoice-preview", id, selections] as const,
  purchaseOrders: (dealId: string) =>
    [...otKeys.all, "purchase-orders", dealId] as const,
  receivingReports: (dealId: string) =>
    [...otKeys.all, "receiving-reports", dealId] as const,
  poPreview: (poId: number) => [...otKeys.all, "po-preview", poId] as const,
  suppliers: (q: string) => [...otKeys.all, "suppliers", q] as const,
  products: (q: string, supplierId: number | null) =>
    [...otKeys.all, "products", q, supplierId] as const,
  lookup: (type: string, params?: Record<string, string>) =>
    [...otKeys.all, "lookups", type, params ?? {}] as const,
  deliveryStickers: (dealId: string) =>
    [...otKeys.all, "delivery-stickers", dealId] as const,
  deliveryProofPhoto: (dealId: string) =>
    [...otKeys.all, "delivery-proof-photo", dealId] as const,
  deliveryBoard: (date: string) =>
    [...otKeys.all, "delivery-board", date] as const,
  collection: (dealId: string) =>
    [...otKeys.all, "collection", dealId] as const,
  unpaidReport: (asOf: string) =>
    [...otKeys.all, "unpaid-report", asOf] as const,
  comments: (dealId: string) => [...otKeys.all, "comments", dealId] as const,
  assignees: (dealId: string, stage: StageKey) =>
    [...otKeys.all, "assignees", dealId, stage] as const,
  mentions: (page: number) => [...otKeys.all, "mentions", page] as const,
  cheques: (poId: number) => [...otKeys.all, "cheques", poId] as const,
  printCheque: (chequeId: string) =>
    [...otKeys.all, "print-cheque", chequeId] as const,
  technical: (dealId: string) => [...otKeys.all, "technical", dealId] as const,
  document: (dealId: string, type: PrintableDocumentType) =>
    [...otKeys.all, "document", dealId, type] as const,
}

// Returned so a mutation's onSuccess waits for the refetch: the toast and the
// closed modal then appear together with the updated cards, not before them.
// otKeys.all covers the deal, its timeline and its purchase orders.
function invalidateDeal(queryClient: QueryClient) {
  return queryClient.invalidateQueries({ queryKey: otKeys.all })
}

export function useDeals(params: DealListParams) {
  return useQuery<DealListResponse, ApiError>({
    queryKey: otKeys.deals(params),
    queryFn: () => orderTrackingApi.list(params),
    placeholderData: keepPreviousData,
  })
}

export function useImportFailures() {
  return useQuery<ImportFailureList, ApiError>({
    queryKey: otKeys.importFailures(),
    queryFn: () => orderTrackingApi.importFailures(),
  })
}

export function useRetryImport() {
  const queryClient = useQueryClient()
  return useMutation<unknown, ApiError, number>({
    mutationFn: (failureId) => orderTrackingApi.retryImport(failureId),
    retry: false,
    // Success adds a deal, and a failed check changes the reason.
    onSettled: () => queryClient.invalidateQueries({ queryKey: otKeys.all }),
  })
}

export function useDeal(id: string) {
  return useQuery<DealDetail, ApiError>({
    queryKey: otKeys.deal(id),
    queryFn: () => orderTrackingApi.get(id),
    enabled: !!id,
  })
}

export function useTimeline(id: string) {
  return useQuery<TimelineResponse["data"], ApiError>({
    queryKey: otKeys.timeline(id),
    queryFn: () => orderTrackingApi.timeline(id),
    enabled: !!id,
  })
}

export function useStageDashboard(enabled = true) {
  return useQuery<StageDashboard, ApiError>({
    queryKey: otKeys.dashboard(),
    queryFn: () => orderTrackingApi.dashboard(),
    enabled,
    staleTime: 60_000,
  })
}

export function useMyStages() {
  return useQuery<MyStage[], ApiError>({
    queryKey: otKeys.myStages(),
    queryFn: () => orderTrackingApi.myStages(),
    staleTime: 5 * 60_000,
  })
}

export function useStageAssignments(
  departmentId: number | null,
  enabled = true
) {
  return useQuery<StageAssignmentList, ApiError>({
    queryKey: otKeys.stageAssignments(departmentId),
    queryFn: () => orderTrackingApi.stageAssignments(departmentId ?? undefined),
    enabled,
  })
}

export function useDepartments(enabled: boolean) {
  return useQuery<DepartmentOption[], ApiError>({
    queryKey: otKeys.departments(),
    queryFn: () => orderTrackingApi.departments(),
    enabled,
    staleTime: 5 * 60_000,
  })
}

export function useUpdateStageAssignment(departmentId: number | null) {
  const queryClient = useQueryClient()
  return useMutation<
    StageAssignmentRow,
    ApiError,
    { userId: number; assigned: boolean }
  >({
    mutationFn: ({ userId, assigned }) =>
      orderTrackingApi.updateStageAssignment(userId, assigned),
    retry: false,
    onSuccess: (row) => {
      queryClient.setQueryData<StageAssignmentList>(
        otKeys.stageAssignments(departmentId),
        (list) =>
          list && {
            ...list,
            data: list.data.map((r) => (r.user_id === row.user_id ? row : r)),
          }
      )
    },
  })
}

export function useLookup(
  type: string,
  params?: Record<string, string>,
  enabled = true
) {
  return useQuery<LookupItem[], ApiError>({
    queryKey: otKeys.lookup(type, params),
    queryFn: () => orderTrackingApi.lookup(type, params),
    enabled,
    retry: false,
  })
}

export function useValidateDeal(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<ValidateResponse, ApiError, ValidatePayload>({
    mutationFn: (payload) => orderTrackingApi.validate(dealId, payload),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      // 422 writes a check.failed event; 409 means it was approved elsewhere.
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
      if (error.status === 409) {
        void queryClient.invalidateQueries({ queryKey: otKeys.deal(dealId) })
      }
    },
  })
}

// Approve, hold, release and return share their cache handling: 409 means the
// deal changed elsewhere, so reload it.
function useAccountingDecision<TData, TPayload>(
  dealId: string,
  mutationFn: (payload: TPayload) => Promise<TData>
) {
  const queryClient = useQueryClient()
  return useMutation<TData, ApiError, TPayload>({
    mutationFn,
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 409) {
        void queryClient.invalidateQueries({ queryKey: otKeys.deal(dealId) })
      }
    },
  })
}

export function useApproveDeal(dealId: string) {
  return useAccountingDecision<ApproveResponse, ApprovePayload>(
    dealId,
    (payload) => orderTrackingApi.approve(dealId, payload)
  )
}

export function useReturnDeal(dealId: string) {
  return useAccountingDecision<ReturnResponse, ReasonPayload>(
    dealId,
    (payload) => orderTrackingApi.return(dealId, payload)
  )
}

export function useHoldDeal(dealId: string) {
  return useAccountingDecision<HoldResponse, ReasonPayload>(dealId, (payload) =>
    orderTrackingApi.hold(dealId, payload)
  )
}

export function useReleaseDeal(dealId: string) {
  return useAccountingDecision<HoldResponse, void>(dealId, () =>
    orderTrackingApi.release(dealId)
  )
}

export function useUnpaidDeals(dealId: string, enabled: boolean) {
  return useQuery<UnpaidDeal[], ApiError>({
    queryKey: otKeys.unpaidDeals(dealId),
    queryFn: () => orderTrackingApi.unpaidDeals(dealId),
    enabled,
  })
}

// Recomputes whenever the selections change; null means the form is incomplete.
export function useInvoicePreview(
  dealId: string,
  selections: InvoiceSelections | null
) {
  return useQuery<InvoicePreview, ApiError>({
    queryKey: otKeys.invoicePreview(dealId, selections),
    queryFn: () => orderTrackingApi.previewInvoice(dealId, selections!),
    enabled: selections !== null,
    gcTime: 0,
    retry: false,
  })
}

export function useIssueInvoice(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<IssueInvoiceResponse, ApiError, IssueInvoicePayload>({
    mutationFn: (payload) => orderTrackingApi.issueInvoice(dealId, payload),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}

export function useSetStageHandler(dealId: string, stage: StageKey) {
  const queryClient = useQueryClient()
  return useMutation<StageHandlerResponse["data"], ApiError, number | null>({
    mutationFn: (userId) =>
      orderTrackingApi.setStageHandler(dealId, stage, userId),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      // 409: someone claimed it first or the stage moved on; show the latest.
      if (error.status === 409) invalidateDeal(queryClient)
    },
  })
}

export function useMoveStage(dealId: string, stage: MovableStage) {
  const queryClient = useQueryClient()
  return useMutation<MoveStageResponse, ApiError, MoveStagePayload>({
    mutationFn: (payload) => orderTrackingApi.moveStage(dealId, stage, payload),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      // A failed StageReady check is written to the timeline; a 409 means the
      // deal changed under us.
      if (error.status === 422 || error.status === 409) {
        invalidateDeal(queryClient)
      }
    },
  })
}

export function useDocument(dealId: string, type: PrintableDocumentType) {
  return useQuery<PrintableDocument, ApiError>({
    queryKey: otKeys.document(dealId, type),
    queryFn: () => orderTrackingApi.document(dealId, type),
    enabled: !!dealId,
    retry: false,
  })
}

export function usePurchaseOrders(dealId: string) {
  return useQuery<PurchaseOrderPreview[], ApiError>({
    queryKey: otKeys.purchaseOrders(dealId),
    queryFn: () => orderTrackingApi.listPurchaseOrders(dealId),
    enabled: !!dealId,
  })
}

export function useCreatePurchaseOrder(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<PurchaseOrderPreview, ApiError, CreatePoPayload>({
    mutationFn: (payload) =>
      orderTrackingApi.createPurchaseOrder(dealId, payload),
    retry: false,
    // po.drafted lands on the timeline; stage statuses do not change on create.
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}

export function useUpdatePoTerms(dealId: string, poId: number) {
  const queryClient = useQueryClient()
  return useMutation<PurchaseOrderPreview, ApiError, UpdatePoTermsPayload>({
    mutationFn: (payload) =>
      orderTrackingApi.updatePurchaseOrderTerms(poId, payload),
    retry: false,
    onSuccess: (po) => {
      queryClient.setQueryData(otKeys.poPreview(poId), po)
      invalidateDeal(queryClient)
    },
  })
}

export function useSupplierSearch(q: string, enabled: boolean) {
  return useQuery<Supplier[], ApiError>({
    queryKey: otKeys.suppliers(q),
    queryFn: () => orderTrackingApi.searchSuppliers(q),
    enabled,
    placeholderData: keepPreviousData,
  })
}

// Passing the supplier makes the API include the last cost paid to them.
export function useProductSearch(
  q: string,
  supplierId: number | null,
  enabled: boolean
) {
  return useQuery<Product[], ApiError>({
    queryKey: otKeys.products(q, supplierId),
    queryFn: () => orderTrackingApi.searchProducts(q, supplierId),
    enabled,
  })
}

export function useCreateSupplier() {
  const queryClient = useQueryClient()
  return useMutation<Supplier, ApiError, CreateSupplierPayload>({
    mutationFn: (payload) => orderTrackingApi.createSupplier(payload),
    retry: false,
    onSuccess: () =>
      void queryClient.invalidateQueries({
        queryKey: [...otKeys.all, "suppliers"],
      }),
  })
}

export function useCreateProduct() {
  const queryClient = useQueryClient()
  return useMutation<CreateProductResponse, ApiError, CreateProductPayload>({
    mutationFn: (payload) => orderTrackingApi.createProduct(payload),
    retry: false,
    onSuccess: () =>
      void queryClient.invalidateQueries({
        queryKey: [...otKeys.all, "products"],
      }),
  })
}

export function useGeneratePurchaseOrder(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<GeneratePoResponse, ApiError, number>({
    mutationFn: (poId) => orderTrackingApi.generatePurchaseOrder(poId),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      // 422 writes a check.failed event (PoLocked, DuplicatePo).
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}

export function useLookupPurchaseOrder() {
  return useMutation<PurchaseOrderLookup, ApiError, string>({
    mutationFn: (poNumber) => orderTrackingApi.lookupPurchaseOrder(poNumber),
    retry: false,
  })
}

interface ReceiveVariables {
  poNumber: string
  rrId: number | null // the saved report being continued, if any
  post: boolean
  payload: ReceivePayload
}

export function useReceivingReports(dealId: string) {
  return useQuery<ReceivingReport[], ApiError>({
    queryKey: otKeys.receivingReports(dealId),
    queryFn: () => orderTrackingApi.receivingReports(dealId),
  })
}

export function useReceiveReport(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<ReceiveResponse, ApiError, ReceiveVariables>({
    mutationFn: async ({ poNumber, rrId, post, payload }) => {
      if (rrId === null) {
        return orderTrackingApi.receiveReport({
          ...payload,
          po_number: poNumber,
          post,
        })
      }
      const saved = await orderTrackingApi.updateReceivingReport(rrId, payload)
      return post ? orderTrackingApi.postReceivingReport(rrId) : saved
    },
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}

// The deal's delivery, read through its stickers: null until one is scheduled.
export function useDeliveryStickers(dealId: string, enabled = true) {
  return useQuery<DeliveryStickers | null, ApiError>({
    queryKey: otKeys.deliveryStickers(dealId),
    queryFn: async () => {
      try {
        return await orderTrackingApi.deliveryStickers(dealId)
      } catch (error) {
        if (error instanceof ApiError && error.status === 404) return null
        throw error
      }
    },
    enabled: !!dealId && enabled,
  })
}

export function useTechnical(dealId: string, enabled = true) {
  return useQuery<TechnicalDetail, ApiError>({
    queryKey: otKeys.technical(dealId),
    queryFn: () => orderTrackingApi.technical(dealId),
    enabled: !!dealId && enabled,
  })
}

// An object URL for the proof photo. DeliveryProvider revokes it on unmount,
// so gcTime 0 makes the next mount fetch a fresh one.
export function useDeliveryProofPhoto(dealId: string, enabled: boolean) {
  return useQuery<string, ApiError>({
    queryKey: otKeys.deliveryProofPhoto(dealId),
    queryFn: async () =>
      URL.createObjectURL(await orderTrackingApi.deliveryProofPhoto(dealId)),
    enabled: !!dealId && enabled,
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
  })
}

export function useDeliveryBoard(date: string) {
  return useQuery<DeliveryBoard, ApiError>({
    queryKey: otKeys.deliveryBoard(date),
    queryFn: () => orderTrackingApi.deliveryBoard(date),
    enabled: !!date,
    placeholderData: keepPreviousData,
  })
}

// Delivery actions write check.failed on 422 and 403 when the stage moved on.
function useDeliveryMutation<TData, TVariables>(
  dealId: string,
  mutationFn: (variables: TVariables) => Promise<TData>
) {
  const queryClient = useQueryClient()
  return useMutation<TData, ApiError, TVariables>({
    mutationFn,
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 422 || error.status === 403) {
        invalidateDeal(queryClient)
      }
    },
  })
}

export function useApproveTechnical(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<ApproveTechnicalResponse, ApiError, void>({
    mutationFn: () => orderTrackingApi.approveTechnical(dealId),
    retry: false,
    // otKeys.all also refreshes the technical query.
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      // 409: already approved elsewhere; 403: the stage is not in progress.
      if (error.status === 409 || error.status === 403) {
        invalidateDeal(queryClient)
      }
    },
  })
}

export function useScheduleDelivery(dealId: string) {
  return useDeliveryMutation<Delivery, ScheduleDeliveryPayload>(
    dealId,
    (payload) => orderTrackingApi.scheduleDelivery(dealId, payload)
  )
}

export function useConfirmDelivery(dealId: string) {
  return useDeliveryMutation<
    ConfirmDeliveryResponse,
    { deliveryId: number; proofPhoto: File; codCollectedAmount: string | null }
  >(dealId, ({ deliveryId, ...payload }) =>
    orderTrackingApi.confirmDelivery(deliveryId, payload)
  )
}

// The deal's collection: null until the deal has an invoice.
export function useCollection(dealId: string, enabled = true) {
  return useQuery<Collection | null, ApiError>({
    queryKey: otKeys.collection(dealId),
    queryFn: async () => {
      try {
        return await orderTrackingApi.collection(dealId)
      } catch (error) {
        if (error instanceof ApiError && error.status === 404) return null
        throw error
      }
    },
    enabled: !!dealId && enabled,
  })
}

export function useUnpaidReport(asOf: string) {
  return useQuery<UnpaidReport, ApiError>({
    queryKey: otKeys.unpaidReport(asOf),
    queryFn: () => orderTrackingApi.unpaidReport(asOf),
    enabled: !!asOf,
    placeholderData: keepPreviousData,
  })
}

// Collection writes check.failed on 422 (InvoiceExists, AmountLimit,
// Certificate2307) and 403 once the stage is done.
function useCollectionMutation<TData, TVariables>(
  dealId: string,
  mutationFn: (variables: TVariables) => Promise<TData>
) {
  const queryClient = useQueryClient()
  return useMutation<TData, ApiError, TVariables>({
    mutationFn,
    retry: false,
    onSuccess: () => invalidateDeal(queryClient),
    onError: (error) => {
      if (error.status === 422 || error.status === 403) {
        invalidateDeal(queryClient)
      }
    },
  })
}

export function useRecordPayment(dealId: string) {
  return useCollectionMutation<RecordPaymentResponse, RecordPaymentPayload>(
    dealId,
    (payload) => orderTrackingApi.recordPayment(dealId, payload)
  )
}

export function useRecord2307(dealId: string) {
  return useCollectionMutation<Collection, string>(dealId, (receivedOn) =>
    orderTrackingApi.record2307(dealId, receivedOn)
  )
}

// Every comment on the deal, oldest first; callers filter by stage.
export function useComments(dealId: string) {
  return useQuery<StageComment[], ApiError>({
    queryKey: otKeys.comments(dealId),
    queryFn: () => orderTrackingApi.comments(dealId),
    enabled: !!dealId,
  })
}

export function useStageAssignees(dealId: string, stage: StageKey) {
  return useQuery<UserRef[], ApiError>({
    queryKey: otKeys.assignees(dealId, stage),
    queryFn: () => orderTrackingApi.stageAssignees(dealId, stage),
    enabled: !!dealId,
    staleTime: 5 * 60_000,
  })
}

export function useAddComment(dealId: string, stage: StageKey) {
  const queryClient = useQueryClient()
  return useMutation<StageComment, ApiError, AddCommentPayload>({
    mutationFn: (payload) =>
      orderTrackingApi.addComment(dealId, stage, payload),
    retry: false,
    onSuccess: (comment) => {
      queryClient.setQueryData<StageComment[]>(
        otKeys.comments(dealId),
        (current) => (current ? [...current, comment] : [comment])
      )
      // comment.added lands on the timeline.
      void queryClient.invalidateQueries({ queryKey: otKeys.timeline(dealId) })
    },
  })
}

export function useMentions(page: number) {
  return useQuery<MentionList, ApiError>({
    queryKey: otKeys.mentions(page),
    queryFn: () => orderTrackingApi.mentions(page),
    placeholderData: keepPreviousData,
  })
}

export function useCheques(poId: number) {
  return useQuery<SupplierCheque[], ApiError>({
    queryKey: otKeys.cheques(poId),
    queryFn: () => orderTrackingApi.cheques(poId),
  })
}

export function usePrintCheque(chequeId: string) {
  return useQuery<PrintableCheque, ApiError>({
    queryKey: otKeys.printCheque(chequeId),
    queryFn: () => orderTrackingApi.printCheque(chequeId),
    enabled: !!chequeId,
    retry: false,
  })
}

export function useCreateCheque(dealId: string, poId: number) {
  const queryClient = useQueryClient()
  return useMutation<SupplierCheque, ApiError, CreateChequePayload>({
    mutationFn: (payload) => orderTrackingApi.createCheque(poId, payload),
    retry: false,
    // cheque.created and check.failed both land on the deal's timeline.
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: otKeys.cheques(poId) })
      void queryClient.invalidateQueries({ queryKey: otKeys.timeline(dealId) })
    },
  })
}
