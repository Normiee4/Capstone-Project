"use client"

import type { ReactNode } from "react"
import { Receipt, RotateCcw } from "lucide-react"
import { dateTime, fmtDec } from "@/lib/workspace/format"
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
import { ReturnModal } from "./return-modal"
import { ValidateModal } from "./validate-modal"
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

const ACTION_STYLE: Record<
  AccountingActionKind,
  { variant: "primary" | "outline" | "secondary"; label: ReactNode }
> = {
  validate: { variant: "primary", label: "Validate" },
  approve: { variant: "outline", label: "Approve" },
  return: {
    variant: "secondary",
    label: (
      <>
        <RotateCcw className="size-3.5" /> Return
      </>
    ),
  },
}

export function AccountingPanel({
  dealId,
  review,
  accountingStage,
  canValidate,
  canApprove,
  stagePending,
}: Props) {
  const { state, totals, actions, modals } = useAccountingActions({
    review,
    accountingStage,
    canValidate,
    canApprove,
    stagePending,
  })

  return (
    <Panel>
      <PanelHeader
        title="Accounting review"
        subtitle={state.subtitle}
        actions={<StatusChip dot tone={state.tone} label={state.label} />}
      />

      <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
        {actions.map((action) =>
          action.show ? (
            <PillButton
              key={action.kind}
              variant={ACTION_STYLE[action.kind].variant}
              size="sm"
              disabled={!action.enabled}
              title={action.title}
              onClick={() => modals.open(action.kind)}
            >
              {ACTION_STYLE[action.kind].label}
            </PillButton>
          ) : null
        )}
      </div>

      {review ? (
        <div className="space-y-4 px-6 py-5">
          <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {totals.map(([label, value]) => (
              <div
                key={label}
                className="rounded-lg border border-border-soft bg-background px-4 py-3"
              >
                <dt className="text-[11px] text-muted-foreground">{label}</dt>
                <dd className="mt-1 font-mono text-sm font-semibold text-foreground tabular-nums">
                  ₱{fmtDec(value, 2)}
                </dd>
              </div>
            ))}
          </dl>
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
          description="Validate the deal to record payment terms and tax treatment."
        />
      )}

      <ValidateModal
        open={modals.validateOpen}
        onClose={() => modals.close("validate")}
        dealId={dealId}
        initial={review}
      />
      <ApproveModal
        open={modals.approveOpen}
        onClose={() => modals.close("approve")}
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
