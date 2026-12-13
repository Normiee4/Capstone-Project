import { create } from "zustand"
import type { DealStatus, StageKey } from "@/lib/order-tracking/types"

interface OrderTrackingFiltersStore {
  stage: StageKey | "all"
  status: DealStatus | "all"
  search: string
  page: number
  setStage: (v: StageKey | "all") => void
  setStatus: (v: DealStatus | "all") => void
  setSearch: (v: string) => void
  setPage: (v: number) => void
}

export const useOrderTrackingFilters = create<OrderTrackingFiltersStore>(
  (set) => ({
    stage: "all",
    status: "all",
    search: "",
    page: 1,
    // Every filter change sends the user back to page 1.
    setStage: (stage) => set({ stage, page: 1 }),
    setStatus: (status) => set({ status, page: 1 }),
    setSearch: (search) => set({ search, page: 1 }),
    setPage: (page) => set({ page }),
  })
)
