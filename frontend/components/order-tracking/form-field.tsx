import * as React from "react"
import { toIsoDate } from "@/lib/order-tracking/download"
import { cn } from "@/lib/utils"

// The input look the Order Tracking modals share (see invoice-fields.tsx).
export const INPUT_CLASS =
  "w-full rounded-full border border-transparent bg-muted px-4 py-2 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15 disabled:cursor-not-allowed disabled:opacity-60 [&:is(textarea)]:rounded-2xl"

// Today as Y-m-d in the user's time zone, for date inputs.
export function todayIso(): string {
  return toIsoDate(new Date())
}

export function Field({
  label,
  hint,
  invalid = false,
  children,
}: {
  label: string
  hint?: string
  invalid?: boolean
  children: React.ReactNode
}) {
  return (
    <label className="block space-y-1.5">
      <span className="text-xs font-medium text-foreground-2">{label}</span>
      {children}
      {hint ? (
        <span
          className={cn(
            "block text-[11px]",
            invalid ? "text-danger" : "text-muted-foreground"
          )}
        >
          {hint}
        </span>
      ) : null}
    </label>
  )
}
