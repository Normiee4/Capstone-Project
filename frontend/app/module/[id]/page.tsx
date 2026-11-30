"use client"

import * as React from "react"
import Link from "next/link"
import { useParams } from "next/navigation"
import {
  ArrowLeftRight,
  ArrowRight,
  Box,
  Inbox,
  Lock,
  Plus,
} from "lucide-react"
import { WAREHOUSES } from "@/lib/workspace/seed"
import { useWorkspace } from "@/lib/workspace/store"
import { dateShort, fmtInt, relTime } from "@/lib/workspace/format"
import {
  computeGroup,
  computeMetric,
  computeTrend,
  stockStatus,
} from "@/lib/workspace/validation"
import type { MovementType } from "@/lib/workspace/types"
import {
  Badge,
  Banner,
  EmptyState,
  MetricCard,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { BarChart, LineChart, ShareRows } from "@/components/charts/SvgCharts"

export default function ModuleDashboardPage() {
  const params = useParams<{ id: string }>()
  const moduleId = params?.id ?? ""
  const { state, can, addRecord, stockMovement } = useWorkspace()

  const mod = state.modules.find((m) => m.id === moduleId)

  const [addOpen, setAddOpen] = React.useState(false)
  const [formValues, setFormValues] = React.useState<Record<string, string>>({})
  const [formErrors, setFormErrors] = React.useState<string[]>([])

  // IMS Movement modal
  const [movOpen, setMovOpen] = React.useState(false)
  const [movType, setMovType] = React.useState<MovementType>("receive")
  const [movRecordId, setMovRecordId] = React.useState("")
  const [movQty, setMovQty] = React.useState("1")
  const [movRef, setMovRef] = React.useState("")
  const [movTargetWh, setMovTargetWh] = React.useState(WAREHOUSES[1])
  const [movNote, setMovNote] = React.useState("")
  const [movError, setMovError] = React.useState("")

  if (!mod) {
    return (
      <Panel>
        <div className="p-6">
          <EmptyState
            icon={<Box className="size-5" />}
            title="Module not found"
            description="This route does not match an active or registered module."
            action={
              <Link href="/registry">
                <PillButton size="sm">Open module registry</PillButton>
              </Link>
            }
          />
        </div>
      </Panel>
    )
  }

  const canInput = mod.kind === "native" && can("inputRecords")
  const isIms = mod.id === "ims"
  const trendData = computeTrend(mod)
  const groupData = computeGroup(mod)
  const latestRows = mod.records.slice(0, 6)
  const imsMovements = isIms
    ? state.movements.filter((m) => m.moduleId === mod.id).slice(0, 8)
    : []

  const stockHealth = { ok: 0, low: 0, out: 0 }
  if (isIms) {
    for (const r of mod.records) stockHealth[stockStatus(r)]++
  }

  function openAddModal() {
    if (!mod) return
    const defaults: Record<string, string> = {}
    for (const f of mod.schema) {
      if (f.type === "date") defaults[f.key] = new Date().toISOString().slice(0, 10)
      else if (f.type === "enum" && f.options?.length) defaults[f.key] = f.options[0]
      else defaults[f.key] = ""
    }
    setFormValues(defaults)
    setFormErrors([])
    setAddOpen(true)
  }

  function handleAddSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!mod) return
    const payload: Record<string, string | number> = {}
    for (const f of mod.schema) {
      const raw = formValues[f.key] ?? ""
      payload[f.key] = f.type === "number" && raw !== "" ? Number(raw) : raw
    }
    const res = addRecord(mod.id, payload)
    if (!res.ok) {
      setFormErrors(
        res.reasons?.map((r) => r.message) ?? ["Record failed validation."]
      )
      return
    }
    setAddOpen(false)
  }

  function openMovModal() {
    if (!mod) return
    setMovRecordId(mod.records[0]?.id ?? "")
    setMovType("receive")
    setMovQty("1")
    setMovRef("")
    setMovNote("")
    setMovError("")
    setMovOpen(true)
  }

  function handleMovSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!mod) return
    const res = stockMovement(mod.id, {
      recordId: movRecordId,
      type: movType,
      qty: Number(movQty),
      reference: movRef,
      note: movNote,
      targetWarehouse: movType === "transfer" ? movTargetWh : undefined,
    })
    if (!res.ok) {
      setMovError(res.message ?? "Could not record movement.")
      return
    }
    setMovOpen(false)
  }

  return (
    <div className="space-y-8">
      {mod.source.state === "down" && (
        <Banner
          tone="warn"
          title={`${mod.name} source is currently unreachable`}
          description="Showing the most recent validated records stored in the central database."
        />
      )}

      {/* Module Action Header */}
      <Panel>
        <div className="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
          <div className="flex flex-wrap items-center gap-2.5">
            <Badge variant={mod.kind === "native" ? "native" : "external"}>
              {mod.kind === "native" ? "Native" : "External"}
            </Badge>
            <StatusChip
              label={mod.status === "active" ? "Active" : "Deactivated"}
              tone={mod.status === "active" ? "ok" : "neutral"}
              dot
            />
            <span className="text-xs text-muted-foreground">
              Owner: {mod.owner} · {fmtInt(mod.records.length)} records
            </span>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Link href={`/module/${mod.id}/records`}>
              <PillButton variant="secondary" size="sm">
                <Inbox className="size-3.5" /> All records
              </PillButton>
            </Link>
            {isIms && canInput && (
              <PillButton
                variant="outline"
                size="sm"
                disabled={mod.records.length === 0}
                onClick={openMovModal}
              >
                <ArrowLeftRight className="size-3.5" /> Stock movement
              </PillButton>
            )}
            {canInput ? (
              <PillButton size="sm" onClick={openAddModal}>
                <Plus className="size-3.5" /> Add record
              </PillButton>
            ) : (
              <Badge variant="neutral">
                <Lock className="size-3" /> Read only
              </Badge>
            )}
          </div>
        </div>
      </Panel>

      {/* Schema-Driven KPI Row */}
      <section className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        {mod.dashboard.metrics.map((m, idx) => (
          <MetricCard
            key={m.key}
            label={m.label}
            value={fmtInt(computeMetric(mod, m))}
            note={
              mod.records.length === 0
                ? "Awaiting records"
                : `Computed from ${fmtInt(mod.records.length)} validated rows`
            }
            accent={idx === 0}
          />
        ))}
      </section>

      {/* IMS Inventory Operations Panel */}
      {isIms && (
        <Panel>
          <PanelHeader
            title="Inventory operations & movement ledger"
            subtitle="Validated stock movements (Receive, Issue, Adjust, Transfer) — never drives on-hand below zero"
            actions={
              <div className="flex flex-wrap items-center gap-2">
                <StatusChip label={`${stockHealth.ok} in stock`} tone="ok" />
                <StatusChip label={`${stockHealth.low} low`} tone="warn" />
                <StatusChip label={`${stockHealth.out} out`} tone="danger" />
              </div>
            }
          />
          {imsMovements.length === 0 ? (
            <div className="p-6">
              <EmptyState
                compact
                icon={<ArrowLeftRight className="size-5" />}
                title="No stock movements recorded yet"
                description={
                  mod.records.length === 0
                    ? "Add an inventory SKU first, then record Receive, Issue, Adjust, or Transfer movements."
                    : "Click Stock movement above to receive, issue, adjust, or transfer stock."
                }
              />
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead>
                  <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                    <th className="py-3 pl-6 pr-3 font-semibold">SKU</th>
                    <th className="px-3 py-3 font-semibold">Type</th>
                    <th className="px-3 py-3 font-semibold">Warehouse</th>
                    <th className="px-3 py-3 text-right font-semibold">Delta</th>
                    <th className="px-3 py-3 text-right font-semibold">After</th>
                    <th className="px-3 py-3 font-semibold">Reference</th>
                    <th className="py-3 pl-3 pr-6 text-right font-semibold">When</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border-soft">
                  {imsMovements.map((mv) => (
                    <tr key={mv.id} className="hover:bg-background/40">
                      <td className="py-3 pl-6 pr-3 font-mono font-semibold text-foreground">
                        {mv.sku}
                      </td>
                      <td className="px-3 py-3 capitalize text-foreground-2">
                        {mv.type}
                      </td>
                      <td className="px-3 py-3 text-muted-foreground">
                        <span>{mv.warehouse}</span>
                        {mv.targetWarehouse ? (
                          <span className="inline-flex items-center gap-1 pl-1">
                            <ArrowRight className="size-3" /> {mv.targetWarehouse}
                          </span>
                        ) : null}
                      </td>
                      <td
                        className={`px-3 py-3 text-right font-mono font-semibold tabular-nums ${
                          mv.delta >= 0 ? "text-success-text" : "text-warn-text"
                        }`}
                      >
                        {mv.delta >= 0 ? `+${mv.delta}` : mv.delta}
                      </td>
                      <td className="px-3 py-3 text-right font-mono tabular-nums">
                        {fmtInt(mv.afterQty)}
                      </td>
                      <td className="px-3 py-3 font-mono text-muted-foreground">
                        {mv.reference}
                      </td>
                      <td className="py-3 pl-3 pr-6 text-right font-mono text-muted-foreground">
                        {relTime(mv.at)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Panel>
      )}

      {/* Trend & Group Charts */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Panel>
          <PanelHeader
            title={mod.dashboard.trend?.label ?? "Activity over time"}
            subtitle="Last 14 days"
          />
          <div className="p-6">
            {mod.dashboard.trend?.bucket === "period" ? (
              <BarChart data={trendData} />
            ) : (
              <LineChart data={trendData} />
            )}
          </div>
        </Panel>

        <Panel>
          <PanelHeader
            title={mod.dashboard.group?.label ?? "Group breakdown"}
            subtitle="Distribution across validated records"
          />
          <div className="p-6">
            <ShareRows items={groupData} />
          </div>
        </Panel>
      </div>

      {/* Latest Records Preview */}
      <Panel>
        <PanelHeader
          title="Latest records"
          subtitle="Most recently ingested or created rows"
          actions={
            <Link href={`/module/${mod.id}/records`}>
              <PillButton variant="secondary" size="sm">
                View all records
              </PillButton>
            </Link>
          }
        />
        {latestRows.length === 0 ? (
          <div className="p-6">
            <EmptyState
              compact
              icon={<Inbox className="size-5" />}
              title="No records yet"
              description={
                canInput
                  ? "Add your first record or run the data pipeline to populate this module."
                  : "No validated records have been ingested into this module yet."
              }
              action={
                canInput ? (
                  <PillButton size="sm" onClick={openAddModal}>
                    <Plus className="size-3.5" /> Add record
                  </PillButton>
                ) : undefined
              }
            />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                  {mod.schema.map((f) => (
                    <th
                      key={f.key}
                      className={`px-3 py-3 font-semibold first:pl-6 last:pr-6 ${
                        f.type === "number" ? "text-right" : ""
                      }`}
                    >
                      {f.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-border-soft">
                {latestRows.map((row) => (
                  <tr key={row.id} className="hover:bg-background/40">
                    {mod.schema.map((f) => {
                      const val = row[f.key]
                      return (
                        <td
                          key={f.key}
                          className={`px-3 py-3 first:pl-6 last:pr-6 ${
                            f.type === "number"
                              ? "text-right font-mono tabular-nums"
                              : "text-foreground-2"
                          }`}
                        >
                          {f.type === "date"
                            ? dateShort(val)
                            : f.type === "number"
                              ? fmtInt(val as number)
                              : String(val ?? "—")}
                        </td>
                      )
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      {/* Add Record Modal */}
      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title={`Add record · ${mod.name}`}
        subtitle="Validated against active module rules before saving to the central database."
      >
        <form onSubmit={handleAddSubmit} className="space-y-4">
          {formErrors.length > 0 && (
            <div className="rounded-xl border border-danger/40 bg-danger-soft p-3 text-xs text-danger-text">
              <ul className="list-disc space-y-1 pl-4">
                {formErrors.map((err, i) => (
                  <li key={i}>{err}</li>
                ))}
              </ul>
            </div>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {mod.schema.map((f) => (
              <label key={f.key} className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  {f.label}
                  {f.required ? " *" : ""}
                </span>
                {f.type === "enum" && f.options ? (
                  <select
                    value={formValues[f.key] ?? ""}
                    onChange={(e) =>
                      setFormValues((prev) => ({
                        ...prev,
                        [f.key]: e.target.value,
                      }))
                    }
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  >
                    {f.options.map((opt) => (
                      <option key={opt} value={opt}>
                        {opt}
                      </option>
                    ))}
                  </select>
                ) : (
                  <input
                    type={
                      f.type === "number"
                        ? "number"
                        : f.type === "date"
                          ? "date"
                          : f.type === "email"
                            ? "email"
                            : "text"
                    }
                    value={formValues[f.key] ?? ""}
                    onChange={(e) =>
                      setFormValues((prev) => ({
                        ...prev,
                        [f.key]: e.target.value,
                      }))
                    }
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  />
                )}
              </label>
            ))}
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <PillButton
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => setAddOpen(false)}
            >
              Cancel
            </PillButton>
            <PillButton type="submit" size="sm">
              Save record
            </PillButton>
          </div>
        </form>
      </Modal>

      {/* IMS Stock Movement Modal */}
      {isIms && (
        <Modal
          open={movOpen}
          onClose={() => setMovOpen(false)}
          title="Record stock movement"
          subtitle="Updates stock on hand and appends an entry to the movement ledger."
        >
          <form onSubmit={handleMovSubmit} className="space-y-4">
            {movError && (
              <p className="rounded-xl border border-danger/40 bg-danger-soft px-3 py-2 text-xs text-danger-text">
                {movError}
              </p>
            )}

            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                Stock line
              </span>
              <select
                value={movRecordId}
                onChange={(e) => setMovRecordId(e.target.value)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
              >
                {mod.records.map((r) => (
                  <option key={r.id} value={r.id}>
                    {String(r.sku)} — {String(r.itemName)} ({String(r.warehouse)} ·{" "}
                    {fmtInt(r.qty as number)} on hand)
                  </option>
                ))}
              </select>
            </label>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Movement type
                </span>
                <select
                  value={movType}
                  onChange={(e) => setMovType(e.target.value as MovementType)}
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                >
                  <option value="receive">Receive (+)</option>
                  <option value="issue">Issue (-)</option>
                  <option value="adjust">Adjust (set exact)</option>
                  <option value="transfer">Transfer warehouse</option>
                </select>
              </label>

              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Quantity
                </span>
                <input
                  type="number"
                  min={1}
                  value={movQty}
                  onChange={(e) => setMovQty(e.target.value)}
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                />
              </label>
            </div>

            {movType === "transfer" && (
              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Destination warehouse
                </span>
                <select
                  value={movTargetWh}
                  onChange={(e) => setMovTargetWh(e.target.value)}
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                >
                  {WAREHOUSES.map((w) => (
                    <option key={w} value={w}>
                      {w}
                    </option>
                  ))}
                </select>
              </label>
            )}

            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                Reference number *
              </span>
              <input
                type="text"
                required
                placeholder="e.g. RR-2026-001 or SO-1004"
                value={movRef}
                onChange={(e) => setMovRef(e.target.value)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 font-mono text-sm text-foreground"
              />
            </label>

            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">Note</span>
              <input
                type="text"
                placeholder="Optional reason or remarks"
                value={movNote}
                onChange={(e) => setMovNote(e.target.value)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
              />
            </label>

            <div className="flex justify-end gap-2 pt-2">
              <PillButton
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => setMovOpen(false)}
              >
                Cancel
              </PillButton>
              <PillButton type="submit" size="sm">
                Record movement
              </PillButton>
            </div>
          </form>
        </Modal>
      )}
    </div>
  )
}
