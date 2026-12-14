import type {
  ModuleMetricDef,
  ModuleRecord,
  SchemaField,
  ValidationFailure,
  ValidationRule,
  WorkspaceModule,
  WorkspaceState,
} from "./types"

export function toNumeric(val: unknown): number {
  if (typeof val === "number") return val
  if (typeof val === "string" && val.trim() !== "") {
    const n = Number(val)
    return Number.isNaN(n) ? Number.NaN : n
  }
  return Number.NaN
}

export function validateRecord(
  mod: WorkspaceModule,
  record: Record<string, string | number | boolean | undefined>
): ValidationFailure[] {
  const reasons: ValidationFailure[] = []

  for (const rule of mod.rules) {
    if (!rule.enabled) continue
    const raw = record[rule.field]
    const str = raw === undefined || raw === null ? "" : String(raw).trim()

    if (rule.type === "required") {
      if (str === "") {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: "(empty)",
        })
      }
      continue
    }

    if (rule.type === "numeric") {
      const n = toNumeric(raw)
      const min = rule.params?.min
      const max = rule.params?.max
      if (Number.isNaN(n)) {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: str || "(empty)",
        })
      } else if (min !== undefined && n < min) {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: str,
        })
      } else if (max !== undefined && n > max) {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: str,
        })
      }
      continue
    }

    if (rule.type === "allowed") {
      const allowed = rule.params?.values ?? []
      if (!allowed.includes(str)) {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: str || "(empty)",
        })
      }
      continue
    }

    if (rule.type === "format") {
      if (rule.params?.kind === "date") {
        const d = new Date(str)
        if (!str || Number.isNaN(d.getTime())) {
          reasons.push({
            ruleId: rule.id,
            field: rule.field,
            message: rule.label,
            value: str || "(empty)",
          })
        }
      } else if (rule.params?.kind === "email") {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(str)) {
          reasons.push({
            ruleId: rule.id,
            field: rule.field,
            message: rule.label,
            value: str || "(empty)",
          })
        }
      }
      continue
    }

    if (rule.type === "duplicate") {
      if (!str) continue
      const scope = rule.params?.scope
      const dup = mod.records.some((existing) => {
        if (String(existing[rule.field] ?? "").trim() !== str) return false
        if (scope) {
          return (
            String(existing[scope] ?? "").trim() ===
            String(record[scope] ?? "").trim()
          )
        }
        return true
      })
      if (dup) {
        reasons.push({
          ruleId: rule.id,
          field: rule.field,
          message: rule.label,
          value: str,
        })
      }
    }
  }

  return reasons
}

export function buildRulesForSchema(schema: SchemaField[]): ValidationRule[] {
  const rules: ValidationRule[] = []
  for (const field of schema) {
    if (field.required && field.type !== "enum") {
      rules.push({
        id: `gen-${field.key}-req`,
        field: field.key,
        type: "required",
        label: `${field.label} is required`,
        enabled: true,
        params: {},
      })
    }
    if (field.type === "enum" && field.options?.length) {
      rules.push({
        id: `gen-${field.key}-allow`,
        field: field.key,
        type: "allowed",
        label: `${field.label} must be one of ${field.options.join(", ")}`,
        enabled: true,
        params: { values: [...field.options] },
      })
    }
    if (field.type === "number") {
      rules.push({
        id: `gen-${field.key}-num`,
        field: field.key,
        type: "numeric",
        label: `${field.label} must be a number of at least 0`,
        enabled: true,
        params: { min: 0 },
      })
    }
    if (field.type === "date") {
      rules.push({
        id: `gen-${field.key}-date`,
        field: field.key,
        type: "format",
        label: `${field.label} must be a valid date`,
        enabled: true,
        params: { kind: "date" },
      })
    }
    if (field.type === "email") {
      rules.push({
        id: `gen-${field.key}-mail`,
        field: field.key,
        type: "format",
        label: `${field.label} must be a valid address`,
        enabled: true,
        params: { kind: "email" },
      })
    }
  }

  const idField = schema[0]
  if (idField) {
    rules.unshift({
      id: "gen-dup",
      field: idField.key,
      type: "duplicate",
      label: `${idField.label} must be unique in the central database`,
      enabled: true,
      params: {},
    })
  }
  return rules
}

export function computeMetric(
  mod: WorkspaceModule,
  metric: ModuleMetricDef
): number {
  const rows = mod.records
  if (metric.type === "count") return rows.length

  if (metric.type === "sum" && metric.field) {
    return rows.reduce((acc, row) => {
      const n = toNumeric(row[metric.field!])
      return acc + (Number.isNaN(n) ? 0 : n)
    }, 0)
  }

  if (metric.type === "sumProduct" && metric.field && metric.field2) {
    return rows.reduce((acc, row) => {
      const a = toNumeric(row[metric.field!])
      const b = toNumeric(row[metric.field2!])
      return acc + (Number.isNaN(a) || Number.isNaN(b) ? 0 : a * b)
    }, 0)
  }

  if (metric.type === "distinct" && metric.field) {
    const set = new Set<string>()
    for (const row of rows) {
      const v = row[metric.field]
      if (v !== undefined && v !== null && String(v).trim() !== "") {
        set.add(String(v))
      }
    }
    return set.size
  }

  if (metric.type === "countWhere" && metric.field) {
    const targets = metric.params?.values ?? []
    return rows.filter((row) =>
      targets.includes(String(row[metric.field!] ?? ""))
    ).length
  }

  return 0
}

export function computeTrend(
  mod: WorkspaceModule
): Array<{ label: string; value: number }> {
  const cfg = mod.dashboard.trend
  if (!cfg) return []

  if (cfg.bucket === "period") {
    const map = new Map<string, number>()
    for (const row of mod.records) {
      const key = String(row[cfg.field] ?? "Unknown")
      const val =
        cfg.type === "count" ? 1 : toNumeric(row.gross ?? row.amount ?? 1)
      map.set(key, (map.get(key) ?? 0) + (Number.isNaN(val) ? 0 : val))
    }
    return Array.from(map.entries())
      .sort(([a], [b]) => a.localeCompare(b))
      .map(([label, value]) => ({ label, value }))
  }

  const days = cfg.days ?? 14
  const buckets: Array<{ key: string; label: string; value: number }> = []
  const now = new Date()
  for (let i = days - 1; i >= 0; i--) {
    const d = new Date(now)
    d.setDate(d.getDate() - i)
    const key = d.toISOString().slice(0, 10)
    const label = d.toLocaleDateString("en-US", {
      month: "short",
      day: "numeric",
    })
    buckets.push({ key, label, value: 0 })
  }
  const byKey = new Map(buckets.map((b) => [b.key, b]))

  for (const row of mod.records) {
    const rawDate =
      row.updatedAt ??
      row.placedAt ??
      row.issuedAt ??
      row.openedAt ??
      row._ingestedAt
    if (!rawDate || typeof rawDate === "boolean") continue
    const d = new Date(String(rawDate))
    if (Number.isNaN(d.getTime())) continue
    const key = d.toISOString().slice(0, 10)
    const bucket = byKey.get(key)
    if (!bucket) continue
    const inc = cfg.type === "count" ? 1 : toNumeric(row[cfg.field])
    bucket.value += Number.isNaN(inc) ? 0 : inc
  }

  return buckets.map(({ label, value }) => ({ label, value }))
}

export function computeGroup(
  mod: WorkspaceModule
): Array<{ label: string; value: number }> {
  const cfg = mod.dashboard.group
  if (!cfg) return []
  const map = new Map<string, number>()

  for (const row of mod.records) {
    const key = String(row[cfg.field] ?? "Unassigned")
    const inc =
      cfg.type === "count" ? 1 : toNumeric(row[cfg.valueField ?? cfg.field])
    map.set(key, (map.get(key) ?? 0) + (Number.isNaN(inc) ? 0 : inc))
  }

  return Array.from(map.entries())
    .sort((a, b) => b[1] - a[1])
    .map(([label, value]) => ({ label, value }))
}

export function stockStatus(record: ModuleRecord): "out" | "low" | "ok" {
  const q = toNumeric(record.qty)
  if (Number.isNaN(q) || q <= 0) return "out"
  const rp = toNumeric(record.reorderPoint)
  if (!Number.isNaN(rp) && q < rp) return "low"
  return "ok"
}

export function computePassRate(state: WorkspaceState): number {
  let ingested = 0
  let rejected = 0
  for (const r of state.runs) {
    ingested += r.ingested
    rejected += r.rejected
  }
  if (!ingested) return 100
  return Math.round(((ingested - rejected) / ingested) * 1000) / 10
}
