"use client"

import * as React from "react"
import { ArrowRight } from "lucide-react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useMoveStage } from "@/lib/order-tracking/queries"
import { MOVE_NEEDS, STAGE_LABELS } from "@/lib/order-tracking/stages"
import type {
  MovableStage,
  MoveStagePayload,
  StageKey,
  StageStatus,
} from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"

// Statuses where the stage is still being worked on or waits for the move.
const OPEN_STATUSES: StageStatus[] = [
  "in_progress",
  "partial",
  "returned",
  "ready",
]

export function MoveStageBar({
  dealId,
  stage,
  status,
  canMove,
  stagePending,
  onMoved,
}: {
  dealId: string
  stage: MovableStage
  status: StageStatus
  canMove: boolean
  stagePending: boolean
  onMoved: (next: StageKey) => void
}) {
  const { pushToast } = useWorkspace()
  const move = useMoveStage(dealId, stage)
  const [askTechnical, setAskTechnical] = React.useState(false)

  if (!OPEN_STATUSES.includes(status)) return null

  const ready = status === "ready"
  // Moving Collection closes the deal; there is no next stage.
  const closes = stage === "collection"
  const failure = move.error
    ? move.error.status === 409
      ? {
          title: "This deal changed",
          description:
            "Someone else moved or closed it. The page now shows its latest status.",
        }
      : checkFailure(move.error)
    : null

  function submit(payload: MoveStagePayload) {
    move.mutate(payload, {
      onSuccess: (result) => {
        setAskTechnical(false)
        if (result.next_stage === null) {
          pushToast({ tone: "ok", title: "Deal closed" })
          return
        }
        pushToast({
          tone: "ok",
          title: `Deal moved to ${STAGE_LABELS[result.next_stage]}`,
        })
        onMoved(result.next_stage)
      },
      onError: () => setAskTechnical(false),
    })
  }

  const disabledReason = stagePending
    ? `Checking what you can do on ${STAGE_LABELS[stage]}…`
    : !canMove
      ? `Only the ${STAGE_LABELS[stage]} head can ${closes ? "close" : "move"} this deal.`
      : !ready
        ? MOVE_NEEDS[stage]
        : undefined

  return (
    <div className="space-y-3">
      {failure ? <Banner tone="danger" {...failure} /> : null}
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/60 bg-card px-5 py-3.5 shadow-soft dark:border-border">
        <p className="min-w-0 text-sm text-foreground-2">
          {ready ? (
            <>
              <span className="font-semibold text-foreground">
                {STAGE_LABELS[stage]} is finished.
              </span>{" "}
              {/* Say why the button is off; a tooltip on a disabled button is not read. */}
              {!stagePending && !canMove
                ? `Waiting for the ${STAGE_LABELS[stage]} head to ${closes ? "close the deal" : "move the deal on"}.`
                : closes
                  ? "Close the deal to complete it."
                  : "Move the deal to start the next step."}
            </>
          ) : (
            MOVE_NEEDS[stage]
          )}
        </p>
        {/* Only the stage head moves a deal; others get the message, not a dead button. */}
        {stagePending || canMove ? (
          <PillButton
            size="sm"
            disabled={disabledReason !== undefined || move.isPending}
            title={disabledReason}
            onClick={() => {
              move.reset()
              if (stage === "inventory") setAskTechnical(true)
              else submit({})
            }}
          >
            {closes
              ? move.isPending
                ? "Closing…"
                : "Close deal"
              : move.isPending
                ? "Moving…"
                : "Move to next stage"}
            {closes ? null : (
              <ArrowRight aria-hidden="true" className="size-3.5" />
            )}
          </PillButton>
        ) : null}
      </div>

      {askTechnical ? (
        <Modal
          open
          onClose={() => {
            if (!move.isPending) setAskTechnical(false)
          }}
          title="Does this deal need Technical?"
          subtitle="Technical assembles or sets up the items before Invoicing. Without it, the deal goes straight to Invoicing."
          footer={
            <>
              <PillButton
                type="button"
                variant="ghost"
                size="sm"
                disabled={move.isPending}
                onClick={() => setAskTechnical(false)}
              >
                Cancel
              </PillButton>
              <PillButton
                type="button"
                variant="secondary"
                size="sm"
                disabled={move.isPending}
                onClick={() => submit({ technical_required: false })}
              >
                No, go to Invoicing
              </PillButton>
              <PillButton
                type="button"
                size="sm"
                disabled={move.isPending}
                onClick={() => submit({ technical_required: true })}
              >
                Yes, send to Technical
              </PillButton>
            </>
          }
        >
          <p className="text-sm text-foreground-2">
            You cannot change this choice after the deal moves.
          </p>
        </Modal>
      ) : null}
    </div>
  )
}
