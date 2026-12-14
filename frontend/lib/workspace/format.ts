export function fmtInt(n: number | string | undefined): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return "—"
  return Math.round(num).toLocaleString("en-US")
}

export function fmtDec(n: number | string | undefined, digits = 1): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return "—"
  return num.toLocaleString("en-US", {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  })
}

export function fmtCompact(n: number | string | undefined): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return "—"
  if (Math.abs(num) >= 1_000_000) return (num / 1_000_000).toFixed(1) + "M"
  if (Math.abs(num) >= 10_000) return (num / 1_000).toFixed(1) + "K"
  return fmtInt(num)
}

export function fmtCurrency(n: number | string | undefined): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return "—"
  return "₱" + Math.round(num).toLocaleString("en-US")
}

export function fmtPct(n: number): string {
  if (!Number.isFinite(n)) return "—"
  return n.toFixed(1) + "%"
}

export function fmtMb(mb: number): string {
  if (!Number.isFinite(mb)) return "—"
  if (mb >= 1024) return (mb / 1024).toFixed(2) + " GB"
  return Math.round(mb) + " MB"
}

export function fmtClock(sec: number): string {
  if (!Number.isFinite(sec)) return "—"
  const m = Math.floor(sec / 60)
  const s = Math.round(sec % 60)
  return m > 0 ? `${m}m ${s}s` : `${s}s`
}

export function relTime(iso?: string): string {
  if (!iso) return "—"
  const ts = new Date(iso).getTime()
  if (Number.isNaN(ts)) return "—"
  const diffSec = Math.round((Date.now() - ts) / 1000)
  if (diffSec < 0) {
    const ahead = Math.abs(diffSec)
    if (ahead < 3600) return `in ${Math.max(1, Math.round(ahead / 60))}m`
    if (ahead < 86400) return `in ${Math.round(ahead / 3600)}h`
    return `in ${Math.round(ahead / 86400)}d`
  }
  if (diffSec < 60) return "just now"
  if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`
  if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`
  return `${Math.floor(diffSec / 86400)}d ago`
}

export function dateShort(iso?: string | number | boolean): string {
  if (!iso || typeof iso === "boolean") return "—"
  const d = new Date(String(iso))
  if (Number.isNaN(d.getTime())) return String(iso)
  return d.toLocaleDateString("en-US", { month: "short", day: "numeric" })
}

export function dateFull(iso?: string): string {
  if (!iso) return "—"
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d.toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
  })
}

export function dateTime(iso?: string): string {
  if (!iso) return "—"
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d.toLocaleString("en-US", {
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  })
}

export function stamp(iso?: string): string {
  if (!iso) return "—"
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d.toLocaleString("en-US", {
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  })
}

export function fmtList(items: string[], max = 3): string {
  if (!items.length) return "—"
  if (items.length <= max) return items.join(", ")
  return `${items.slice(0, max).join(", ")} +${items.length - max} more`
}

export function toCsv(
  headers: string[],
  rows: Array<Array<string | number | undefined>>
): string {
  const esc = (val: string | number | undefined) => {
    const s = val === undefined || val === null ? "" : String(val)
    return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
  }
  return [
    headers.map(esc).join(","),
    ...rows.map((r) => r.map(esc).join(",")),
  ].join("\n")
}

export function downloadCsv(filename: string, csv: string): void {
  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" })
  const url = URL.createObjectURL(blob)
  const a = document.createElement("a")
  a.href = url
  a.download = filename
  a.click()
  URL.revokeObjectURL(url)
}
