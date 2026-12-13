"use client"

import { useParams } from "next/navigation"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useDeal, useMyStages, useTimeline } from "@/lib/order-tracking/queries"
import {
  DEAL_STATUS_META,
  currentBanner,
  currentStage,
} from "@/lib/order-tracking/stages"

export function useDealDetail() {
  const { dealId } = useParams<{ dealId: string }>()
  const { user, isLoading: authLoading, hasAction } = useAuth()

  const dealQuery = useDeal(dealId)
  const timelineQuery = useTimeline(dealId)
  const myStages = useMyStages()

  const deal = dealQuery.data
  const error = dealQuery.error
  const errorStatus = error instanceof ApiError ? error.status : 0

  let errorView: "401" | "403" | "404" | "server" | null = null
  let errorMessage: string | null = null
  if (errorStatus === 401) {
    errorView = "401"
  } else if (errorStatus === 403) {
    errorView = "403"
  } else if (errorStatus === 404) {
    errorView = "404"
  } else if (error) {
    errorView = "server"
    errorMessage =
      errorStatus === 0 ? "Unable to reach the server." : error.message
  }

  const accountingStage = deal?.stages.find((s) => s.stage === "accounting")
  // While my-stages is pending the Accounting buttons render disabled, never flash-hidden.
  const stagePending = myStages.isPending
  const stageOk =
    stagePending ||
    Boolean(myStages.data?.some((s) => s.stage === "accounting")) ||
    user?.role === "super_admin" ||
    user?.role === "dept_head"
  const canValidate = hasAction("tracking.act") && stageOk
  const canApprove = hasAction("tracking.stage.approve") && stageOk

  const banner = deal
    ? currentBanner(currentStage(deal.stages, deal.status))
    : null
  const overall = deal ? DEAL_STATUS_META[deal.overall_status] : null

  return {
    dealId,
    authLoading,
    dealLoading: dealQuery.isPending,
    deal,
    timelineEvents: timelineQuery.data?.timeline ?? [],
    timelineLoading: timelineQuery.isPending,
    errorView,
    errorMessage,
    retry: () => void dealQuery.refetch(),
    banner,
    overall,
    accountingStage,
    stagePending,
    canValidate,
    canApprove,
  }
}
