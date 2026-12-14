"use client"

import * as React from "react"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useDeals } from "@/lib/order-tracking/queries"
import { useOrderTrackingFilters } from "@/lib/stores/order-tracking-filters"
import { useDebouncedValue } from "./use-debounced-value"

const PER_PAGE = 20

export function useDealsList() {
  const { isLoading: authLoading, isAuthenticated } = useAuth()
  const {
    stage,
    status,
    search,
    page,
    setStage,
    setStatus,
    setSearch,
    setPage,
  } = useOrderTrackingFilters()

  const q = useDebouncedValue(search.trim(), 250)

  const params = React.useMemo(
    () => ({
      stage: stage === "all" ? null : stage,
      status: status === "all" ? null : status,
      q: q || undefined,
      page,
      per_page: PER_PAGE,
    }),
    [stage, status, q, page]
  )

  const deals = useDeals(params)

  const error = deals.error
  const errorStatus = error instanceof ApiError ? error.status : 0
  const filtered = stage !== "all" || status !== "all" || q.length > 0

  let errorView: "401" | "403" | "server" | null = null
  let errorMessage: string | null = null
  if (errorStatus === 401) {
    errorView = "401"
  } else if (errorStatus === 403) {
    errorView = "403"
  } else if (error) {
    errorView = "server"
    errorMessage =
      errorStatus === 0 ? "Unable to reach the server." : error.message
  }

  const lastPage = deals.data?.meta.last_page ?? 1

  return {
    authLoading,
    isAuthenticated,
    stage,
    status,
    search,
    onStage: setStage,
    onStatus: setStatus,
    onSearch: setSearch,
    setPage,
    deals,
    errorView,
    errorMessage,
    retry: () => void deals.refetch(),
    filtered,
    page: Math.min(page, lastPage),
  }
}
