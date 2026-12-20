"use client"

import type { ReactNode } from "react"
import { Pause, Play, Receipt, RotateCcw } from "lucide-react"
import { dateTime } from "@/lib/workspace/format"
import {
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import {
  useAccountingActions,
  type AccountingActionKind,
} from "@/lib/order-tracking/hooks/use-accounting-actions"
import { ApproveModal } from "./approve-modal"
import { HoldModal, ReturnModal } from "./reason-modal"
import { UnpaidDeals } from "./unpaid-deals"
import { ValidateModal } from "./validate-modal"
import { useReleaseDeal, useUnpaidDeals } from "@/lib/order-tracking/queries"
import { useWorkspace } from "@/lib/workspace/store"
import type { AccountingReview, StageDetail } from "@/lib/order-tracking/types"

interface Props {
  dealId: string
  review: AccountingReview | null
  accountingStage: StageDetail | undefined
  canValidate: boolean
  // Approve and Return share the tracking.stage.approve permission.
  canApprove: boolean
  stagePending: boolean
}

const ACTION_LABEL: Record<AccountingActionKind, ReactNode> = {
  validate: "Validate",
  approve: "Approve",
  hold: (
    <>
      <Pause className="size-3.5" /> Hold
    </>
  ),
  release: (
    <>
      <Play className="size-3.5" /> Release hold
    </>
  ),
  return: (
    <>
      <RotateCcw className="size-3.5" /> Return
    </>
  ),
}

export function AccountingPanel({
  dealId,
  review,
  accountingStage,
  canValidate,
  canApprove,
  stagePending,
}: Props) {
  const { state, actions, modals } = useAccountingActions({
    review,
    accountingStage,
    canValidate,
    canApprove,
    stagePending,
  })

  const { pushToast } = useWorkspace()
  const release = useReleaseDeal(dealId)
  const open = review?.approved_at == null
  // Only people who work Accounting may see the client's other deals.
  const unpaid = useUnpaidDeals(dealId, canValidate && open && !stagePending)

  function act(kind: AccountingActionKind) {
    if (kind !== "release") return modals.open(kind)
    release.mutate(undefined, {
      onSuccess: () => pushToast({ tone: "ok", title: "Hold released" }),
      onError: (error) =>
        pushToast({
          tone: "danger",
          title: `Hold not released. ${error.message}`,
        }),
    })
  }

  // One primary button: Release while on hold, then Approve once it is
  // available, otherwise Validate.
  const canApproveNow = actions.some(
    (action) => action.kind === "approve" && action.show && action.enabled
  )
  const primaryKind: AccountingActionKind = review?.held_at
    ? "release"
    : canApproveNow
      ? "approve"
      : "validate"
  // Hide the row once Accounting has nothing left to act on.
  const showActions = actions.some(
    (action) => action.show && (action.enabled || stagePending)
  )

  return (
    <Panel>
      <PanelHeader
        title="Accounting review"
        subtitle={state.subtitle}
        actions={<StatusChip dot tone={state.tone} label={state.label} />}
      />

      {showActions ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          {actions.map((action) =>
            action.show ? (
              <PillButton
                key={action.kind}
                variant={action.kind === primaryKind ? "primary" : "secondary"}
                size="sm"
                disabled={
                  !action.enabled ||
                  (action.kind === "release" && release.isPending)
                }
                title={action.title}
                onClick={() => act(action.kind)}
              >
                {ACTION_LABEL[action.kind]}
              </PillButton>
            ) : null
          )}
        </div>
      ) : null}

      {canValidate && open ? <UnpaidDeals query={unpaid} /> : null}

      {review?.validated_at || review?.approved_at || review?.remarks ? (
        <div className="space-y-4 px-6 py-5">
          {review.remarks ? (
            <div>
              <h3 className="text-xs font-medium text-muted-foreground">
                Remarks
              </h3>
              <p className="mt-1 text-sm leading-relaxed break-words whitespace-pre-wrap text-foreground">
                {review.remarks}
              </p>
            </div>
          ) : null}
          {review.validated_at || review.approved_at ? (
            <div className="space-y-1 text-[11px] text-muted-foreground">
              {review.validated_at ? (
                <p>
                  Validated by user {review.validated_by ?? "—"} ·{" "}
                  {dateTime(review.validated_at)}
                </p>
              ) : null}
              {review.approved_at ? (
                <p>
                  Approved by user {review.approved_by ?? "—"} ·{" "}
                  {dateTime(review.approved_at)}
                  {review.service_only ? ", services only" : ""}
                </p>
              ) : null}
            </div>
          ) : null}
        </div>
      ) : (
        <EmptyState
          compact
          icon={<Receipt className="size-5" />}
          title="Not validated yet"
          description="Check the client's unpaid deals, then validate the deal."
        />
      )}

      <ValidateModal
        open={modals.validateOpen}
        onClose={() => modals.close("validate")}
        dealId={dealId}
        remarks={review?.remarks ?? null}
        unpaidCount={unpaid.data?.length ?? 0}
      />
      <ApproveModal
        open={modals.approveOpen}
        onClose={() => modals.close("approve")}
        dealId={dealId}
      />
      <HoldModal
        open={modals.holdOpen}
        onClose={() => modals.close("hold")}
        dealId={dealId}
      />
      <ReturnModal
        open={modals.returnOpen}
        onClose={() => modals.close("return")}
        dealId={dealId}
      />
    </Panel>
  )
}
