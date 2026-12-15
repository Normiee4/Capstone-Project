"use client"

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
  type QueryClient,
} from "@tanstack/react-query"
import { ApiError } from "@/lib/api/client"
import { orderTrackingApi, type DealListParams } from "@/lib/api/order-tracking"
import type {
  ApproveResponse,
  CreatePoPayload,
  DealDetail,
  DealListResponse,
  GeneratePoResponse,
  LookupItem,
  MyStage,
  PurchaseOrderLookup,
  PurchaseOrderPreview,
  ReceiveResponse,
  ReturnPayload,
  ReturnResponse,
  TimelineResponse,
  ValidatePayload,
  ValidateResponse,
} from "@/lib/order-tracking/types"

export const otKeys = {
  all: ["order-tracking"] as const,
  deals: (p: DealListParams) => [...otKeys.all, "deals", p] as const,
  deal: (id: string) => [...otKeys.all, "deal", id] as const,
  timeline: (id: string) => [...otKeys.all, "timeline", id] as const,
  myStages: () => [...otKeys.all, "my-stages"] as const,
  purchaseOrders: (dealId: string) =>
    [...otKeys.all, "purchase-orders", dealId] as const,
  poPreview: (poId: number) => [...otKeys.all, "po-preview", poId] as const,
  lookup: (type: string, params?: Record<string, string>) =>
    [...otKeys.all, "lookups", type, params ?? {}] as const,
}

function invalidateDeal(queryClient: QueryClient, dealId: string) {
  void queryClient.invalidateQueries({ queryKey: otKeys.deal(dealId) })
  void queryClient.invalidateQueries({ queryKey: otKeys.timeline(dealId) })
  void queryClient.invalidateQueries({
    queryKey: otKeys.purchaseOrders(dealId),
  })
  void queryClient.invalidateQueries({ queryKey: otKeys.all })
}

export function useDeals(params: DealListParams) {
  return useQuery<DealListResponse, ApiError>({
    queryKey: otKeys.deals(params),
    queryFn: () => orderTrackingApi.list(params),
    placeholderData: keepPreviousData,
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

export function useMyStages() {
  return useQuery<MyStage[], ApiError>({
    queryKey: otKeys.myStages(),
    queryFn: () => orderTrackingApi.myStages(),
    staleTime: 5 * 60_000,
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
    onSuccess: () => invalidateDeal(queryClient, dealId),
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

export function useApproveDeal(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<ApproveResponse, ApiError, void>({
    mutationFn: () => orderTrackingApi.approve(dealId),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient, dealId),
    onError: (error) => {
      if (error.status === 409) {
        void queryClient.invalidateQueries({ queryKey: otKeys.deal(dealId) })
      }
    },
  })
}

export function useReturnDeal(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<ReturnResponse, ApiError, ReturnPayload>({
    mutationFn: (payload) => orderTrackingApi.return(dealId, payload),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient, dealId),
    onError: (error) => {
      if (error.status === 409) {
        void queryClient.invalidateQueries({ queryKey: otKeys.deal(dealId) })
      }
    },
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
    mutationFn: (payload) => orderTrackingApi.createPurchaseOrder(dealId, payload),
    retry: false,
    // po.drafted lands on the timeline; stage statuses do not change on create.
    onSuccess: () => invalidateDeal(queryClient, dealId),
    onError: (error) => {
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}

export function useGeneratePurchaseOrder(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<GeneratePoResponse, ApiError, number>({
    mutationFn: (poId) => orderTrackingApi.generatePurchaseOrder(poId),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient, dealId),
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

export function useReceiveReport(dealId: string) {
  const queryClient = useQueryClient()
  return useMutation<
    ReceiveResponse,
    ApiError,
    Parameters<typeof orderTrackingApi.receiveReport>[0]
  >({
    mutationFn: (payload) => orderTrackingApi.receiveReport(payload),
    retry: false,
    onSuccess: () => invalidateDeal(queryClient, dealId),
    onError: (error) => {
      if (error.status === 422) {
        void queryClient.invalidateQueries({
          queryKey: otKeys.timeline(dealId),
        })
      }
    },
  })
}
