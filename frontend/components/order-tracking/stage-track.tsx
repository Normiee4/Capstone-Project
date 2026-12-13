"use client"

import type * as React from "react"
import { Check, Minus, RotateCcw } from "lucide-react"
import { cn } from "@/lib/utils"
import {
  Panel,
  PanelHeader,
  StatusChip,
  type Tone,
} from "@/components/ui/workspace-ui"
import {
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
  activeStageKey,
} from "@/lib/order-tracking/stages"
import { dateShort } from "@/lib/workspace/format"
import type { StageDetail, StageStatus } from "@/lib/order-tracking/types"

const CIRCLE_TONES: Record<Tone, string> = {
  ok: "bg-success-soft text-success-text",
  signal: "bg-signal-soft text-signal",
  warn: "bg-warn-soft text-warn-text",
  neutral: "bg-muted text-muted-foreground",
  danger: "bg-danger-soft text-danger-text",
}

const STATUS_ICON: Partial<Record<StageStatus, React.ReactNode>> = {
  done: <Check className="size-3.5" />,
  returned: <RotateCcw className="size-3.5" />,
  not_required: <Minus className="size-3.5" />,
}

export function StageTrack({ stages }: { stages: StageDetail[] }) {
  const activeKey = activeStageKey(stages)
  const first = STAGE_LABELS[STAGE_ORDER[0]]
  const last = STAGE_LABELS[STAGE_ORDER[STAGE_ORDER.length - 1]]

  return (
    <Panel>
      <PanelHeader title="Progress" subtitle={`${first} → ${last}`} />
      <ol
        aria-label="Stage progress"
        className="flex gap-2 overflow-x-auto px-6 py-5"
      >
        {STAGE_ORDER.map((key, index) => {
          const detail = stages.find((stage) => stage.stage === key)
          const status: StageStatus = detail?.status ?? "not_started"
          const meta = STAGE_STATUS_META[status]
          const icon = STATUS_ICON[status]
          const stamp = detail?.completed_at ?? detail?.started_at ?? null

          return (
            <li
              key={key}
              aria-current={activeKey === key ? "step" : undefined}
              className="relative flex min-w-32 flex-1 flex-col gap-2"
            >
              <div className="flex items-center gap-2">
                <span
                  aria-hidden="true"
                  className={cn(
                    "grid size-7 shrink-0 place-items-center rounded-full text-[11px] font-bold",
                    CIRCLE_TONES[meta.tone]
                  )}
                >
                  {icon ?? index + 1}
                </span>
                {index < STAGE_ORDER.length - 1 ? (
                  <span
                    aria-hidden="true"
                    className="h-px flex-1 bg-border"
                  />
                ) : null}
              </div>

              <p className="text-xs font-medium text-foreground">
                {STAGE_LABELS[key]}
              </p>
              <StatusChip label={meta.label} tone={meta.tone} />

              {stamp ? (
                <time
                  dateTime={stamp}
                  className="font-mono text-[11px] text-muted-foreground"
                >
                  {dateShort(stamp)}
                </time>
              ) : (
                <span aria-hidden="true" className="h-4" />
              )}
            </li>
          )
        })}
      </ol>
    </Panel>
  )
}
