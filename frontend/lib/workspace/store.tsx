"use client"

import * as React from "react"
import type {
  ActivityLogItem,
  AdapterType,
  BackupConfig,
  ModuleRecord,
  MovementType,
  PipelineRun,
  RoleId,
  RolePermissions,
  SchemaField,
  StockMovement,
  ToastMessage,
  ValidationFailure,
  ValidationRule,
  WorkspaceModule,
  WorkspaceState,
} from "./types"
import {
  COMPANIES,
  CONTACTS,
  ITEMS,
  ROLES,
  WAREHOUSES,
  createInitialState,
} from "./seed"
import { buildRulesForSchema, toNumeric, validateRecord } from "./validation"

const STORAGE_KEY = "ifixz.workspace.prototype.v1"

interface RegisterManifest {
  name: string
  key: string
  kind: "native" | "external"
  owner: string
  description: string
  adapterType: AdapterType
  syncMode: "realtime" | "batch"
  interval: string
  connection: Record<string, string>
  mapping: Record<string, string>
  schema: SchemaField[]
  rules: ValidationRule[]
}

interface StockMovementInput {
  recordId: string
  type: MovementType
  qty: number
  reference: string
  note?: string
  targetWarehouse?: string
}

interface WorkspaceContextValue {
  state: WorkspaceState
  hydrated: boolean
  toasts: ToastMessage[]
  pushToast: (toast: Omit<ToastMessage, "id">) => void
  dismissToast: (id: string) => void
  role: (typeof ROLES)[RoleId]
  can: (perm: keyof RolePermissions) => boolean
  activeModules: WorkspaceModule[]
  staleModules: WorkspaceModule[]
  totalRecordCount: number
  setRole: (roleId: RoleId) => void
  resetDemoData: () => void
  toggleRule: (moduleId: string, ruleId: string, enabled: boolean) => void
  addRule: (
    moduleId: string,
    rule: Omit<ValidationRule, "id" | "enabled">
  ) => void
  removeRule: (moduleId: string, ruleId: string) => void
  runPipeline: (
    moduleId: string,
    source: "sync" | "bulk"
  ) => {
    blocked?: boolean
    message?: string
    run?: PipelineRun
  }
  retryRejected: (rejectedId: string) => {
    accepted: boolean
    reasons?: ValidationFailure[]
  }
  discardRejected: (rejectedId: string) => void
  registerModule: (manifest: RegisterManifest) => WorkspaceModule
  setModuleStatus: (moduleId: string, status: "active" | "disabled") => void
  setSourceState: (moduleId: string, sourceState: "up" | "down") => void
  addRecord: (
    moduleId: string,
    payload: Record<string, string | number | boolean | undefined>
  ) => { ok: boolean; reasons?: ValidationFailure[]; record?: ModuleRecord }
  stockMovement: (
    moduleId: string,
    input: StockMovementInput
  ) => {
    ok: boolean
    field?: string
    message?: string
    movement?: StockMovement
  }
  saveBackupConfig: (patch: Partial<BackupConfig>) => void
  runBackupNow: () => void
  restoreBackup: (backupId: string) => void
}

const WorkspaceContext = React.createContext<WorkspaceContextValue | null>(null)

function prependActivity(
  list: ActivityLogItem[],
  item: ActivityLogItem
): ActivityLogItem[] {
  return [item, ...list].slice(0, 30)
}

export function WorkspaceProvider({ children }: { children: React.ReactNode }) {
  const [state, setState] = React.useState<WorkspaceState>(() =>
    createInitialState()
  )
  const [hydrated, setHydrated] = React.useState(false)
  const [toasts, setToasts] = React.useState<ToastMessage[]>([])

  React.useEffect(() => {
    queueMicrotask(() => {
      try {
        const raw = window.localStorage.getItem(STORAGE_KEY)
        if (raw) {
          const parsed = JSON.parse(raw) as WorkspaceState
          if (parsed && Array.isArray(parsed.modules) && parsed.role) {
            setState(parsed)
          }
        }
      } catch {
        // Fall back to fresh seeded state if storage is unavailable or malformed
      } finally {
        setHydrated(true)
      }
    })
  }, [])

  React.useEffect(() => {
    if (!hydrated) return
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state))
    } catch {
      // Ignore quota errors in prototype mode
    }
  }, [state, hydrated])

  const dismissToast = React.useCallback((id: string) => {
    setToasts((prev) => prev.filter((t) => t.id !== id))
  }, [])

  const pushToast = React.useCallback(
    (toast: Omit<ToastMessage, "id">) => {
      const id = `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`
      setToasts((prev) => [...prev, { ...toast, id }].slice(-4))
      window.setTimeout(() => {
        dismissToast(id)
      }, 4500)
    },
    [dismissToast]
  )

  const role = ROLES[state.role] ?? ROLES.super_admin
  const can = React.useCallback(
    (perm: keyof RolePermissions) => Boolean(role.perms[perm]),
    [role]
  )

  const activeModules = React.useMemo(
    () => state.modules.filter((m) => m.status === "active"),
    [state.modules]
  )

  const staleModules = React.useMemo(
    () => activeModules.filter((m) => m.source.state === "down"),
    [activeModules]
  )

  const totalRecordCount = React.useMemo(
    () => state.modules.reduce((acc, m) => acc + m.records.length, 0),
    [state.modules]
  )

  const setRole = React.useCallback(
    (roleId: RoleId) => {
      const next = ROLES[roleId]
      if (!next) return
      setState((prev) => ({
        ...prev,
        role: roleId,
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: next.person.name,
          action: "Role switched",
          detail: `${next.person.name} signed in as ${next.label}`,
          icon: "user",
        }),
      }))
      pushToast({
        tone: "info",
        title: `Switched to ${next.label}`,
        detail: next.person.name,
      })
    },
    [pushToast]
  )

  const resetDemoData = React.useCallback(() => {
    const fresh = createInitialState()
    setState(fresh)
    try {
      window.localStorage.removeItem(STORAGE_KEY)
    } catch {
      // Ignore
    }
    pushToast({
      tone: "ok",
      title: "Sample data restored",
      detail: "Workspace reset to seeded V2 state",
    })
  }, [pushToast])

  const toggleRule = React.useCallback(
    (moduleId: string, ruleId: string, enabled: boolean) => {
      setState((prev) => {
        const mod = prev.modules.find((m) => m.id === moduleId)
        const rule = mod?.rules.find((r) => r.id === ruleId)
        if (!mod || !rule) return prev
        return {
          ...prev,
          modules: prev.modules.map((m) =>
            m.id !== moduleId
              ? m
              : {
                  ...m,
                  rules: m.rules.map((r) =>
                    r.id === ruleId ? { ...r, enabled } : r
                  ),
                }
          ),
          activity: prependActivity(prev.activity, {
            at: new Date().toISOString(),
            actor: ROLES[prev.role].person.name,
            action: `Validation rule ${enabled ? "enabled" : "disabled"}`,
            detail: `${mod.name} — ${rule.label}`,
            icon: "rule",
          }),
        }
      })
    },
    []
  )

  const addRule = React.useCallback(
    (moduleId: string, rule: Omit<ValidationRule, "id" | "enabled">) => {
      setState((prev) => {
        const mod = prev.modules.find((m) => m.id === moduleId)
        if (!mod) return prev
        const created: ValidationRule = {
          ...rule,
          id: `r-${mod.id}-${mod.rules.length + 1}-${Math.floor(Math.random() * 900 + 100)}`,
          enabled: true,
        }
        return {
          ...prev,
          modules: prev.modules.map((m) =>
            m.id !== moduleId ? m : { ...m, rules: [...m.rules, created] }
          ),
          activity: prependActivity(prev.activity, {
            at: new Date().toISOString(),
            actor: ROLES[prev.role].person.name,
            action: "Validation rule added",
            detail: `${mod.name} — ${created.label}`,
            icon: "rule",
          }),
        }
      })
      pushToast({ tone: "ok", title: "Validation rule added" })
    },
    [pushToast]
  )

  const removeRule = React.useCallback(
    (moduleId: string, ruleId: string) => {
      setState((prev) => {
        const mod = prev.modules.find((m) => m.id === moduleId)
        const rule = mod?.rules.find((r) => r.id === ruleId)
        if (!mod || !rule) return prev
        return {
          ...prev,
          modules: prev.modules.map((m) =>
            m.id !== moduleId
              ? m
              : { ...m, rules: m.rules.filter((r) => r.id !== ruleId) }
          ),
          activity: prependActivity(prev.activity, {
            at: new Date().toISOString(),
            actor: ROLES[prev.role].person.name,
            action: "Validation rule removed",
            detail: `${mod.name} — ${rule.label}`,
            icon: "rule",
          }),
        }
      })
      pushToast({ tone: "info", title: "Validation rule removed" })
    },
    [pushToast]
  )

  const runPipeline = React.useCallback(
    (moduleId: string, source: "sync" | "bulk") => {
      const mod = state.modules.find((m) => m.id === moduleId)
      if (!mod) return { blocked: true, message: "Module not found." }
      if (
        mod.kind === "external" &&
        mod.source.state === "down" &&
        source === "sync"
      ) {
        const msg =
          "Source system unreachable — nothing pulled. The dashboard keeps serving the last synced snapshot."
        pushToast({ tone: "warn", title: "Sync blocked", detail: msg })
        return { blocked: true, message: msg }
      }

      const count = source === "bulk" ? 18 : 12
      const passed: ModuleRecord[] = []
      const failed: WorkspaceState["rejected"] = []
      const firstKey = mod.schema[0]?.key ?? "id"
      let rejSeq =
        state.rejected.reduce((max, r) => {
          const n = parseInt(r.id.replace("REJ-", ""), 10)
          return Number.isNaN(n) ? max : Math.max(max, n)
        }, 0) + 1

      for (let i = 0; i < count; i++) {
        const row: Record<string, string | number | boolean | undefined> = {
          _source: source,
        }
        for (const field of mod.schema) {
          if (field.type === "number")
            row[field.key] = 20 + Math.floor(Math.random() * 500)
          else if (field.type === "enum" && field.options?.length)
            row[field.key] =
              field.options[Math.floor(Math.random() * field.options.length)]
          else if (field.type === "email")
            row[field.key] =
              CONTACTS[Math.floor(Math.random() * CONTACTS.length)]
          else if (field.type === "date")
            row[field.key] = new Date().toISOString()
          else if (field.key === "sku")
            row[field.key] = `SKU-${1050 + Math.floor(Math.random() * 45)}`
          else if (field.key === "orderRef")
            row[field.key] = `SO-${92000 + Math.floor(Math.random() * 900)}`
          else if (field.key === "itemName")
            row[field.key] = ITEMS[Math.floor(Math.random() * ITEMS.length)][1]
          else if (field.key === "customer")
            row[field.key] =
              COMPANIES[Math.floor(Math.random() * COMPANIES.length)]
          else
            row[field.key] = `Sample ${100 + Math.floor(Math.random() * 899)}`
        }

        // Inject ~16% realistic defects so the triage queue demonstrates rule catching
        if (Math.random() < 0.16 && mod.schema.length > 0) {
          const target =
            mod.schema[Math.floor(Math.random() * mod.schema.length)]
          if (target.type === "number")
            row[target.key] = -Math.floor(Math.random() * 25 + 1)
          else if (target.type === "enum") row[target.key] = "Unlisted value"
          else row[target.key] = ""
        }

        const modSnapshot: WorkspaceModule = {
          ...mod,
          records: [...mod.records, ...passed],
        }
        const reasons = validateRecord(modSnapshot, row)
        if (reasons.length === 0) {
          passed.push({
            ...row,
            _ingestedAt: new Date().toISOString(),
            id: `${String(row[firstKey])}-${mod.records.length + passed.length + 1}`,
          })
        } else {
          failed.push({
            id: `REJ-${rejSeq++}`,
            moduleId: mod.id,
            source,
            receivedAt: new Date().toISOString(),
            payload: row,
            reasons,
          })
        }
      }

      const nextSeq = state.runSeq + 1
      const run: PipelineRun = {
        id: `RUN-${nextSeq}`,
        moduleId: mod.id,
        source,
        ingested: count,
        passed: passed.length,
        rejected: failed.length,
        durationMs: 180 + count * 9,
        at: new Date().toISOString(),
        actor: role.person.name,
      }

      setState((prev) => ({
        ...prev,
        runSeq: prev.runSeq + 1,
        modules: prev.modules.map((m) =>
          m.id !== mod.id
            ? m
            : {
                ...m,
                records: [...passed, ...m.records],
                source: { ...m.source, lastSyncedAt: new Date().toISOString() },
              }
        ),
        runs: [run, ...prev.runs].slice(0, 25),
        rejected: [...failed, ...prev.rejected],
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: "Pipeline run completed",
          detail: `${mod.name} — ${run.ingested} rows ingested, ${run.passed} passed, ${run.rejected} rejected`,
          icon: "pipeline",
        }),
      }))

      pushToast({
        tone: failed.length ? "warn" : "ok",
        title: `${run.id} completed`,
        detail: `${run.passed} passed · ${run.rejected} rejected`,
      })

      return { run }
    },
    [state.modules, state.rejected, state.runSeq, role.person.name, pushToast]
  )

  const retryRejected = React.useCallback(
    (rejectedId: string) => {
      const target = state.rejected.find((r) => r.id === rejectedId)
      if (!target) return { accepted: false }
      const mod = state.modules.find((m) => m.id === target.moduleId)
      if (!mod) return { accepted: false }

      const reasons = validateRecord(mod, target.payload)
      if (reasons.length === 0) {
        const firstKey = mod.schema[0]?.key ?? "id"
        const newRec: ModuleRecord = {
          ...target.payload,
          _ingestedAt: new Date().toISOString(),
          id: `${String(target.payload[firstKey] ?? "REC")}-${mod.records.length + 1}`,
        }
        setState((prev) => ({
          ...prev,
          modules: prev.modules.map((m) =>
            m.id !== mod.id ? m : { ...m, records: [newRec, ...m.records] }
          ),
          rejected: prev.rejected.filter((r) => r.id !== rejectedId),
          activity: prependActivity(prev.activity, {
            at: new Date().toISOString(),
            actor: role.person.name,
            action: "Rejected record accepted",
            detail: `${mod.name} — ${target.id} passed on re-validation`,
            icon: "pipeline",
          }),
        }))
        pushToast({
          tone: "ok",
          title: `${target.id} accepted into ${mod.name}`,
        })
        return { accepted: true }
      }

      setState((prev) => ({
        ...prev,
        rejected: prev.rejected.map((r) =>
          r.id === rejectedId ? { ...r, reasons } : r
        ),
      }))
      pushToast({
        tone: "danger",
        title: `${target.id} still fails validation`,
        detail: reasons[0]?.message,
      })
      return { accepted: false, reasons }
    },
    [state.rejected, state.modules, role.person.name, pushToast]
  )

  const discardRejected = React.useCallback(
    (rejectedId: string) => {
      const target = state.rejected.find((r) => r.id === rejectedId)
      const mod = target
        ? state.modules.find((m) => m.id === target.moduleId)
        : null
      setState((prev) => ({
        ...prev,
        rejected: prev.rejected.filter((r) => r.id !== rejectedId),
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: "Rejected record discarded",
          detail: `${mod?.name ?? "Module"} — ${rejectedId}`,
          icon: "alert",
        }),
      }))
      pushToast({ tone: "info", title: `Discarded ${rejectedId}` })
    },
    [state.rejected, state.modules, role.person.name, pushToast]
  )

  const registerModule = React.useCallback(
    (manifest: RegisterManifest): WorkspaceModule => {
      const firstDate = manifest.schema.find((f) => f.type === "date")
      const firstEnum = manifest.schema.find((f) => f.type === "enum")
      const created: WorkspaceModule = {
        id: manifest.key,
        name: manifest.name,
        key: manifest.key,
        kind: manifest.kind,
        owner: manifest.owner,
        version: "1.0.0",
        description: manifest.description,
        status: "active",
        createdAt: new Date().toISOString(),
        adapter: {
          type: manifest.adapterType,
          syncMode: manifest.syncMode,
          interval:
            manifest.syncMode === "realtime"
              ? "Real-time where supported"
              : manifest.interval || "Every 15 min",
          connection: manifest.connection,
          mapping: manifest.mapping,
        },
        schema: manifest.schema,
        rules: manifest.rules.length
          ? manifest.rules
          : buildRulesForSchema(manifest.schema),
        dashboard: {
          metrics: [
            { key: "total", label: "Total records", type: "count" },
            ...(manifest.schema.find((f) => f.type === "number")
              ? [
                  {
                    key: "sum",
                    label: `Total ${manifest.schema.find((f) => f.type === "number")!.label}`,
                    type: "sum" as const,
                    field: manifest.schema.find((f) => f.type === "number")!
                      .key,
                  },
                ]
              : []),
          ],
          trend: firstDate
            ? {
                field: firstDate.key,
                label: "Records over time",
                type: "count",
                bucket: "day",
                days: 14,
              }
            : undefined,
          group: firstEnum
            ? {
                field: firstEnum.key,
                label: `Records by ${firstEnum.label}`,
                type: "count",
              }
            : undefined,
        },
        sharedMetrics: ["records"],
        source: { state: "up", lastSyncedAt: new Date().toISOString() },
        records: [],
      }

      setState((prev) => ({
        ...prev,
        modules: [...prev.modules, created],
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: "Module registered and activated",
          detail: `${created.name} — ${created.kind} (${created.adapter.type})`,
          icon: "module",
        }),
      }))
      pushToast({
        tone: "ok",
        title: `${created.name} registered`,
        detail: "Added to sidebar navigation without redeploy",
      })
      return created
    },
    [role.person.name, pushToast]
  )

  const setModuleStatus = React.useCallback(
    (moduleId: string, status: "active" | "disabled") => {
      const mod = state.modules.find((m) => m.id === moduleId)
      if (!mod) return
      setState((prev) => ({
        ...prev,
        modules: prev.modules.map((m) =>
          m.id === moduleId ? { ...m, status } : m
        ),
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: `Module ${status === "active" ? "activated" : "deactivated"}`,
          detail: `${mod.name} — navigation and routing updated immediately`,
          icon: "module",
        }),
      }))
      pushToast({
        tone: "info",
        title: `${mod.name} ${status === "active" ? "activated" : "deactivated"}`,
      })
    },
    [state.modules, role.person.name, pushToast]
  )

  const setSourceState = React.useCallback(
    (moduleId: string, sourceState: "up" | "down") => {
      const mod = state.modules.find((m) => m.id === moduleId)
      if (!mod) return
      setState((prev) => ({
        ...prev,
        modules: prev.modules.map((m) =>
          m.id !== moduleId
            ? m
            : {
                ...m,
                source: {
                  state: sourceState,
                  lastSyncedAt:
                    sourceState === "up"
                      ? new Date().toISOString()
                      : m.source.lastSyncedAt,
                },
              }
        ),
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action:
            sourceState === "down"
              ? "Source unreachable"
              : "Source reachable again",
          detail:
            sourceState === "down"
              ? `${mod.name} — serving last synced snapshot`
              : `${mod.name} — sync resumed`,
          icon: sourceState === "down" ? "alert" : "sync",
        }),
      }))
      pushToast({
        tone: sourceState === "down" ? "warn" : "ok",
        title:
          sourceState === "down"
            ? `${mod.name} marked unreachable`
            : `${mod.name} sync restored`,
      })
    },
    [state.modules, role.person.name, pushToast]
  )

  const addRecord = React.useCallback(
    (
      moduleId: string,
      payload: Record<string, string | number | boolean | undefined>
    ) => {
      const mod = state.modules.find((m) => m.id === moduleId)
      if (!mod) return { ok: false }
      const reasons = validateRecord(mod, payload)
      if (reasons.length > 0) return { ok: false, reasons }

      const firstKey = mod.schema[0]?.key ?? "id"
      const record: ModuleRecord = {
        ...payload,
        _source: "native",
        _ingestedAt: new Date().toISOString(),
        id: `${String(payload[firstKey] ?? "REC")}-${mod.records.length + 1}`,
      }

      setState((prev) => ({
        ...prev,
        modules: prev.modules.map((m) =>
          m.id !== moduleId ? m : { ...m, records: [record, ...m.records] }
        ),
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: "Record added",
          detail: `${mod.name} — ${record.id}`,
          icon: "module",
        }),
      }))
      pushToast({ tone: "ok", title: `Added ${record.id} to ${mod.name}` })
      return { ok: true, record }
    },
    [state.modules, role.person.name, pushToast]
  )

  const stockMovement = React.useCallback(
    (moduleId: string, input: StockMovementInput) => {
      if (!can("inputRecords")) {
        return {
          ok: false,
          message:
            "Your role cannot change stock. Switch to Organization admin or Department employee from the account menu.",
        }
      }
      const mod = state.modules.find((m) => m.id === moduleId)
      if (!mod) return { ok: false, message: "Module not found." }
      const rec = mod.records.find((r) => r.id === input.recordId)
      if (!rec)
        return { ok: false, field: "recordId", message: "Pick a stock line." }

      const qty = Number(input.qty)
      if (!Number.isFinite(qty) || qty <= 0) {
        return {
          ok: false,
          field: "qty",
          message: "Quantity must be a positive number.",
        }
      }
      if (!input.reference.trim()) {
        return {
          ok: false,
          field: "reference",
          message: "Reference number is required for auditability.",
        }
      }

      const beforeQty = toNumeric(rec.qty) || 0
      let afterQty = beforeQty
      let delta = qty

      if (input.type === "receive") {
        afterQty = beforeQty + qty
        delta = qty
      } else if (input.type === "issue") {
        if (qty > beforeQty) {
          return {
            ok: false,
            field: "qty",
            message: `Cannot issue ${qty} units — only ${beforeQty} on hand in ${String(rec.warehouse)}.`,
          }
        }
        afterQty = beforeQty - qty
        delta = -qty
      } else if (input.type === "adjust") {
        afterQty = qty
        delta = qty - beforeQty
      } else if (input.type === "transfer") {
        if (
          !input.targetWarehouse ||
          input.targetWarehouse === String(rec.warehouse)
        ) {
          return {
            ok: false,
            field: "targetWarehouse",
            message: "Choose a different destination warehouse for transfer.",
          }
        }
        if (qty > beforeQty) {
          return {
            ok: false,
            field: "qty",
            message: `Cannot transfer ${qty} units — only ${beforeQty} on hand.`,
          }
        }
        afterQty = beforeQty - qty
        delta = -qty
      }

      const movement: StockMovement = {
        id: `MOV-${Date.now().toString().slice(-6)}`,
        moduleId,
        recordId: rec.id,
        sku: String(rec.sku),
        itemName: String(rec.itemName),
        warehouse: String(rec.warehouse),
        targetWarehouse: input.targetWarehouse,
        type: input.type,
        delta,
        beforeQty,
        afterQty,
        reference: input.reference.trim(),
        note: input.note?.trim() ?? "",
        actor: role.person.name,
        at: new Date().toISOString(),
      }

      setState((prev) => ({
        ...prev,
        modules: prev.modules.map((m) => {
          if (m.id !== moduleId) return m
          let updatedRecords = m.records.map((r) =>
            r.id === rec.id
              ? { ...r, qty: afterQty, updatedAt: new Date().toISOString() }
              : r
          )
          if (input.type === "transfer" && input.targetWarehouse) {
            const dest = updatedRecords.find(
              (r) => r.sku === rec.sku && r.warehouse === input.targetWarehouse
            )
            if (dest) {
              updatedRecords = updatedRecords.map((r) =>
                r.id === dest.id
                  ? {
                      ...r,
                      qty: (toNumeric(r.qty) || 0) + qty,
                      updatedAt: new Date().toISOString(),
                    }
                  : r
              )
            } else {
              updatedRecords = [
                {
                  ...rec,
                  id: `IMS-${String(rec.sku)}-${WAREHOUSES.indexOf(input.targetWarehouse) + 1}-${Date.now().toString().slice(-3)}`,
                  warehouse: input.targetWarehouse,
                  qty,
                  updatedAt: new Date().toISOString(),
                  _source: "native",
                  _ingestedAt: new Date().toISOString(),
                },
                ...updatedRecords,
              ]
            }
          }
          return { ...m, records: updatedRecords }
        }),
        movements: [movement, ...prev.movements],
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: `Stock ${input.type}`,
          detail: `${movement.sku} · ${delta >= 0 ? "+" : ""}${delta} units (${movement.reference})`,
          icon: "module",
        }),
      }))

      pushToast({
        tone: "ok",
        title: `Stock ${input.type} recorded`,
        detail: `${movement.sku} now at ${afterQty} units`,
      })
      return { ok: true, movement }
    },
    [can, state.modules, role.person.name, pushToast]
  )

  const saveBackupConfig = React.useCallback(
    (patch: Partial<BackupConfig>) => {
      setState((prev) => {
        const nextConfig = { ...prev.backups.config, ...patch }
        return {
          ...prev,
          backups: { ...prev.backups, config: nextConfig },
          activity: prependActivity(prev.activity, {
            at: new Date().toISOString(),
            actor: role.person.name,
            action: "Backup schedule updated",
            detail: `${nextConfig.schedule} at ${nextConfig.time}, retention ${nextConfig.retentionDays}d`,
            icon: "backup",
          }),
        }
      })
      pushToast({ tone: "ok", title: "Backup schedule saved" })
    },
    [role.person.name, pushToast]
  )

  const runBackupNow = React.useCallback(() => {
    const now = new Date()
    const id = `BKP-${now.toISOString().slice(0, 10).replace(/-/g, "")}-${now.toISOString().slice(11, 16).replace(":", "")}`
    const snapshot = {
      id,
      createdAt: now.toISOString(),
      trigger: "manual" as const,
      sizeMb: 400 + Math.round(totalRecordCount / 12),
      durationSec: 85 + Math.round(totalRecordCount / 90),
      records: totalRecordCount,
      status: "verified" as const,
    }
    setState((prev) => ({
      ...prev,
      backups: {
        ...prev.backups,
        items: [snapshot, ...prev.backups.items],
      },
      activity: prependActivity(prev.activity, {
        at: now.toISOString(),
        actor: role.person.name,
        action: "Manual backup completed",
        detail: `${snapshot.id} — ${snapshot.records} records captured`,
        icon: "backup",
      }),
    }))
    pushToast({ tone: "ok", title: `Snapshot ${id} verified` })
  }, [totalRecordCount, role.person.name, pushToast])

  const restoreBackup = React.useCallback(
    (backupId: string) => {
      setState((prev) => ({
        ...prev,
        activity: prependActivity(prev.activity, {
          at: new Date().toISOString(),
          actor: role.person.name,
          action: "Database restored",
          detail: `${backupId} — central database rolled back to this snapshot`,
          icon: "backup",
        }),
      }))
      pushToast({
        tone: "ok",
        title: `Restored to ${backupId}`,
        detail: "Snapshot rollback logged in workspace activity",
      })
    },
    [role.person.name, pushToast]
  )

  const value: WorkspaceContextValue = {
    state,
    hydrated,
    toasts,
    pushToast,
    dismissToast,
    role,
    can,
    activeModules,
    staleModules,
    totalRecordCount,
    setRole,
    resetDemoData,
    toggleRule,
    addRule,
    removeRule,
    runPipeline,
    retryRejected,
    discardRejected,
    registerModule,
    setModuleStatus,
    setSourceState,
    addRecord,
    stockMovement,
    saveBackupConfig,
    runBackupNow,
    restoreBackup,
  }

  return (
    <WorkspaceContext.Provider value={value}>
      {children}
    </WorkspaceContext.Provider>
  )
}

export function useWorkspace(): WorkspaceContextValue {
  const ctx = React.useContext(WorkspaceContext)
  if (!ctx) {
    throw new Error("useWorkspace must be used inside WorkspaceProvider")
  }
  return ctx
}
