"use client"

import * as React from "react"
import { X, AlertTriangle, CheckCircle2, Info, AlertCircle } from "lucide-react"
import { useFocusTrap } from "@/hooks/use-focus-trap"
import { cn } from "@/lib/utils"

export type Tone = "neutral" | "ok" | "warn" | "danger" | "signal"

const TONE_STYLES: Record<Tone, string> = {
  neutral: "bg-secondary text-foreground-2 border-border-soft",
  ok: "bg-success-soft text-success-text border-success/30",
  warn: "bg-warn-soft text-warn-text border-warn/30",
  danger: "bg-danger-soft text-danger-text border-danger/30",
  signal: "bg-signal-soft text-signal border-signal/35",
}

const DOT_STYLES: Record<Tone, string> = {
  neutral: "bg-muted-foreground",
  ok: "bg-success",
  warn: "bg-warn",
  danger: "bg-danger",
  signal: "bg-signal",
}

export function StatusChip({
  label,
  tone = "neutral",
  dot = false,
  mono = false,
  title,
  className,
}: {
  label: React.ReactNode
  tone?: Tone
  dot?: boolean
  mono?: boolean
  title?: string
  className?: string
}) {
  return (
    <span
      title={title}
      className={cn(
        "inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] leading-none font-medium whitespace-nowrap",
        TONE_STYLES[tone],
        mono && "font-mono",
        className
      )}
    >
      {dot && (
        <span
          aria-hidden="true"
          className={cn("size-1.5 shrink-0 rounded-full", DOT_STYLES[tone])}
        />
      )}
      {label}
    </span>
  )
}

export function Badge({
  children,
  variant = "neutral",
  className,
}: {
  children: React.ReactNode
  variant?: "native" | "external" | "ok" | "warn" | "danger" | "neutral"
  className?: string
}) {
  const styles: Record<string, string> = {
    native: "bg-signal-soft text-signal border-signal/30",
    external: "bg-secondary text-foreground-2 border-border-soft",
    ok: "bg-success-soft text-success-text border-success/30",
    warn: "bg-warn-soft text-warn-text border-warn/30",
    danger: "bg-danger-soft text-danger-text border-danger/30",
    neutral: "bg-secondary text-muted-foreground border-border-soft",
  }

  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-medium whitespace-nowrap",
        styles[variant],
        className
      )}
    >
      {children}
    </span>
  )
}

export function MetricCard({
  label,
  value,
  unit,
  note,
  accent = false,
  icon,
  tone = "neutral",
}: {
  label: string
  value: string | number
  unit?: string
  note: string
  accent?: boolean
  icon?: React.ReactNode
  tone?: "neutral" | "ok" | "warn" | "danger" | "signal"
}) {
  const iconTone: Record<string, string> = {
    neutral: "bg-muted text-muted-foreground",
    ok: "bg-success-soft text-success-text",
    warn: "bg-warn-soft text-warn-text",
    danger: "bg-danger-soft text-danger-text",
    signal: "bg-signal-soft text-signal",
  }

  return (
    <article className="flex min-w-0 flex-col justify-between gap-3 rounded-2xl border border-border/60 bg-card p-5 shadow-soft transition-shadow duration-200 hover:shadow-float sm:p-6 dark:border-border">
      <div className="flex items-center justify-between gap-2">
        <p className="text-xs font-medium text-muted-foreground">{label}</p>
        {icon ? (
          <span
            className={cn(
              "grid size-8 shrink-0 place-items-center rounded-full [&_svg]:size-4",
              iconTone[accent ? "signal" : tone]
            )}
          >
            {icon}
          </span>
        ) : null}
      </div>
      <p
        className={cn(
          "font-sans text-2xl leading-none font-semibold tracking-tight tabular-nums sm:text-3xl",
          accent ? "text-signal" : "text-foreground"
        )}
      >
        {value}
        {unit ? (
          <span className="ml-1.5 text-sm font-medium text-muted-foreground">
            {unit}
          </span>
        ) : null}
      </p>
      <p className="text-xs leading-relaxed text-muted-foreground">{note}</p>
    </article>
  )
}

export function Panel({
  children,
  className,
  danger = false,
}: {
  children: React.ReactNode
  className?: string
  danger?: boolean
}) {
  return (
    <section
      className={cn(
        "min-w-0 overflow-hidden rounded-2xl border bg-card shadow-soft",
        danger ? "border-danger/40" : "border-border/60 dark:border-border",
        className
      )}
    >
      {children}
    </section>
  )
}

export function PanelHeader({
  title,
  subtitle,
  actions,
}: {
  title: string
  subtitle?: string
  actions?: React.ReactNode
}) {
  return (
    <div className="flex flex-col gap-3 border-b border-border-soft px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 space-y-0.5">
        <h2 className="text-[15px] leading-snug font-semibold tracking-tight text-foreground">
          {title}
        </h2>
        {subtitle ? (
          <p className="text-xs leading-relaxed text-muted-foreground">
            {subtitle}
          </p>
        ) : null}
      </div>
      {actions ? (
        <div className="flex shrink-0 flex-wrap items-center gap-2">
          {actions}
        </div>
      ) : null}
    </div>
  )
}

export function EmptyState({
  icon,
  title,
  description,
  action,
  compact = false,
}: {
  icon: React.ReactNode
  title: string
  description: string
  action?: React.ReactNode
  compact?: boolean
}) {
  return (
    <div
      role="status"
      className={cn(
        "flex flex-col items-center justify-center text-center",
        compact ? "px-4 py-8" : "px-6 py-12"
      )}
    >
      <div className="mb-3 flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground">
        {icon}
      </div>
      <h3 className="text-sm font-semibold text-foreground">{title}</h3>
      <p className="mt-1 max-w-md text-xs leading-relaxed text-muted-foreground">
        {description}
      </p>
      {action ? <div className="mt-4">{action}</div> : null}
    </div>
  )
}

export function Banner({
  tone = "info",
  title,
  description,
  action,
}: {
  tone?: "info" | "warn" | "danger" | "ok"
  title: string
  description: string
  action?: React.ReactNode
}) {
  const styles = {
    info: "border-border-soft border-l-signal bg-signal-soft/70 text-foreground",
    warn: "border-warn/30 border-l-warn bg-warn-soft/80 text-foreground",
    danger:
      "border-danger/30 border-l-danger bg-danger-soft/80 text-foreground",
    ok: "border-success/30 border-l-success bg-success-soft/80 text-foreground",
  }

  const icons = {
    info: <Info className="mt-0.5 size-4 shrink-0 text-signal" />,
    warn: <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warn-text" />,
    danger: <AlertCircle className="mt-0.5 size-4 shrink-0 text-danger-text" />,
    ok: <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success-text" />,
  }

  return (
    <div
      className={cn(
        "flex flex-col gap-3 rounded-2xl border border-l-[3px] px-5 py-4 sm:flex-row sm:items-center sm:justify-between",
        styles[tone]
      )}
    >
      <div className="flex min-w-0 flex-1 items-start gap-3">
        {icons[tone]}
        <div className="min-w-0 space-y-0.5">
          <p className="text-sm font-semibold text-foreground">{title}</p>
          <p className="text-xs leading-relaxed text-foreground-2/85">
            {description}
          </p>
        </div>
      </div>
      {action ? <div className="shrink-0">{action}</div> : null}
    </div>
  )
}

export function PillButton({
  children,
  variant = "primary",
  size = "md",
  className,
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: "primary" | "outline" | "secondary" | "ghost" | "danger"
  size?: "sm" | "md"
}) {
  const variants = {
    primary:
      "bg-primary text-primary-foreground shadow-soft hover:bg-primary/90 hover:shadow-float border-transparent",
    outline:
      "bg-card text-foreground border-border shadow-soft hover:bg-muted border",
    secondary:
      "bg-muted text-foreground border-transparent hover:bg-accent border",
    ghost:
      "bg-transparent text-foreground-2 hover:bg-muted hover:text-foreground border-transparent border",
    danger:
      "bg-destructive text-destructive-foreground shadow-soft hover:bg-destructive/90 border-transparent",
  }
  const sizes = {
    sm: "h-9 px-3.5 text-xs",
    md: "h-10 px-4 text-sm",
  }

  return (
    <button
      className={cn(
        "inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 rounded-full font-medium whitespace-nowrap transition-[background-color,border-color,color,box-shadow,transform] duration-200 ease-fluid active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-45 motion-reduce:active:scale-100",
        variants[variant],
        sizes[size],
        className
      )}
      {...props}
    >
      {children}
    </button>
  )
}

export function Modal({
  open,
  onClose,
  title,
  subtitle,
  children,
  footer,
  maxWidth = "max-w-xl",
}: {
  open: boolean
  onClose: () => void
  title: string
  subtitle?: string
  children: React.ReactNode
  footer?: React.ReactNode
  maxWidth?: string
}) {
  const panelRef = useFocusTrap<HTMLDivElement>(open, onClose)

  if (!open) return null

  return (
    <div
      className="fixed inset-0 z-50 flex animate-in items-center justify-center bg-black/40 p-4 backdrop-blur-[2px] duration-300 fade-in-0 print:items-start print:bg-transparent print:p-0 print:backdrop-blur-none"
      role="dialog"
      aria-modal="true"
      aria-labelledby="modal-title"
      onClick={(e) => {
        if (e.target === e.currentTarget) onClose()
      }}
    >
      <div
        ref={panelRef}
        tabIndex={-1}
        data-print-panel
        className={cn(
          "flex max-h-[calc(100dvh-2rem)] w-full animate-in flex-col overflow-hidden rounded-3xl border border-border bg-card shadow-float duration-300 ease-fluid fade-in-0 outline-none zoom-in-95 slide-in-from-bottom-2 motion-reduce:animate-none print:max-h-none print:max-w-none print:overflow-visible print:rounded-none print:border-0 print:shadow-none",
          maxWidth
        )}
      >
        <div className="flex items-start justify-between gap-4 border-b border-border-soft px-6 py-4">
          <div>
            <h2
              id="modal-title"
              className="text-lg leading-tight font-semibold tracking-tight text-foreground"
            >
              {title}
            </h2>
            {subtitle ? (
              <p className="mt-0.5 text-xs text-muted-foreground">{subtitle}</p>
            ) : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close dialog"
            className="-mt-1 -mr-1 grid size-10 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground transition-colors hover:bg-accent hover:text-foreground print:hidden"
          >
            <X className="size-4" />
          </button>
        </div>
        <div className="overflow-y-auto px-6 py-5 print:overflow-visible">
          {children}
        </div>
        {footer ? (
          <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border-soft px-6 py-4 print:hidden">
            {footer}
          </div>
        ) : null}
      </div>
    </div>
  )
}
