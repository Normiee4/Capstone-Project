import * as React from "react"
import { toIsoDate } from "@/lib/order-tracking/download"
import { cn } from "@/lib/utils"

// The input look the Order Tracking modals share (see invoice-fields.tsx).
export const INPUT_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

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
