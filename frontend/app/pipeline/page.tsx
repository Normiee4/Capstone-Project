"use client"

import * as React from "react"
import Link from "next/link"
import {
  Play,
  Plus,
  Trash2,
  RotateCcw,
  Lock,
  CheckCircle2,
  AlertCircle,
  GitBranch,
} from "lucide-react"
import { useWorkspace } from "@/lib/workspace/store"
import { fmtInt, relTime } from "@/lib/workspace/format"
import type { RuleType } from "@/lib/workspace/types"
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

export default function PipelinePage() {
  const {
    state,
    activeModules,
    can,
    toggleRule,
    addRule,
    removeRule,
    runPipeline,
    retryRejected,
    discardRejected,
  } = useWorkspace()

  const [selectedId, setSelectedId] = React.useState<string>(
    activeModules[0]?.id ?? state.modules[0]?.id ?? "ims"
  )
  const [ruleModalOpen, setRuleModalOpen] = React.useState(false)
  const [newField, setNewField] = React.useState("")
  const [newType, setNewType] = React.useState<RuleType>("required")
  const [newLabel, setNewLabel] = React.useState("")
  const [newMin, setNewMin] = React.useState("0")

  const currentMod =
    activeModules.find((m) => m.id === selectedId) ??
    activeModules[0] ??
    state.modules[0]

  const canEdit = can("editRules")
  const effectiveField = newField || currentMod?.schema[0]?.key || ""

  if (!currentMod) {
    return (
      <Panel>
        <div className="p-6">
          <EmptyState
            icon={<GitBranch className="size-5" />}
            title="No modules available"
            description="Register or activate a module in the Module Registry to configure pipeline rules."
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

  const ruleFailures: Record<string, number> = {}
  for (const r of state.rejected) {
    for (const reason of r.reasons) {
      ruleFailures[reason.ruleId] = (ruleFailures[reason.ruleId] ?? 0) + 1
    }
  }

  function handleCreateRule(e: React.FormEvent) {
    e.preventDefault()
    if (!currentMod || !effectiveField || !newLabel.trim()) return
    addRule(currentMod.id, {
      field: effectiveField,
      type: newType,
      label: newLabel.trim(),
      params: newType === "numeric" ? { min: Number(newMin) || 0 } : {},
    })
    setNewLabel("")
    setRuleModalOpen(false)
  }

  return (
    <div className="space-y-8">
      {/* Module Selector & Run Controls */}
      <Panel>
        <div className="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
          <div className="flex flex-wrap items-center gap-2">
            {activeModules.map((mod) => {
              const rejCount = state.rejected.filter((r) => r.moduleId === mod.id).length
              const selected = mod.id === currentMod.id
              return (
                <button
                  key={mod.id}
                  type="button"
                  onClick={() => {
                    setSelectedId(mod.id)
                    setNewField(mod.schema[0]?.key ?? "")
                  }}
                  aria-pressed={selected}
                  className={cn(
                    "inline-flex h-9 items-center gap-2 rounded-lg border px-3.5 text-xs font-medium transition-colors",
                    selected
                      ? "border-signal bg-signal-soft text-signal"
                      : "border-border-soft bg-background text-foreground-2 hover:border-border"
                  )}
                >
                  <span>{mod.name}</span>
                  {rejCount > 0 && (
                    <span className="rounded-full bg-danger-soft px-1.5 py-0.5 font-mono text-[10px] font-bold text-danger-text">
                      {rejCount}
                    </span>
                  )}
                </button>
              )
            })}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <PillButton
              variant="secondary"
              size="sm"
              onClick={() => runPipeline(currentMod.id, "bulk")}
            >
              <Play className="size-3.5" /> Simulate bulk batch
            </PillButton>
            <PillButton
              variant="primary"
              size="sm"
              onClick={() => runPipeline(currentMod.id, "sync")}
            >
              <Play className="size-3.5" /> Run sync
            </PillButton>
          </div>
        </div>
      </Panel>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_1fr]">
        {/* Validation Rules */}
        <Panel>
          <PanelHeader
            title="Validation rules"
            subtitle={`${currentMod.name} · evaluated in order before records enter the central database`}
            actions={
              canEdit ? (
                <PillButton
                  variant="outline"
                  size="sm"
                  onClick={() => setRuleModalOpen(true)}
                >
                  <Plus className="size-3.5" /> Add rule
                </PillButton>
              ) : (
                <Badge variant="neutral">
                  <Lock className="size-3" /> Admin only
                </Badge>
              )
            }
          />
          <div className="divide-y divide-border-soft px-6">
            {currentMod.rules.length === 0 ? (
              <EmptyState
                compact
                icon={<GitBranch className="size-5" />}
                title="No rules configured"
                description="Without validation rules, every inbound record is accepted into the central database."
              />
            ) : (
              currentMod.rules.map((rule) => {
                const hits = ruleFailures[rule.id] ?? 0
                return (
                  <div
                    key={rule.id}
                    className={cn(
                      "flex items-center justify-between gap-4 py-4",
                      !rule.enabled && "opacity-55"
                    )}
                  >
                    <div className="min-w-0 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded-md border border-border-soft bg-background px-2 py-0.5 font-mono text-[10px] font-bold uppercase text-signal">
                          {rule.type}
                        </span>
                        <span className="text-sm font-medium text-foreground">
                          {rule.label}
                        </span>
                      </div>
                      <p className="font-mono text-[11px] text-muted-foreground">
                        field: {rule.field} ·{" "}
                        {hits > 0
                          ? `${hits} rejected record${hits === 1 ? "" : "s"}`
                          : "no recent failures"}
                      </p>
                    </div>

                    <div className="flex shrink-0 items-center gap-3">
                      {canEdit ? (
                        <>
                          <label className="relative inline-flex cursor-pointer items-center">
                            <input
                              type="checkbox"
                              checked={rule.enabled}
                              onChange={(e) =>
                                toggleRule(currentMod.id, rule.id, e.target.checked)
                              }
                              aria-label={`${rule.enabled ? "Disable" : "Enable"} ${rule.label}`}
                              className="peer sr-only"
                            />
                            <span className="h-5 w-9 rounded-full border border-border bg-background transition-colors peer-checked:border-signal peer-checked:bg-signal" />
                            <span className="pointer-events-none absolute left-0.5 size-4 rounded-full bg-white transition-transform peer-checked:translate-x-4" />
                          </label>
                          <button
                            type="button"
                            onClick={() => removeRule(currentMod.id, rule.id)}
                            aria-label={`Remove rule ${rule.label}`}
                            className="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-danger-soft hover:text-danger-text"
                          >
                            <Trash2 className="size-3.5" />
                          </button>
                        </>
                      ) : (
                        <StatusChip
                          label={rule.enabled ? "Enabled" : "Disabled"}
                          tone={rule.enabled ? "ok" : "neutral"}
                        />
                      )}
                    </div>
                  </div>
                )
              })
            )}
          </div>
        </Panel>

        {/* Run History */}
        <Panel>
          <PanelHeader
            title="Pipeline run history"
            subtitle="Recent ingestion batches with pass/reject counts"
          />
          {state.runs.length === 0 ? (
            <div className="p-6">
              <EmptyState
                compact
                icon={<Play className="size-5" />}
                title="No pipeline runs yet"
                description="Use Run sync or Simulate bulk batch above to test validation rules and record throughput."
              />
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead>
                  <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                    <th className="py-3 pl-6 pr-3 font-semibold">Run</th>
                    <th className="px-3 py-3 font-semibold">Module</th>
                    <th className="px-3 py-3 text-right font-semibold">Passed</th>
                    <th className="px-3 py-3 text-right font-semibold">Rejected</th>
                    <th className="py-3 pl-3 pr-6 text-right font-semibold">When</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border-soft">
                  {state.runs.slice(0, 10).map((run) => {
                    const mod = state.modules.find((m) => m.id === run.moduleId)
                    return (
                      <tr key={run.id} className="hover:bg-background/40">
                        <td className="py-3.5 pl-6 pr-3 font-mono font-semibold text-foreground">
                          {run.id}
                        </td>
                        <td className="px-3 py-3.5 text-foreground-2">
                          {mod?.name ?? run.moduleId}
                        </td>
                        <td className="px-3 py-3.5 text-right font-mono text-success-text tabular-nums">
                          {fmtInt(run.passed)}
                        </td>
                        <td className="px-3 py-3.5 text-right font-mono text-danger-text tabular-nums">
                          {fmtInt(run.rejected)}
                        </td>
                        <td className="py-3.5 pl-3 pr-6 text-right font-mono text-muted-foreground">
                          {relTime(run.at)}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </Panel>
      </div>

      {/* Rejected Records Queue */}
      <Panel>
        <PanelHeader
          title="Rejected records triage"
          subtitle="Records blocked by validation rules — retry after adjusting rules or discard"
          actions={
            state.rejected.length > 0 ? (
              <StatusChip
                label={`${state.rejected.length} waiting`}
                tone="danger"
                dot
              />
            ) : (
              <StatusChip label="Queue empty" tone="ok" dot />
            )
          }
        />
        {state.rejected.length === 0 ? (
          <div className="p-6">
            <EmptyState
              compact
              icon={<CheckCircle2 className="size-5 text-success-text" />}
              title="No rejected records"
              description="Any inbound record that violates an enabled validation rule will be quarantined here with the exact failing rule."
            />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                  <th className="py-3 pl-6 pr-3 font-semibold">ID</th>
                  <th className="px-3 py-3 font-semibold">Module</th>
                  <th className="px-3 py-3 font-semibold">Failing rules</th>
                  <th className="px-3 py-3 font-semibold">Payload preview</th>
                  <th className="py-3 pl-3 pr-6 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border-soft">
                {state.rejected.map((row) => {
                  const mod = state.modules.find((m) => m.id === row.moduleId)
                  return (
                    <tr key={row.id} className="hover:bg-background/40">
                      <td className="py-3.5 pl-6 pr-3 font-mono font-semibold text-foreground">
                        {row.id}
                      </td>
                      <td className="px-3 py-3.5">
                        <span className="font-medium text-foreground-2">
                          {mod?.name ?? row.moduleId}
                        </span>
                        <span className="block text-[11px] text-muted-foreground">
                          {row.source} · {relTime(row.receivedAt)}
                        </span>
                      </td>
                      <td className="px-3 py-3.5">
                        <div className="space-y-1">
                          {row.reasons.map((reason, idx) => (
                            <div
                              key={`${reason.ruleId}-${idx}`}
                              className="flex items-center gap-1.5 text-danger-text"
                            >
                              <AlertCircle className="size-3.5 shrink-0" />
                              <span>
                                {reason.message}{" "}
                                <span className="font-mono text-[11px] opacity-80">
                                  ({reason.value})
                                </span>
                              </span>
                            </div>
                          ))}
                        </div>
                      </td>
                      <td className="px-3 py-3.5 font-mono text-[11px] text-muted-foreground">
                        {Object.entries(row.payload)
                          .filter(([k]) => !k.startsWith("_"))
                          .slice(0, 3)
                          .map(([k, v]) => `${k}: ${String(v ?? "")}`)
                          .join(" · ")}
                      </td>
                      <td className="py-3.5 pl-3 pr-6 text-right">
                        <div className="inline-flex items-center gap-2">
                          <PillButton
                            variant="secondary"
                            size="sm"
                            onClick={() => retryRejected(row.id)}
                          >
                            <RotateCcw className="size-3" /> Retry
                          </PillButton>
                          <button
                            type="button"
                            onClick={() => discardRejected(row.id)}
                            className="px-2 py-1 text-xs font-medium text-muted-foreground hover:text-danger-text"
                          >
                            Discard
                          </button>
                        </div>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      {/* Add Rule Modal */}
      <Modal
        open={ruleModalOpen}
        onClose={() => setRuleModalOpen(false)}
        title={`Add validation rule · ${currentMod.name}`}
        subtitle="New rules apply immediately to future pipeline runs and retries."
      >
        <form id="add-rule-form" onSubmit={handleCreateRule} className="space-y-4">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">Target field</span>
              <select
                value={effectiveField}
                onChange={(e) => setNewField(e.target.value)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
              >
                {currentMod.schema.map((f) => (
                  <option key={f.key} value={f.key}>
                    {f.label} ({f.key})
                  </option>
                ))}
              </select>
            </label>

            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">Rule type</span>
              <select
                value={newType}
                onChange={(e) => setNewType(e.target.value as RuleType)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
              >
                <option value="required">Required</option>
                <option value="numeric">Numeric minimum</option>
                <option value="duplicate">Unique / no duplicates</option>
                <option value="format">Date or email format</option>
              </select>
            </label>
          </div>

          {newType === "numeric" && (
            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">Minimum value</span>
              <input
                type="number"
                value={newMin}
                onChange={(e) => setNewMin(e.target.value)}
                className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
              />
            </label>
          )}

          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Rule message (shown when a record fails)
            </span>
            <input
              type="text"
              required
              placeholder="e.g. Quantity must be at least 1"
              value={newLabel}
              onChange={(e) => setNewLabel(e.target.value)}
              className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
            />
          </label>

          <div className="flex justify-end gap-2 pt-2">
            <PillButton
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => setRuleModalOpen(false)}
            >
              Cancel
            </PillButton>
            <PillButton type="submit" size="sm">
              Save rule
            </PillButton>
          </div>
        </form>
      </Modal>
    </div>
  )
}
