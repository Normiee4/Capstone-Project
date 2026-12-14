"use client"

import * as React from "react"
import { Search } from "lucide-react"
import { cn } from "@/lib/utils"
import { STAGE_LABELS, STAGE_ORDER } from "@/lib/order-tracking/stages"
import type { DealStatus, StageKey } from "@/lib/order-tracking/types"

const STATUS_FILTERS: { value: DealStatus | "all"; label: string }[] = [
  { value: "all", label: "All statuses" },
  { value: "active", label: "Active" },
  { value: "completed", label: "Completed" },
  { value: "cancelled", label: "Cancelled" },
]

const PILL_CLASS =
  "inline-flex h-9 items-center gap-2 rounded-lg border px-3.5 text-xs font-medium transition-colors"
const PILL_SELECTED = "border-signal bg-signal-soft text-signal"
const PILL_IDLE =
  "border-border-soft bg-background text-foreground-2 hover:border-border"

function Pill({
  label,
  selected,
  onClick,
}: {
  label: string
  selected: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      onClick={onClick}
      className={cn(PILL_CLASS, selected ? PILL_SELECTED : PILL_IDLE)}
    >
      {label}
    </button>
  )
}

export function DealFilters({
  stage,
  status,
  search,
  onStage,
  onStatus,
  onSearch,
}: {
  stage: StageKey | "all"
  status: DealStatus | "all"
  search: string
  onStage: (value: StageKey | "all") => void
  onStatus: (value: DealStatus | "all") => void
  onSearch: (value: string) => void
}) {
  return (
    <div className="flex flex-col gap-3 border-b border-border-soft px-6 py-4">
      <div className="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
        <div
          role="group"
          aria-label="Filter by stage"
          className="flex flex-wrap gap-2"
        >
          <Pill
            label="All stages"
            selected={stage === "all"}
            onClick={() => onStage("all")}
          />
          {STAGE_ORDER.map((key) => (
            <Pill
              key={key}
              label={STAGE_LABELS[key]}
              selected={stage === key}
              onClick={() => onStage(key)}
            />
          ))}
        </div>

        <div
          role="group"
          aria-label="Filter by status"
          className="flex flex-wrap gap-2"
        >
          {STATUS_FILTERS.map((option) => (
            <Pill
              key={option.value}
              label={option.label}
              selected={status === option.value}
              onClick={() => onStatus(option.value)}
            />
          ))}
        </div>
      </div>

      <div className="relative max-w-sm">
        <Search
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <input
          type="search"
          aria-label="Search deal number"
          placeholder="Search deal number..."
          value={search}
          onChange={(event) => onSearch(event.target.value)}
          className="h-9 w-full rounded-lg border border-border bg-background pr-4 pl-9 text-xs text-foreground"
        />
      </div>
    </div>
  )
}
