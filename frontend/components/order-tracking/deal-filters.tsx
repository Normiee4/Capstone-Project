"use client"

import { Search } from "lucide-react"
import type { DealStatus } from "@/lib/order-tracking/types"

const STATUS_OPTIONS: { value: DealStatus | "all"; label: string }[] = [
  { value: "all", label: "All deals" },
  { value: "active", label: "Active" },
  { value: "completed", label: "Completed" },
  { value: "cancelled", label: "Cancelled" },
]

export function DealFilters({
  status,
  search,
  onStatus,
  onSearch,
}: {
  status: DealStatus | "all"
  search: string
  onStatus: (value: DealStatus | "all") => void
  onSearch: (value: string) => void
}) {
  return (
    <div className="flex flex-col gap-3 border-b border-border-soft px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div className="relative w-full sm:max-w-sm">
        <Search
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <input
          type="search"
          aria-label="Search deal number"
          placeholder="Search deal number or client"
          value={search}
          onChange={(event) => onSearch(event.target.value)}
          className="h-10 w-full rounded-lg border border-border bg-background pr-4 pl-9 text-sm text-foreground"
        />
      </div>

      <select
        aria-label="Show deals by status"
        value={status}
        onChange={(event) => onStatus(event.target.value as DealStatus | "all")}
        className="h-10 cursor-pointer rounded-full border border-transparent bg-muted pr-3 pl-4 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15"
      >
        {STATUS_OPTIONS.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
    </div>
  )
}
