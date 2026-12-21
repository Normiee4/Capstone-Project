"use client"

import { useParams } from "next/navigation"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useDeal, useMyStages, useTimeline } from "@/lib/order-tracking/queries"
import { DEAL_STATUS_META } from "@/lib/order-tracking/stages"
import type { StageKey } from "@/lib/order-tracking/types"

export function useDealDetail() {
  const { dealId } = useParams<{ dealId: string }>()
  const { isLoading: authLoading } = useAuth()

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
  // The server works out each flag with the same rules as the stage actions
  // (v7.2): employees act on their assigned stage, and only the department
  // head approves and moves it.
  const can = (stage: StageKey, flag: "can_act" | "can_approve" | "can_move") =>
    stagePending ||
    Boolean(myStages.data?.find((s) => s.stage === stage)?.[flag])
  const canValidate = can("accounting", "can_act")
  const canApprove = can("accounting", "can_approve")
  const canPurchase = can("purchasing", "can_act")
  const canReceive = can("inventory", "can_act")
  const canApproveTechnical = can("technical", "can_approve")
  const canInvoice = can("invoice", "can_act")
  const canDeliver = can("delivery", "can_act")
  const canCollect = can("collection", "can_act")
  const canMove = (stage: StageKey) => can(stage, "can_move")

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
