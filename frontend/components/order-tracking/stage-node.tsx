import { Check, Minus, RotateCcw } from "lucide-react"
import { cn } from "@/lib/utils"
import { STAGE_ORDER, isFinished, stageOf } from "@/lib/order-tracking/stages"
import type {
  StageKey,
  StageStatus,
  StageSummary,
} from "@/lib/order-tracking/types"

const NODE_STYLES: Record<StageStatus, string> = {
  done: "border-success bg-success-soft text-success-text",
  in_progress: "border-signal bg-primary text-primary-foreground",
  partial: "border-signal bg-primary text-primary-foreground",
  ready: "border-success bg-primary text-primary-foreground",
  returned: "border-warn bg-warn-soft text-warn-text",
  not_required: "border-border bg-muted text-muted-foreground",
  not_started: "border-border bg-card text-muted-foreground",
}

// A numbered timeline marker plus the connector halves on either side of it.
// Equal-width siblings join up into one continuous line.
export function StageNode({
  stages,
  stageKey,
  size = "md",
  edgeClassName,
}: {
  stages: StageSummary[]
  stageKey: StageKey
  size?: "sm" | "md"
  // Extra classes per connector half, for layouts that wrap into rows.
  edgeClassName?: { before?: string; after?: string }
}) {
  const index = STAGE_ORDER.indexOf(stageKey)
  const status = stageOf(stages, stageKey)?.status ?? "not_started"
  const previousDone =
    index > 0 && isFinished(stageOf(stages, STAGE_ORDER[index - 1])?.status)
  const icon = size === "sm" ? "size-3" : "size-4"

  return (
    <span aria-hidden="true" className="flex w-full items-center">
      <span
        className={cn(
          "h-0.5 flex-1",
          index === 0
            ? "bg-transparent"
            : previousDone
              ? "bg-success"
              : "bg-border",
          edgeClassName?.before
        )}
      />
      <span
        className={cn(
          "grid shrink-0 place-items-center rounded-full border-2 font-semibold tabular-nums",
          size === "sm" ? "size-6 text-[11px]" : "size-9 text-sm",
          NODE_STYLES[status]
        )}
      >
        {status === "done" ? (
          <Check className={icon} />
        ) : status === "returned" ? (
          <RotateCcw className={icon} />
        ) : status === "not_required" ? (
          <Minus className={icon} />
        ) : (
          index + 1
        )}
      </span>
      <span
        className={cn(
          "h-0.5 flex-1",
          index === STAGE_ORDER.length - 1
            ? "bg-transparent"
            : isFinished(status)
              ? "bg-success"
              : "bg-border",
          edgeClassName?.after
        )}
      />
    </span>
  )
}
