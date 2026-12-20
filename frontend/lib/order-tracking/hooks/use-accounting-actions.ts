"use client"

import * as React from "react"
import { accountingState } from "@/lib/order-tracking/stages"
import type {
  AccountingReview,
  StageDetail,
  StageStatus,
} from "@/lib/order-tracking/types"

export type AccountingActionKind =
  "validate" | "approve" | "hold" | "release" | "return"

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
  const held = review?.held_at != null
  const openStatus =
    status === "in_progress" || status === "partial" || status === "returned"

  const showValidate = canValidate && status !== "done" && !approved
  const validateEnabled = openStatus && !held && !stagePending
  const showApprove = canApprove && !approved
  const approveEnabled =
    validated &&
    !held &&
    (status === "in_progress" || status === "partial") &&
    !stagePending
  const showReturn = canApprove
  const returnEnabled = status === "in_progress" && !held && !stagePending
  const showHold = canApprove && !approved && !held
  const holdEnabled = status === "in_progress" && !stagePending
  const showRelease = canApprove && held

  const [validateOpen, setValidateOpen] = React.useState(false)
  const [approveOpen, setApproveOpen] = React.useState(false)
  const [holdOpen, setHoldOpen] = React.useState(false)
  const [returnOpen, setReturnOpen] = React.useState(false)

  function disabledTitle(kind: AccountingActionKind): string {
    if (stagePending) return "Checking your Accounting stage assignment…"
    if (held) return "Release the hold first"
    if (kind === "validate") return "Accounting is not active"
    if (kind === "approve") {
      return status === "returned"
        ? "Re-validate after return"
        : "Validate the deal first"
    }
    if (kind === "return" && status === "returned") return "Already returned"
    return "Accounting must be In progress"
  }

  const state = accountingState(review, status)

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
      kind: "hold",
      show: showHold,
      enabled: holdEnabled,
      title: holdEnabled ? undefined : disabledTitle("hold"),
    },
    { kind: "release", show: showRelease, enabled: !stagePending },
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
    hold: setHoldOpen,
    return: setReturnOpen,
  } as const
  type ModalKind = keyof typeof modalSetters

  const modals = {
    validateOpen,
    approveOpen,
    holdOpen,
    returnOpen,
    open: (kind: ModalKind) => modalSetters[kind](true),
    close: (kind: ModalKind) => modalSetters[kind](false),
  }

  return { state, actions, modals }
}
