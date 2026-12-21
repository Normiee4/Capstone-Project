"use client"

import * as React from "react"
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from "lucide-react"
import { cn } from "@/lib/utils"
import type { ToastMessage } from "@/lib/workspace/types"

type ToastTone = ToastMessage["tone"]

// How long each tone stays. An error stays until it is dismissed: a failed
// save that closes on a timer can be gone before anyone reads it.
const DURATION_MS: Record<ToastTone, number | null> = {
  ok: 5000,
  info: 5000,
  warn: 9000,
  danger: null,
}

const TONE: Record<
  ToastTone,
  { icon: typeof Info; label: string; accent: string; iconColor: string }
> = {
  danger: {
    icon: AlertCircle,
    label: "Error",
    accent: "border-l-danger",
    iconColor: "text-danger-text",
  },
  warn: {
    icon: AlertTriangle,
    label: "Warning",
    accent: "border-l-warn",
    iconColor: "text-warn-text",
  },
  ok: {
    icon: CheckCircle2,
    label: "Done",
    accent: "border-l-success",
    iconColor: "text-success-text",
  },
  info: {
    icon: Info,
    label: "Notice",
    accent: "border-l-signal",
    iconColor: "text-signal",
  },
}

/**
 * Errors are announced at once (role="alert"); everything else waits for the
 * screen reader to finish (role="status"). Both regions stay mounted so the
 * first message is announced too. Errors sit above the rest.
 */
export function ToastStack({
  toasts,
  onDismiss,
}: {
  toasts: ToastMessage[]
  onDismiss: (id: string) => void
}) {
  const errors = toasts.filter((t) => t.tone === "danger")
  const others = toasts.filter((t) => t.tone !== "danger")

  return (
    <div className="pointer-events-none fixed right-4 bottom-4 left-4 z-50 flex flex-col items-end gap-2 sm:left-auto sm:w-96">
      <div
        role="alert"
        aria-atomic="false"
        className="flex w-full flex-col gap-2"
      >
        {errors.map((t) => (
          <Toast key={t.id} toast={t} onDismiss={onDismiss} />
        ))}
      </div>
      <div
        role="status"
        aria-atomic="false"
        className="flex w-full flex-col gap-2"
      >
        {others.map((t) => (
          <Toast key={t.id} toast={t} onDismiss={onDismiss} />
        ))}
      </div>
    </div>
  )
}

function Toast({
  toast,
  onDismiss,
}: {
  toast: ToastMessage
  onDismiss: (id: string) => void
}) {
  const tone = TONE[toast.tone]
  const Icon = tone.icon
  const duration = DURATION_MS[toast.tone]
  const [paused, setPaused] = React.useState(false)
  const hovered = React.useRef(false)
  const focused = React.useRef(false)
  // Time left survives pauses, so hovering does not restart the countdown.
  const remaining = React.useRef(duration)

  React.useEffect(() => {
    if (remaining.current === null || paused) return
    const started = Date.now()
    const timer = window.setTimeout(
      () => onDismiss(toast.id),
      remaining.current
    )
    return () => {
      window.clearTimeout(timer)
      if (remaining.current !== null) {
        remaining.current = Math.max(
          0,
          remaining.current - (Date.now() - started)
        )
      }
    }
  }, [paused, onDismiss, toast.id])

  const syncPause = () => setPaused(hovered.current || focused.current)

  return (
    <div
      onMouseEnter={() => {
        hovered.current = true
        syncPause()
      }}
      onMouseLeave={() => {
        hovered.current = false
        syncPause()
      }}
      onFocus={() => {
        focused.current = true
        syncPause()
      }}
      onBlur={(event) => {
        if (event.currentTarget.contains(event.relatedTarget)) return
        focused.current = false
        syncPause()
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape") onDismiss(toast.id)
      }}
      className={cn(
        "pointer-events-auto flex w-full items-start gap-3 rounded-xl border border-l-4 border-border bg-card py-3 pr-2 pl-3.5 shadow-xl",
        "animate-in duration-200 fade-in slide-in-from-bottom-2 motion-reduce:animate-none",
        tone.accent
      )}
    >
      <Icon
        aria-hidden="true"
        className={cn("mt-0.5 size-4 shrink-0", tone.iconColor)}
      />
      <div className="min-w-0 flex-1">
        <p className="text-sm leading-snug font-semibold text-foreground">
          {/* The tone is said, not only shown by colour. */}
          <span className="sr-only">{tone.label}: </span>
          {toast.title}
          {toast.count && toast.count > 1 ? (
            <span className="ml-1.5 font-normal text-muted-foreground">
              ({toast.count} times)
            </span>
          ) : null}
        </p>
        {toast.detail ? (
          <p className="mt-0.5 text-xs leading-relaxed break-words text-foreground-2">
            {toast.detail}
          </p>
        ) : null}
        {toast.action ? (
          <button
            type="button"
            onClick={() => {
              toast.action?.onClick()
              onDismiss(toast.id)
            }}
            className="mt-2 inline-flex min-h-8 items-center rounded-lg border border-border px-3 text-xs font-medium text-foreground hover:bg-background focus-visible:ring-2 focus-visible:ring-signal focus-visible:outline-none"
          >
            {toast.action.label}
          </button>
        ) : null}
      </div>
      <button
        type="button"
        onClick={() => onDismiss(toast.id)}
        aria-label={`Dismiss: ${toast.title}`}
        className="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-signal focus-visible:outline-none"
      >
        <X aria-hidden="true" className="size-4" />
      </button>
    </div>
  )
}
