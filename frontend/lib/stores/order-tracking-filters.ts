import { create } from "zustand"
import type { DealStatus } from "@/lib/order-tracking/types"

interface OrderTrackingFiltersStore {
  status: DealStatus | "all"
  search: string
  page: number
  setStatus: (v: DealStatus | "all") => void
  setSearch: (v: string) => void
  setPage: (v: number) => void
  clear: () => void
}

export const useOrderTrackingFilters = create<OrderTrackingFiltersStore>(
  (set) => ({
    status: "all",
    search: "",
    page: 1,
    // Every filter change sends the user back to page 1.
    setStatus: (status) => set({ status, page: 1 }),
    setSearch: (search) => set({ search, page: 1 }),
    setPage: (page) => set({ page }),
    clear: () => set({ status: "all", search: "", page: 1 }),
  })
)
