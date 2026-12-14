"use client"

import * as React from "react"
import { accountingState } from "@/lib/order-tracking/stages"
import type {
  AccountingReview,
  StageDetail,
  StageStatus,
} from "@/lib/order-tracking/types"

export type AccountingActionKind = "validate" | "approve" | "return"

export interface AccountingAction {
  kind: AccountingActionKind
  show: boolean
  enabled: boolean
  title?: string
}

interface Params {
  review: AccountingReview | null
  accountingStage: StageDetail | undefined
  canValidate: boolean
  // Approve and Return share the tracking.stage.approve permission.
  canApprove: boolean
  stagePending: boolean
}

export function useAccountingActions({
  review,
  accountingStage,
  canValidate,
  canApprove,
  stagePending,
}: Params) {
  const status: StageStatus = accountingStage?.status ?? "not_started"
  const validated = review?.validated_at != null
  const approved = review?.approved_at != null
  const openStatus =
    status === "in_progress" || status === "partial" || status === "returned"

  const showValidate = canValidate && status !== "done" && !approved
  const validateEnabled = openStatus && !stagePending
  const showApprove = canApprove && !approved
  const approveEnabled =
    validated &&
    (status === "in_progress" || status === "partial") &&
    !stagePending
  const showReturn = canApprove
  const returnEnabled = status === "in_progress" && !stagePending

  const [validateOpen, setValidateOpen] = React.useState(false)
  const [approveOpen, setApproveOpen] = React.useState(false)
  const [returnOpen, setReturnOpen] = React.useState(false)

  function disabledTitle(kind: AccountingActionKind): string {
    if (stagePending) return "Checking your Accounting stage assignment…"
    if (kind === "validate") return "Accounting is not active"
    if (kind === "approve") {
      return status === "returned"
        ? "Re-validate after return"
        : "Validate the deal first"
    }
    if (status === "partial") return "Only an In progress deal can be returned"
    if (status === "returned") return "Already returned"
    return "Accounting must be In progress"
  }

  const state = accountingState(review, status)
  const totals: [string, string][] = review
    ? [
        ["Subtotal", review.subtotal],
        ["VAT", review.vat_amount],
        ["Withholding 2307", review.withholding_amount],
        ["Amount due", review.total],
      ]
    : []

  const actions: AccountingAction[] = [
    {
      kind: "validate",
      show: showValidate,
      enabled: validateEnabled,
      title: validateEnabled ? undefined : disabledTitle("validate"),
    },
    {
      kind: "approve",
      show: showApprove,
      enabled: approveEnabled,
      title: approveEnabled ? undefined : disabledTitle("approve"),
    },
    {
      kind: "return",
      show: showReturn,
      enabled: returnEnabled,
      title: returnEnabled ? undefined : disabledTitle("return"),
    },
  ]

  const modalSetters = {
    validate: setValidateOpen,
    approve: setApproveOpen,
    return: setReturnOpen,
  } as const

  const modals = {
    validateOpen,
    approveOpen,
    returnOpen,
    open: (kind: AccountingActionKind) => modalSetters[kind](true),
    close: (kind: AccountingActionKind) => modalSetters[kind](false),
  }

  return { state, totals, actions, modals }
}
