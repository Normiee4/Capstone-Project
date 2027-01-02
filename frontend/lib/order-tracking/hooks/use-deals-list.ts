"use client"

import * as React from "react"
import { useRouter, useSearchParams } from "next/navigation"
import { ApiError } from "@/lib/api/client"
import type { HandledBy } from "@/lib/api/order-tracking"
import { useAuth } from "@/lib/auth"
import { useDeals } from "@/lib/order-tracking/queries"
import { isMovable } from "@/lib/order-tracking/stages"
import type { MovableStage } from "@/lib/order-tracking/types"
import { useOrderTrackingFilters } from "@/lib/stores/order-tracking-filters"
import { useDebouncedValue } from "./use-debounced-value"

// OT-READ-01: more than 15 deals paginate, matching the API default.
const PER_PAGE = 15

export function useDealsList() {
  const { isLoading: authLoading, isAuthenticated } = useAuth()
  const { status, search, page, setStatus, setSearch, setPage, clear } =
    useOrderTrackingFilters()

  const q = useDebouncedValue(search.trim(), 250)

  // The Overview links here with ?stage=delivery&handled_by=me|none (v7.5).
  const router = useRouter()
  const searchParams = useSearchParams()
  const urlStage = searchParams.get("stage") ?? ""
  const urlHandledBy = searchParams.get("handled_by")
  const handlerFilter: { stage: MovableStage; handledBy: HandledBy } | null =
    isMovable(urlStage as MovableStage) &&
    (urlHandledBy === "me" || urlHandledBy === "none")
      ? { stage: urlStage as MovableStage, handledBy: urlHandledBy }
      : null

  const params = React.useMemo(
    () => ({
      status: status === "all" ? null : status,
      q: q || undefined,
      page,
      per_page: PER_PAGE,
      stage: handlerFilter?.stage ?? null,
      handled_by: handlerFilter?.handledBy ?? null,
    }),
    [status, q, page, handlerFilter?.stage, handlerFilter?.handledBy]
  )
  const clearHandlerFilter = () => router.replace("/order-tracking")

  const deals = useDeals(params)

  const error = deals.error
  const errorStatus = error instanceof ApiError ? error.status : 0
  const filtered = status !== "all" || q.length > 0 || handlerFilter !== null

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
    status,
    search,
    onStatus: setStatus,
    onSearch: setSearch,
    onClear: () => {
      clear()
      if (handlerFilter) clearHandlerFilter()
    },
    handlerFilter,
    clearHandlerFilter,
    setPage,
    deals,
    errorView,
    errorMessage,
    retry: () => void deals.refetch(),
    filtered,
    page: Math.min(page, lastPage),
  }
}
