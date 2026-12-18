"use client"

import { cn } from "@/lib/utils"
import {
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
  stageOf,
} from "@/lib/order-tracking/stages"
import { dateShort } from "@/lib/workspace/format"
import type { StageDetail, StageKey } from "@/lib/order-tracking/types"
import { StageNode } from "./stage-node"

// Below xl the eight steps wrap into two rows of four, so the connector
// between steps 4 and 5 is hidden there.
const ROW_END = { after: "max-xl:bg-transparent" }
const ROW_START = { before: "max-xl:bg-transparent" }

export function StageTrack({
  stages,
  current,
  selected,
  onSelect,
}: {
  stages: StageDetail[]
  // The step the deal is on, or null once the deal is closed.
  current: StageKey | null
  selected: StageKey
  onSelect: (stage: StageKey) => void
}) {
  return (
    <ol
      aria-label="Order steps"
      className="grid grid-cols-4 gap-y-2 px-2 py-4 sm:px-4 xl:grid-cols-8"
    >
      {STAGE_ORDER.map((key, index) => {
        const detail = stageOf(stages, key)
        const status = detail?.status ?? "not_started"
        const isSelected = selected === key

        return (
          <li
            key={key}
            aria-current={current === key ? "step" : undefined}
            className="min-w-0"
          >
            <button
              type="button"
              aria-pressed={isSelected}
              onClick={() => onSelect(key)}
              className="group flex w-full cursor-pointer flex-col items-center gap-2 rounded-lg py-2 text-center"
            >
              <StageNode
                stages={stages}
                stageKey={key}
                edgeClassName={
                  index === 3 ? ROW_END : index === 4 ? ROW_START : undefined
                }
              />
              <span
                className={cn(
                  "rounded-md px-1.5 py-1 transition-colors sm:px-2.5",
                  isSelected ? "bg-signal-soft" : "group-hover:bg-surface-warm"
                )}
              >
                <span
                  className={cn(
                    "block text-xs font-semibold sm:text-[13px]",
                    status === "not_started" && !isSelected
                      ? "text-muted-foreground"
                      : "text-foreground"
                  )}
                >
                  {STAGE_LABELS[key]}
                </span>
                <span
                  className={cn(
                    "mt-0.5 block text-[11px]",
                    status === "returned"
                      ? "text-warn-text"
                      : isSelected
                        ? "text-foreground-2"
                        : "text-muted-foreground"
                  )}
                >
                  {STAGE_STATUS_META[status].label}
                  {detail?.completed_at ? (
                    <time
                      dateTime={detail.completed_at}
                      className="max-sm:block"
                    >
                      {" "}
                      {dateShort(detail.completed_at)}
                    </time>
                  ) : null}
                </span>
              </span>
            </button>
          </li>
        )
      })}
    </ol>
  )
}
