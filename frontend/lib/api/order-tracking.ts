import { apiRequest } from "./client"
import type {
  ApproveResponse,
  DealDetail,
  DealListResponse,
  LookupItem,
  MyStage,
  ReturnPayload,
  ReturnResponse,
  StageKey,
  DealStatus,
  TimelineResponse,
  ValidatePayload,
  ValidateResponse,
} from "@/lib/order-tracking/types"

export interface DealListParams {
  stage?: StageKey | null
  status?: DealStatus | null
  q?: string
  page?: number
  per_page?: number
}

export const orderTrackingApi = {
  list(params?: DealListParams) {
    const query = new URLSearchParams()
    // shortcut: backend stage filter matches stage existence, upgrade when backend filters by active stage
    if (params?.stage) query.set("stage", params.stage)
    if (params?.status) query.set("status", params.status)
    if (params?.q) query.set("q", params.q)
    if (params?.page) query.set("page", String(params.page))
    if (params?.per_page) query.set("per_page", String(params.per_page))
    const suffix = query.toString() ? `?${query.toString()}` : ""
    return apiRequest<DealListResponse>(`/order-tracking/deals${suffix}`)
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

  async myStages() {
    const res = await apiRequest<{ data: MyStage[] } | MyStage[]>(
      "/order-tracking/my-stages"
    )
    return Array.isArray(res) ? res : res.data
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

  approve(dealId: string) {
    return apiRequest<ApproveResponse>(
      `/order-tracking/deals/${dealId}/accounting/approve`,
      { method: "POST" }
    )
  },

  return(dealId: string, payload: ReturnPayload) {
    return apiRequest<ReturnResponse>(
      `/order-tracking/deals/${dealId}/accounting/return`,
      { method: "POST", body: payload }
    )
  },
}
