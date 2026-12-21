"use client"

import { useParams } from "next/navigation"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useDeal, useMyStages, useTimeline } from "@/lib/order-tracking/queries"
import { DEAL_STATUS_META } from "@/lib/order-tracking/stages"
import type { StageKey } from "@/lib/order-tracking/types"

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
  const purchasingStage = deal?.stages.find((s) => s.stage === "purchasing")
  const inventoryStage = deal?.stages.find((s) => s.stage === "inventory")
  const technicalStage = deal?.stages.find((s) => s.stage === "technical")
  const invoiceStage = deal?.stages.find((s) => s.stage === "invoice")
  const deliveryStage = deal?.stages.find((s) => s.stage === "delivery")
  const collectionStage = deal?.stages.find((s) => s.stage === "collection")
  // While my-stages is pending the stage buttons render disabled, never flash-hidden.
  const stagePending = myStages.isPending
  const stageAssigned = (stage: StageKey) =>
    stagePending ||
    Boolean(myStages.data?.some((s) => s.stage === stage)) ||
    user?.role === "super_admin" ||
    user?.role === "dept_head"
  const canValidate = hasAction("tracking.act") && stageAssigned("accounting")
  const canApprove =
    hasAction("tracking.stage.approve") && stageAssigned("accounting")
  const canPurchase = hasAction("tracking.act") && stageAssigned("purchasing")
  const canReceive = hasAction("tracking.act") && stageAssigned("inventory")
  const canApproveTechnical =
    hasAction("tracking.stage.approve") && stageAssigned("technical")
  const canInvoice = hasAction("tracking.act") && stageAssigned("invoice")
  const canDeliver = hasAction("tracking.act") && stageAssigned("delivery")
  const canCollect = hasAction("tracking.act") && stageAssigned("collection")
  // "Move to next stage" needs the same right as working on the stage.
  const canMove = (stage: StageKey) =>
    hasAction("tracking.act") && stageAssigned(stage)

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
    overall,
    accountingStage,
    purchasingStage,
    inventoryStage,
    technicalStage,
    invoiceStage,
    deliveryStage,
    collectionStage,
    stagePending,
    canValidate,
    canApprove,
    canPurchase,
    canReceive,
    canApproveTechnical,
    canInvoice,
    canDeliver,
    canCollect,
    canMove,
  }
}
