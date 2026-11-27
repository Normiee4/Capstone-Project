"use client"

import * as React from "react"
import { BarChart3 } from "lucide-react"
import { fmtInt } from "@/lib/workspace/format"

export interface ChartDatum {
  label: string
  value: number
}

export function BarChart({
  data,
  height = 200,
  emptyText = "No records yet to chart.",
}: {
  data: ChartDatum[]
  height?: number
  emptyText?: string
}) {
  const hasValues = data.some((d) => d.value > 0)
  if (!data.length || !hasValues) {
    return (
      <div
        className="flex flex-col items-center justify-center rounded-xl border border-dashed border-border-soft bg-background/50 px-4 py-10 text-center"
        style={{ minHeight: height }}
      >
        <BarChart3 className="mb-2 size-6 text-muted-foreground" />
        <p className="text-xs font-medium text-muted-foreground">{emptyText}</p>
      </div>
    )
  }

  const max = Math.max(...data.map((d) => d.value), 1)
  const w = 540
  const h = height
  const padTop = 18
  const padBottom = 30
  const padLeft = 48
  const padRight = 16
  const innerW = w - padLeft - padRight
  const innerH = h - padTop - padBottom
  const barGap = Math.max(10, Math.min(24, innerW / (data.length * 3.5)))
  const barW = Math.max(14, (innerW - barGap * (data.length - 1)) / data.length)

  return (
    <svg
      viewBox={`0 0 ${w} ${h}`}
      className="h-auto w-full overflow-visible"
      role="img"
      aria-label="Bar chart"
    >
      {[0, 0.5, 1].map((t) => {
        const y = padTop + innerH * (1 - t)
        const val = Math.round(max * t)
        return (
          <g key={t}>
            <line
              x1={padLeft}
              y1={y}
              x2={w - padRight}
              y2={y}
              stroke="var(--chart-grid)"
              strokeWidth="1"
            />
            <text
              x={padLeft - 6}
              y={y + 3}
              textAnchor="end"
              className="fill-muted-foreground font-mono text-[10px]"
            >
              {fmtInt(val)}
            </text>
          </g>
        )
      })}
      {data.map((d, i) => {
        const bh = (d.value / max) * innerH
        const x = padLeft + i * (barW + barGap)
        const y = padTop + innerH - bh
        return (
          <g key={d.label + i}>
            <rect
              x={x}
              y={y}
              width={barW}
              height={Math.max(2, bh)}
              rx="4"
              fill="var(--signal)"
              className="transition-opacity hover:opacity-85"
            >
              <title>{`${d.label}: ${fmtInt(d.value)}`}</title>
            </rect>
            <text
              x={x + barW / 2}
              y={h - 8}
              textAnchor="middle"
              className="fill-muted-foreground font-mono text-[10px]"
            >
              {d.label.length > 10 ? d.label.slice(0, 9) + "…" : d.label}
            </text>
          </g>
        )
      })}
    </svg>
  )
}

export function LineChart({
  data,
  height = 200,
  emptyText = "No time-series records yet.",
}: {
  data: ChartDatum[]
  height?: number
  emptyText?: string
}) {
  const hasValues = data.some((d) => d.value > 0)
  if (!data.length || !hasValues) {
    return (
      <div
        className="flex flex-col items-center justify-center rounded-xl border border-dashed border-border-soft bg-background/50 px-4 py-10 text-center"
        style={{ minHeight: height }}
      >
        <BarChart3 className="mb-2 size-6 text-muted-foreground" />
        <p className="text-xs font-medium text-muted-foreground">{emptyText}</p>
      </div>
    )
  }

  const max = Math.max(...data.map((d) => d.value), 1)
  const w = 540
  const h = height
  const padTop = 18
  const padBottom = 28
  const padLeft = 48
  const padRight = 16
  const innerW = w - padLeft - padRight
  const innerH = h - padTop - padBottom

  const pts = data.map((d, i) => {
    const x =
      data.length === 1
        ? padLeft + innerW / 2
        : padLeft + (i / (data.length - 1)) * innerW
    const y = padTop + innerH - (d.value / max) * innerH
    return { x, y, ...d }
  })

  const path = pts.map((p, i) => `${i === 0 ? "M" : "L"}${p.x},${p.y}`).join(" ")
  const area = `${path} L${pts[pts.length - 1].x},${padTop + innerH} L${pts[0].x},${padTop + innerH} Z`

  return (
    <svg
      viewBox={`0 0 ${w} ${h}`}
      className="h-auto w-full overflow-visible"
      role="img"
      aria-label="Line chart"
    >
      {[0, 0.5, 1].map((t) => {
        const y = padTop + innerH * (1 - t)
        return (
          <g key={t}>
            <line
              x1={padLeft}
              y1={y}
              x2={w - padRight}
              y2={y}
              stroke="var(--chart-grid)"
              strokeWidth="1"
            />
            <text
              x={padLeft - 6}
              y={y + 3}
              textAnchor="end"
              className="fill-muted-foreground font-mono text-[10px]"
            >
              {fmtInt(Math.round(max * t))}
            </text>
          </g>
        )
      })}
      <path d={area} fill="var(--signal)" opacity="0.1" />
      <path d={path} fill="none" stroke="var(--signal)" strokeWidth="2.2" />
      {pts.map((p, idx) => (
        <g key={p.label + idx}>
          <circle
            cx={p.x}
            cy={p.y}
            r="3.5"
            fill="var(--background)"
            stroke="var(--signal)"
            strokeWidth="2"
          >
            <title>{`${p.label}: ${fmtInt(p.value)}`}</title>
          </circle>
          {(idx === 0 || idx === pts.length - 1 || idx % 3 === 0) && (
            <text
              x={p.x}
              y={h - 6}
              textAnchor="middle"
              className="fill-muted-foreground font-mono text-[10px]"
            >
              {p.label}
            </text>
          )}
        </g>
      ))}
    </svg>
  )
}

export function ShareRows({
  items,
  emptyText = "No records to group yet.",
}: {
  items: ChartDatum[]
  emptyText?: string
}) {
  if (!items.length) {
    return (
      <p className="py-6 text-center text-xs text-muted-foreground">
        {emptyText}
      </p>
    )
  }

  const total = items.reduce((acc, i) => acc + i.value, 0) || 1
  return (
    <div className="space-y-4">
      {items.map((item) => {
        const pct = Math.round((item.value / total) * 100)
        return (
          <div key={item.label} className="space-y-2">
            <div className="flex items-center justify-between gap-4 text-xs">
              <span className="truncate font-medium text-foreground-2">{item.label}</span>
              <span className="shrink-0 font-mono text-muted-foreground tabular-nums">
                {fmtInt(item.value)} ({pct}%)
              </span>
            </div>
            <div className="h-2 w-full overflow-hidden rounded-full bg-surface-warm">
              <div
                className="h-full rounded-full bg-signal transition-all"
                style={{ width: `${Math.max(2, pct)}%` }}
              />
            </div>
          </div>
        )
      })}
    </div>
  )
}
