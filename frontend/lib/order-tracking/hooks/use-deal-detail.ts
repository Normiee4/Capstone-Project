"use client"

import { useParams } from "next/navigation"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useDeal, useMyStages, useTimeline } from "@/lib/order-tracking/queries"
import { DEAL_STATUS_META } from "@/lib/order-tracking/stages"
import type { StageKey } from "@/lib/order-tracking/types"

export function useDealDetail() {
  const { dealId } = useParams<{ dealId: string }>()
  const { isLoading: authLoading, user } = useAuth()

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
  const flag = (
    stage: StageKey,
    name: "can_act" | "can_approve" | "can_move"
  ) => Boolean(myStages.data?.find((s) => s.stage === stage)?.[name])
  const can = (stage: StageKey, name: "can_act" | "can_approve" | "can_move") =>
    stagePending || flag(stage, name)
  const handlerOf = (stage: StageKey) =>
    deal?.stages.find((s) => s.stage === stage)?.handler ?? null
  // v7.5: an employee works on a deal's stage only while handling it; the
  // head (who can move the stage) works on any deal of their stage.
  const isHead = (stage: StageKey) => flag(stage, "can_move")
  const canWork = (stage: StageKey) =>
    stagePending ||
    (flag(stage, "can_act") &&
      (isHead(stage) || (user != null && handlerOf(stage)?.id === user.id)))
  const canValidate = canWork("accounting")
  const canApprove = can("accounting", "can_approve")
  const canPurchase = canWork("purchasing")
  const canReceive = canWork("inventory")
  const canApproveTechnical = can("technical", "can_approve")
  const canInvoice = canWork("invoice")
  const canDeliver = canWork("delivery")
  const canCollect = canWork("collection")
  const canMove = (stage: StageKey) => can(stage, "can_move")
  // Who may claim: anyone who could work the stage once handling the deal.
  const canHandle = (stage: StageKey) => flag(stage, "can_act")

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
    canHandle,
    isHead,
    handlerOf,
    userId: user?.id ?? null,
  }
}
