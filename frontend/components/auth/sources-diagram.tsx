"use client"

import * as React from "react"
import { ArrowRightLeft, Boxes, Building2 } from "lucide-react"
import { ZentraMark } from "@/components/shell/zentra-logo"
import { cn } from "@/lib/utils"

const GLOW = "#5ee7ff"
const CORE = "#e6fbff"

const SOURCES = [
  {
    label: "Bitrix24",
    sub: "Confirmed orders",
    icon: <ArrowRightLeft className="size-4" />,
  },
  {
    label: "Inventory files",
    sub: "CSV imports",
    icon: <Boxes className="size-4" />,
  },
  {
    label: "Transaction system",
    sub: "Planned",
    icon: <Building2 className="size-4" />,
  },
]

interface Geometry {
  w: number
  h: number
  paths: string[]
  cx: number
  cy: number
}

/**
 * Sources flowing into Zentra. Glowing beams run along all three lines;
 * hovering a source lights its line, clicking it sends a burst that ripples
 * the logo, and hovering the logo lights every line. Paths are measured from
 * the real card and logo positions.
 */
export function SourcesDiagram() {
  const wrap = React.useRef<HTMLDivElement>(null)
  const cards = React.useRef<(HTMLDivElement | null)[]>([])
  const logo = React.useRef<HTMLDivElement>(null)
  const filterId = `glow-${React.useId().replace(/:/g, "")}`
  const [geo, setGeo] = React.useState<Geometry | null>(null)
  const [hot, setHot] = React.useState<number[]>([])
  const [bursts, setBursts] = React.useState<
    { id: number; i: number; delay: number }[]
  >([])
  const [ripples, setRipples] = React.useState<number[]>([])
  const timers = React.useRef<number[]>([])
  const seq = React.useRef(0)

  React.useEffect(() => {
    const pending = timers.current
    return () => pending.forEach((t) => window.clearTimeout(t))
  }, [])

  React.useLayoutEffect(() => {
    const el = wrap.current
    if (!el) return
    const measure = () => {
      const target = logo.current
      if (!target) return
      const box = el.getBoundingClientRect()
      const l = target.getBoundingClientRect()
      const ex = l.left - box.left - 2
      const ey = l.top - box.top + l.height / 2
      const paths = cards.current.flatMap((c) => {
        if (!c) return []
        const r = c.getBoundingClientRect()
        const sx = r.right - box.left - 2
        const sy = r.top - box.top + r.height / 2
        const mx = (sx + ex) / 2
        return [`M ${sx} ${sy} C ${mx} ${sy}, ${mx} ${ey}, ${ex} ${ey}`]
      })
      setGeo({
        w: box.width,
        h: box.height,
        paths,
        cx: l.left - box.left + l.width / 2,
        cy: ey,
      })
    }
    measure()
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => ro.disconnect()
  }, [])

  const later = (fn: () => void, ms: number) => {
    timers.current.push(window.setTimeout(fn, ms))
  }

  const fire = (lines: number[]) => {
    seq.current += 1
    const now = seq.current * 100
    const added = lines.flatMap((i) =>
      [0, 1, 2, 3].map((k) => ({ id: now + i * 10 + k, i, delay: k * 90 }))
    )
    setBursts((b) => [...b, ...added])
    later(() => setRipples((r) => [...r, now]), 650)
    later(() => setBursts((b) => b.filter((x) => !added.includes(x))), 1100)
    later(() => setRipples((r) => r.filter((x) => x !== now)), 1500)
  }

  const isHot = (i: number) => hot.includes(i)
  const all = SOURCES.map((_, i) => i)

  const onKey = (e: React.KeyboardEvent, lines: number[]) => {
    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault()
      fire(lines)
    }
  }

  return (
    <div
      ref={wrap}
      className="relative mt-10 grid max-w-2xl grid-cols-[minmax(0,15rem)_minmax(5rem,1fr)_auto] items-center"
    >
      {geo && (
        <svg
          className="pointer-events-none absolute inset-0 overflow-visible"
          width={geo.w}
          height={geo.h}
          viewBox={`0 0 ${geo.w} ${geo.h}`}
          aria-hidden="true"
        >
          <defs>
            {/* User-space bounds, so the straight middle line (zero height)
                still gets its glow. */}
            <filter
              id={filterId}
              filterUnits="userSpaceOnUse"
              x={-20}
              y={-20}
              width={geo.w + 40}
              height={geo.h + 40}
            >
              <feGaussianBlur stdDeviation="2.6" result="blur" />
              <feMerge>
                <feMergeNode in="blur" />
                <feMergeNode in="SourceGraphic" />
              </feMerge>
            </filter>
          </defs>
          {geo.paths.map((d, i) => (
            <g key={i} filter={`url(#${filterId})`}>
              <path
                d={d}
                fill="none"
                stroke={GLOW}
                strokeWidth={isHot(i) ? 2.2 : 1.4}
                strokeOpacity={isHot(i) ? 0.9 : 0.35}
                style={{ transition: "stroke-opacity .3s, stroke-width .3s" }}
              />
              <path
                d={d}
                pathLength={100}
                fill="none"
                stroke={CORE}
                strokeWidth={3}
                strokeLinecap="round"
                strokeDasharray="26 100"
                className="motion-reduce:hidden"
                style={{
                  animation: `zentra-beam ${isHot(i) ? 0.8 : 2.2}s linear ${-(i * 0.73)}s infinite`,
                }}
              />
            </g>
          ))}
          <g filter={`url(#${filterId})`} className="motion-reduce:hidden">
            {[0, 1.1].map((delay) => (
              <circle
                key={delay}
                cx={geo.cx}
                cy={geo.cy}
                r={30}
                fill="none"
                stroke={GLOW}
                strokeWidth={1.5}
                style={{
                  transformBox: "fill-box",
                  transformOrigin: "center",
                  animation: `zentra-ripple 2.2s ease-out ${delay}s infinite`,
                }}
              />
            ))}
            {ripples.map((id) => (
              <circle
                key={id}
                cx={geo.cx}
                cy={geo.cy}
                r={30}
                fill="none"
                stroke={CORE}
                strokeWidth={3}
                style={{
                  transformBox: "fill-box",
                  transformOrigin: "center",
                  animation: "zentra-ripple .8s ease-out forwards",
                }}
              />
            ))}
          </g>
        </svg>
      )}
      {geo &&
        bursts.map((b) => (
          <span
            key={b.id}
            aria-hidden="true"
            className="pointer-events-none absolute top-0 left-0 size-2 rounded-full motion-reduce:hidden"
            style={{
              background: CORE,
              boxShadow: `0 0 10px 3px ${GLOW}`,
              offsetPath: `path("${geo.paths[b.i]}")`,
              animation: `zentra-burst .7s ease-in ${b.delay}ms both`,
            }}
          />
        ))}

      <div className="relative z-10 flex flex-col gap-3">
        {SOURCES.map((s, i) => (
          <div
            key={s.label}
            ref={(el) => {
              cards.current[i] = el
            }}
            role="button"
            tabIndex={0}
            aria-label={`Send a sample sync from ${s.label}`}
            onMouseEnter={() => setHot([i])}
            onMouseLeave={() => setHot([])}
            onFocus={() => setHot([i])}
            onBlur={() => setHot([])}
            onClick={() => fire([i])}
            onKeyDown={(e) => onKey(e, [i])}
            className={cn(
              "flex min-h-11 cursor-pointer items-center gap-3 rounded-2xl border px-4 py-3 backdrop-blur-sm transition-[background-color,border-color,box-shadow,transform] duration-300 ease-fluid select-none active:scale-[0.98]",
              isHot(i)
                ? "border-cyan-300/50 bg-white/[0.09] shadow-[0_0_24px_-4px_rgba(94,231,255,0.45)]"
                : "border-white/10 bg-white/[0.05]"
            )}
          >
            <span
              className={cn(
                "transition-colors duration-300",
                isHot(i) ? "text-cyan-200" : "text-sky-300"
              )}
            >
              {s.icon}
            </span>
            <div>
              <div className="text-sm font-medium text-white">{s.label}</div>
              <div className="text-xs text-slate-400">{s.sub}</div>
            </div>
          </div>
        ))}
      </div>
      <div aria-hidden="true" />
      <div className="relative z-10 flex flex-col items-center gap-2">
        <div
          ref={logo}
          role="button"
          tabIndex={0}
          aria-label="Send a sample sync from every source"
          onMouseEnter={() => setHot(all)}
          onMouseLeave={() => setHot([])}
          onFocus={() => setHot(all)}
          onBlur={() => setHot([])}
          onClick={() => fire(all)}
          onKeyDown={(e) => onKey(e, all)}
          className={cn(
            "cursor-pointer rounded-[14px] transition-[transform,box-shadow] duration-300 ease-fluid hover:scale-105 active:scale-95",
            hot.length === SOURCES.length
              ? "shadow-[0_0_36px_4px_rgba(94,231,255,0.55)]"
              : "shadow-[0_0_24px_0_rgba(94,231,255,0.3)]"
          )}
        >
          <ZentraMark className="size-14" />
        </div>
        <span className="text-xs text-slate-400">One workspace</span>
      </div>
    </div>
  )
}
