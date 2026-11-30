"use client"

import * as React from "react"
import Link from "next/link"
import {
  AlertTriangle,
  ArrowRight,
  Ban,
  Boxes,
  Check,
  Eye,
  Plus,
  RefreshCw,
} from "lucide-react"
import { ADAPTERS, SCHEMA_PRESETS } from "@/lib/workspace/seed"
import { useWorkspace } from "@/lib/workspace/store"
import { dateFull, fmtInt, relTime, stamp } from "@/lib/workspace/format"
import { buildRulesForSchema } from "@/lib/workspace/validation"
import type { AdapterType, FieldType, SchemaField } from "@/lib/workspace/types"
import {
  Badge,
  EmptyState,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { cn } from "@/lib/utils"

type FilterKind = "all" | "active" | "disabled" | "native" | "external"

const FILTERS: Array<{ id: FilterKind; label: string }> = [
  { id: "all", label: "All modules" },
  { id: "active", label: "Active" },
  { id: "disabled", label: "Deactivated" },
  { id: "native", label: "Native" },
  { id: "external", label: "External" },
]

function slugify(value: string): string {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
}

export default function RegistryPage() {
  const {
    state,
    can,
    registerModule,
    setModuleStatus,
    setSourceState,
  } = useWorkspace()

  const canManage = can("manageModules")
  const [filter, setFilter] = React.useState<FilterKind>("all")

  // Wizard state
  const [wizardOpen, setWizardOpen] = React.useState(false)
  const [step, setStep] = React.useState<1 | 2 | 3>(1)
  const [name, setName] = React.useState("")
  const [key, setKey] = React.useState("")
  const [keyEdited, setKeyEdited] = React.useState(false)
  const [owner, setOwner] = React.useState("Operations")
  const [description, setDescription] = React.useState("")
  const [kind, setKind] = React.useState<"native" | "external">("native")
  const [adapterType, setAdapterType] = React.useState<AdapterType>("file")
  const [syncMode, setSyncMode] = React.useState<"realtime" | "batch">("batch")
  const [interval, setInterval] = React.useState("Every 15 min")
  const [connection, setConnection] = React.useState<Record<string, string>>({})
  const [presetId, setPresetId] = React.useState<string>("assets")
  const [schema, setSchema] = React.useState<SchemaField[]>(
    SCHEMA_PRESETS.assets.fields
  )
  const [mapping, setMapping] = React.useState<Record<string, string>>({})
  const [wizardError, setWizardError] = React.useState("")

  const filtered = state.modules.filter((m) => {
    if (filter === "active") return m.status === "active"
    if (filter === "disabled") return m.status !== "active"
    if (filter === "native") return m.kind === "native"
    if (filter === "external") return m.kind === "external"
    return true
  })

  function openWizard() {
    setStep(1)
    setName("")
    setKey("")
    setKeyEdited(false)
    setOwner("Operations")
    setDescription("")
    setKind("native")
    setAdapterType("file")
    setSyncMode("batch")
    setInterval("Every 15 min")
    setConnection({})
    setPresetId("assets")
    setSchema(SCHEMA_PRESETS.assets.fields.map((f) => ({ ...f })))
    setMapping({})
    setWizardError("")
    setWizardOpen(true)
  }

  function applyPreset(id: string) {
    setPresetId(id)
    if (id === "blank") {
      setSchema([
        { key: "recordId", label: "Record ID", type: "text", required: true },
        { key: "title", label: "Title", type: "text", required: true },
        { key: "updatedAt", label: "Updated at", type: "date", required: true },
      ])
    } else if (SCHEMA_PRESETS[id]) {
      setSchema(SCHEMA_PRESETS[id].fields.map((f) => ({ ...f })))
    }
  }

  function handleNextStep() {
    setWizardError("")
    if (step === 1) {
      if (!name.trim() || !key.trim()) {
        setWizardError("Module name and route key are required.")
        return
      }
      if (state.modules.some((m) => m.key === key.trim())) {
        setWizardError(`Module key "${key.trim()}" is already registered.`)
        return
      }
      setStep(2)
      return
    }
    if (step === 2) {
      if (!schema.length || schema.some((f) => !f.key.trim() || !f.label.trim())) {
        setWizardError("Every schema field needs a key and label.")
        return
      }
      setStep(3)
    }
  }

  function handleFinishWizard() {
    const finalAdapter: AdapterType = kind === "native" ? "native" : adapterType
    registerModule({
      name: name.trim(),
      key: key.trim(),
      kind,
      owner: owner.trim() || "Operations",
      description:
        description.trim() ||
        `${name.trim()} workspace module registered via the Integration Hub.`,
      adapterType: finalAdapter,
      syncMode: kind === "native" ? "realtime" : syncMode,
      interval: kind === "native" ? "On save" : interval,
      connection: kind === "native" ? {} : connection,
      mapping: kind === "native" ? {} : mapping,
      schema,
      rules: buildRulesForSchema(schema),
    })
    setWizardOpen(false)
  }

  const generatedRules = React.useMemo(
    () => buildRulesForSchema(schema),
    [schema]
  )

  return (
    <div className="space-y-8">
      {/* Filter Rail & Register CTA */}
      <Panel>
        <div className="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
          <div className="flex flex-wrap items-center gap-2">
            {FILTERS.map((f) => {
              const active = filter === f.id
              return (
                <button
                  key={f.id}
                  type="button"
                  onClick={() => setFilter(f.id)}
                  aria-pressed={active}
                  className={cn(
                    "h-9 rounded-lg border px-3.5 text-xs font-medium transition-colors",
                    active
                      ? "border-signal bg-signal-soft text-signal"
                      : "border-border-soft bg-background text-foreground-2 hover:border-border"
                  )}
                >
                  {f.label}
                </button>
              )
            })}
          </div>

          {canManage && (
            <PillButton size="sm" onClick={openWizard}>
              <Plus className="size-3.5" /> Register module
            </PillButton>
          )}
        </div>
      </Panel>

      {/* Module Cards */}
      {filtered.length === 0 ? (
        <Panel>
          <div className="p-6">
            <EmptyState
              icon={<Boxes className="size-5" />}
              title="No modules match this filter"
              description="Switch filters or register a new module to connect another system."
            />
          </div>
        </Panel>
      ) : (
        <div className="space-y-6">
          {filtered.map((mod) => {
            const isActive = mod.status === "active"
            const isDown = mod.source.state === "down"
            const connEntries = Object.entries(mod.adapter.connection)
            const mapEntries = Object.entries(mod.adapter.mapping)

            return (
              <Panel key={mod.id}>
                <PanelHeader
                  title={mod.name}
                  subtitle={mod.description}
                  actions={
                    <div className="flex flex-wrap items-center gap-2">
                      <Badge variant={mod.kind === "native" ? "native" : "external"}>
                        {mod.kind === "native" ? "Native" : "External"}
                      </Badge>
                      <StatusChip
                        label={isActive ? "Active" : "Deactivated"}
                        tone={isActive ? "ok" : "neutral"}
                        dot
                      />
                      {isDown && <StatusChip label="Source down" tone="warn" dot />}
                    </div>
                  }
                />

                <div className="grid grid-cols-1 gap-8 p-6 lg:grid-cols-2">
                  <dl className="divide-y divide-border-soft text-xs">
                    <div className="flex justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                      <dt className="text-muted-foreground">Route key</dt>
                      <dd className="font-mono text-foreground">/module/{mod.key}</dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2.5">
                      <dt className="text-muted-foreground">Owner</dt>
                      <dd className="text-foreground-2">{mod.owner}</dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2.5">
                      <dt className="text-muted-foreground">Adapter</dt>
                      <dd className="text-foreground-2">
                        {ADAPTERS[mod.adapter.type]?.label ?? mod.adapter.type} ·{" "}
                        {mod.adapter.syncMode}
                      </dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2.5">
                      <dt className="text-muted-foreground">Records</dt>
                      <dd className="font-mono text-foreground tabular-nums">
                        {fmtInt(mod.records.length)}
                      </dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2.5">
                      <dt className="text-muted-foreground">Last synced</dt>
                      <dd className="text-foreground-2">
                        {mod.source.lastSyncedAt
                          ? `${stamp(mod.source.lastSyncedAt)} (${relTime(mod.source.lastSyncedAt)})`
                          : "Awaiting first sync"}
                      </dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2.5 last:pb-0">
                      <dt className="text-muted-foreground">Registered</dt>
                      <dd className="text-foreground-2">{dateFull(mod.createdAt)}</dd>
                    </div>
                  </dl>

                  <div className="flex flex-col justify-between gap-5">
                    <div className="rounded-lg border border-border-soft bg-background/60 p-4 text-xs">
                      <p className="mb-2.5 font-mono text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                        Connection & field mapping
                      </p>
                      {connEntries.length === 0 && mapEntries.length === 0 ? (
                        <p className="leading-relaxed text-muted-foreground">
                          Native module — records are entered directly inside the workspace.
                        </p>
                      ) : (
                        <div className="space-y-2">
                          {connEntries.map(([k, v]) => (
                            <div key={k} className="flex justify-between gap-3">
                              <span className="text-muted-foreground">{k}</span>
                              <span className="font-mono text-foreground-2">{v}</span>
                            </div>
                          ))}
                          {mapEntries.length > 0 && (
                            <div className="mt-2.5 border-t border-border-soft pt-2.5">
                              {mapEntries.slice(0, 4).map(([dest, src]) => (
                                <div key={dest} className="flex items-center justify-between gap-3 py-0.5">
                                  <span className="font-mono text-muted-foreground">{src}</span>
                                  <span className="inline-flex items-center gap-1 font-mono text-signal">
                                    <ArrowRight className="size-3" /> {dest}
                                  </span>
                                </div>
                              ))}
                            </div>
                          )}
                        </div>
                      )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                      <Link href={`/module/${mod.id}`}>
                        <PillButton variant="secondary" size="sm">
                          <Eye className="size-3.5" /> Open dashboard
                        </PillButton>
                      </Link>
                      {canManage && (
                        <>
                          {isActive ? (
                            <PillButton
                              variant="ghost"
                              size="sm"
                              onClick={() => setModuleStatus(mod.id, "disabled")}
                            >
                              <Ban className="size-3.5" /> Deactivate
                            </PillButton>
                          ) : (
                            <PillButton
                              variant="primary"
                              size="sm"
                              onClick={() => setModuleStatus(mod.id, "active")}
                            >
                              <Check className="size-3.5" /> Activate
                            </PillButton>
                          )}

                          {mod.kind === "external" && (
                            <PillButton
                              variant="outline"
                              size="sm"
                              onClick={() =>
                                setSourceState(mod.id, isDown ? "up" : "down")
                              }
                            >
                              {isDown ? (
                                <>
                                  <RefreshCw className="size-3.5" /> Mark reachable
                                </>
                              ) : (
                                <>
                                  <AlertTriangle className="size-3.5" /> Simulate outage
                                </>
                              )}
                            </PillButton>
                          )}
                        </>
                      )}
                    </div>
                  </div>
                </div>

                <div className="flex items-center justify-between border-t border-border-soft bg-background/40 px-6 py-3 text-xs text-muted-foreground">
                  <span>
                    {mod.schema.length} schema fields · {mod.rules.length} validation rules
                  </span>
                  <span className="font-mono">v{mod.version}</span>
                </div>
              </Panel>
            )
          })}
        </div>
      )}

      {/* 3-Step Registration Wizard Modal */}
      <Modal
        open={wizardOpen}
        onClose={() => setWizardOpen(false)}
        title="Register module"
        subtitle={`Step ${step} of 3 · ${
          step === 1
            ? "Name & adapter connection"
            : step === 2
              ? "Schema & field mapping"
              : "Review & activate"
        }`}
        maxWidth="max-w-2xl"
        footer={
          <>
            {step > 1 && (
              <PillButton
                variant="ghost"
                size="sm"
                onClick={() => setStep((s) => (s === 3 ? 2 : 1))}
              >
                Back
              </PillButton>
            )}
            <PillButton
              variant="secondary"
              size="sm"
              onClick={() => setWizardOpen(false)}
            >
              Cancel
            </PillButton>
            {step < 3 ? (
              <PillButton size="sm" onClick={handleNextStep}>
                Continue
              </PillButton>
            ) : (
              <PillButton size="sm" onClick={handleFinishWizard}>
                Register & activate
              </PillButton>
            )}
          </>
        }
      >
        <div className="space-y-4">
          {/* Stepper indicator */}
          <div className="grid grid-cols-3 gap-2">
            {[
              { n: 1, label: "1. Connection" },
              { n: 2, label: "2. Schema" },
              { n: 3, label: "3. Review" },
            ].map((item) => (
              <div
                key={item.n}
                className={cn(
                  "rounded-lg border px-3 py-2 text-center text-xs font-medium",
                  step === item.n
                    ? "border-signal bg-signal-soft text-signal"
                    : step > item.n
                      ? "border-success/30 bg-success-soft text-success-text"
                      : "border-border-soft bg-background text-muted-foreground"
                )}
              >
                {item.label}
              </div>
            ))}
          </div>

          {wizardError && (
            <p className="rounded-xl border border-danger/40 bg-danger-soft px-3 py-2 text-xs text-danger-text">
              {wizardError}
            </p>
          )}

          {step === 1 && (
            <div className="space-y-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label className="block space-y-1.5">
                  <span className="text-xs font-medium text-foreground-2">
                    Module name
                  </span>
                  <input
                    type="text"
                    placeholder="e.g. Fleet Assets"
                    value={name}
                    onChange={(e) => {
                      const val = e.target.value
                      setName(val)
                      if (!keyEdited) setKey(slugify(val))
                    }}
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  />
                </label>

                <label className="block space-y-1.5">
                  <span className="text-xs font-medium text-foreground-2">
                    Route key
                  </span>
                  <input
                    type="text"
                    placeholder="fleet-assets"
                    value={key}
                    onChange={(e) => {
                      setKeyEdited(true)
                      setKey(slugify(e.target.value))
                    }}
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 font-mono text-sm text-foreground"
                  />
                </label>
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label className="block space-y-1.5">
                  <span className="text-xs font-medium text-foreground-2">
                    Owning team
                  </span>
                  <input
                    type="text"
                    value={owner}
                    onChange={(e) => setOwner(e.target.value)}
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  />
                </label>

                <label className="block space-y-1.5">
                  <span className="text-xs font-medium text-foreground-2">
                    Module mode
                  </span>
                  <select
                    value={kind}
                    onChange={(e) =>
                      setKind(e.target.value as "native" | "external")
                    }
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  >
                    <option value="native">Native (enter records in iFixz Workspace)</option>
                    <option value="external">External (connect existing source)</option>
                  </select>
                </label>
              </div>

              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Description
                </span>
                <input
                  type="text"
                  placeholder="Short summary of what this module tracks"
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                />
              </label>

              {kind === "external" && (
                <div className="space-y-3 rounded-xl border border-border-soft bg-background p-4">
                  <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <label className="block space-y-1.5">
                      <span className="text-xs font-medium text-foreground-2">
                        Adapter
                      </span>
                      <select
                        value={adapterType}
                        onChange={(e) =>
                          setAdapterType(e.target.value as AdapterType)
                        }
                        className="w-full rounded-xl border border-border bg-card px-3 py-2 text-xs text-foreground"
                      >
                        {(["file", "database", "api", "webhook"] as AdapterType[]).map(
                          (id) => (
                            <option key={id} value={id}>
                              {ADAPTERS[id].label}
                            </option>
                          )
                        )}
                      </select>
                    </label>

                    <label className="block space-y-1.5">
                      <span className="text-xs font-medium text-foreground-2">
                        Sync mode
                      </span>
                      <select
                        value={syncMode}
                        onChange={(e) =>
                          setSyncMode(e.target.value as "realtime" | "batch")
                        }
                        className="w-full rounded-xl border border-border bg-card px-3 py-2 text-xs text-foreground"
                      >
                        <option value="batch">Scheduled batch</option>
                        <option value="realtime">Real-time</option>
                      </select>
                    </label>

                    {syncMode === "batch" && (
                      <label className="block space-y-1.5">
                        <span className="text-xs font-medium text-foreground-2">
                          Interval
                        </span>
                        <input
                          type="text"
                          value={interval}
                          onChange={(e) => setInterval(e.target.value)}
                          className="w-full rounded-xl border border-border bg-card px-3 py-2 text-xs text-foreground"
                        />
                      </label>
                    )}
                  </div>

                  <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {ADAPTERS[adapterType].fields.map((field) => (
                      <label key={field.key} className="block space-y-1">
                        <span className="text-[11px] font-medium text-muted-foreground">
                          {field.label}
                        </span>
                        {field.type === "select" ? (
                          <select
                            value={connection[field.key] ?? field.options?.[0] ?? ""}
                            onChange={(e) =>
                              setConnection((prev) => ({
                                ...prev,
                                [field.key]: e.target.value,
                              }))
                            }
                            className="w-full rounded-xl border border-border bg-card px-3 py-2 text-xs text-foreground"
                          >
                            {field.options?.map((opt) => (
                              <option key={opt} value={opt}>
                                {opt}
                              </option>
                            ))}
                          </select>
                        ) : (
                          <input
                            type="text"
                            placeholder={field.placeholder}
                            value={connection[field.key] ?? ""}
                            onChange={(e) =>
                              setConnection((prev) => ({
                                ...prev,
                                [field.key]: e.target.value,
                              }))
                            }
                            className="w-full rounded-xl border border-border bg-card px-3 py-2 text-xs text-foreground"
                          />
                        )}
                      </label>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )}

          {step === 2 && (
            <div className="space-y-4">
              <div className="flex flex-wrap items-center gap-2">
                {Object.values(SCHEMA_PRESETS).map((preset) => (
                  <button
                    key={preset.id}
                    type="button"
                    onClick={() => applyPreset(preset.id)}
                    className={cn(
                      "rounded-full border px-3 py-1.5 text-xs font-medium transition-colors",
                      presetId === preset.id
                        ? "border-signal bg-signal-soft text-signal"
                        : "border-border-soft bg-background text-foreground-2 hover:border-border"
                    )}
                  >
                    {preset.label}
                  </button>
                ))}
                <button
                  type="button"
                  onClick={() => applyPreset("blank")}
                  className={cn(
                    "rounded-full border px-3 py-1.5 text-xs font-medium transition-colors",
                    presetId === "blank"
                      ? "border-signal bg-signal-soft text-signal"
                      : "border-border-soft bg-background text-foreground-2 hover:border-border"
                  )}
                >
                  Start blank
                </button>
              </div>

              <div className="space-y-2">
                {schema.map((field, idx) => (
                  <div
                    key={idx}
                    className="grid grid-cols-1 gap-2 rounded-xl border border-border-soft bg-background p-3 sm:grid-cols-[1fr_1fr_110px_auto]"
                  >
                    <input
                      type="text"
                      placeholder="Label"
                      value={field.label}
                      onChange={(e) => {
                        const val = e.target.value
                        setSchema((prev) =>
                          prev.map((f, i) =>
                            i === idx ? { ...f, label: val } : f
                          )
                        )
                      }}
                      className="rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs text-foreground"
                    />
                    <input
                      type="text"
                      placeholder="fieldKey"
                      value={field.key}
                      onChange={(e) => {
                        const val = e.target.value
                        setSchema((prev) =>
                          prev.map((f, i) => (i === idx ? { ...f, key: val } : f))
                        )
                      }}
                      className="rounded-lg border border-border bg-card px-2.5 py-1.5 font-mono text-xs text-foreground"
                    />
                    <select
                      value={field.type}
                      onChange={(e) => {
                        const val = e.target.value as FieldType
                        setSchema((prev) =>
                          prev.map((f, i) =>
                            i === idx ? { ...f, type: val } : f
                          )
                        )
                      }}
                      className="rounded-lg border border-border bg-card px-2 py-1.5 text-xs text-foreground"
                    >
                      <option value="text">Text</option>
                      <option value="number">Number</option>
                      <option value="date">Date</option>
                      <option value="email">Email</option>
                      <option value="enum">Enum</option>
                    </select>
                    {kind === "external" ? (
                      <input
                        type="text"
                        placeholder="Source column"
                        value={mapping[field.key] ?? ""}
                        onChange={(e) =>
                          setMapping((prev) => ({
                            ...prev,
                            [field.key]: e.target.value,
                          }))
                        }
                        className="rounded-lg border border-border bg-card px-2.5 py-1.5 font-mono text-xs text-foreground"
                      />
                    ) : (
                      <button
                        type="button"
                        disabled={schema.length <= 1}
                        onClick={() =>
                          setSchema((prev) => prev.filter((_, i) => i !== idx))
                        }
                        className="px-2 text-xs text-muted-foreground hover:text-danger-text disabled:opacity-40"
                      >
                        Remove
                      </button>
                    )}
                  </div>
                ))}
              </div>

              <PillButton
                type="button"
                variant="outline"
                size="sm"
                onClick={() =>
                  setSchema((prev) => [
                    ...prev,
                    {
                      key: `field_${prev.length + 1}`,
                      label: `Field ${prev.length + 1}`,
                      type: "text",
                      required: false,
                    },
                  ])
                }
              >
                <Plus className="size-3.5" /> Add field
              </PillButton>
            </div>
          )}

          {step === 3 && (
            <div className="space-y-4">
              <div className="rounded-xl border border-border-soft bg-background p-4 text-xs">
                <p className="font-semibold text-foreground">{name}</p>
                <p className="mt-1 text-muted-foreground">
                  Route: <span className="font-mono">/module/{key}</span> · Owner:{" "}
                  {owner} · {schema.length} fields
                </p>
              </div>
              <div className="rounded-xl border border-border-soft bg-background p-4">
                <p className="mb-2 text-xs font-semibold text-foreground">
                  Generated validation rules ({generatedRules.length})
                </p>
                <ul className="space-y-1.5 text-xs text-foreground-2">
                  {generatedRules.map((r) => (
                    <li key={r.id} className="flex items-center gap-2">
                      <span className="rounded bg-signal-soft px-1.5 py-0.5 font-mono text-[10px] text-signal">
                        {r.type}
                      </span>
                      <span>{r.label}</span>
                    </li>
                  ))}
                </ul>
              </div>
            </div>
          )}
        </div>
      </Modal>
    </div>
  )
}
