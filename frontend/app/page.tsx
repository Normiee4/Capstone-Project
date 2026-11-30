"use client"

import Link from "next/link"
import {
  AlertTriangle,
  ArrowRight,
  Ban,
  Box,
  Boxes,
  CheckCircle2,
  Clock,
  Database,
  Inbox,
  Plus,
} from "lucide-react"
import { useWorkspace } from "@/lib/workspace/store"
import { fmtInt, fmtPct, relTime, stamp } from "@/lib/workspace/format"
import { computeMetric, computePassRate } from "@/lib/workspace/validation"
import {
  Badge,
  Banner,
  EmptyState,
  MetricCard,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { BarChart } from "@/components/charts/SvgCharts"

export default function OverviewPage() {
  const {
    state,
    activeModules,
    staleModules,
    totalRecordCount,
    can,
  } = useWorkspace()

  const passRate = computePassRate(state)
  const disabledModules = state.modules.filter((m) => m.status !== "active")
  const rejectedCount = state.rejected.length
  const attentionCount =
    staleModules.length + (rejectedCount > 0 ? 1 : 0) + (disabledModules.length > 0 ? 1 : 0)

  const moduleVolumeData = activeModules.map((m) => ({
    label: m.name,
    value: m.records.length,
  }))

  const runThroughputData = state.runs
    .slice(0, 8)
    .reverse()
    .map((r) => ({
      label: r.id,
      value: r.ingested,
    }))

  return (
    <div className="space-y-8">
      {staleModules.length > 0 && (
        <Banner
          tone="warn"
          title={`Serving last synced snapshot for ${staleModules.length} module${staleModules.length === 1 ? "" : "s"}`}
          description={`${staleModules.map((m) => m.name).join(", ")} cannot reach its source system. Dashboards display the latest validated snapshot until sync resumes.`}
          action={
            <Link href="/registry">
              <PillButton variant="secondary" size="sm">
                Open registry
              </PillButton>
            </Link>
          }
        />
      )}

      {/* Top 20% KPIs that explain 80% of workspace state */}
      <section aria-label="Workspace key metrics" className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <MetricCard
          label="Central DB records"
          value={fmtInt(totalRecordCount)}
          note={
            totalRecordCount === 0
              ? "No validated records ingested yet"
              : `Across ${activeModules.length} active module${activeModules.length === 1 ? "" : "s"}`
          }
          accent
          icon={<Database />}
        />
        <MetricCard
          label="Active modules"
          value={fmtInt(activeModules.length)}
          unit={`/ ${state.modules.length}`}
          note={`${disabledModules.length} deactivated in registry`}
          icon={<Boxes />}
        />
        <MetricCard
          label="Pipeline pass rate"
          value={state.runs.length ? fmtPct(passRate) : "—"}
          note={
            state.runs.length
              ? `Across ${state.runs.length} recorded run${state.runs.length === 1 ? "" : "s"}`
              : "No pipeline runs executed yet"
          }
          tone={state.runs.length && passRate >= 90 ? "ok" : "neutral"}
          icon={<CheckCircle2 />}
        />
        <MetricCard
          label="Rejected queue"
          value={fmtInt(rejectedCount)}
          note={
            rejectedCount === 0
              ? "No records awaiting triage"
              : "Failing validation rules"
          }
          tone={rejectedCount > 0 ? "danger" : "ok"}
          icon={<AlertTriangle />}
        />
      </section>

      {/* Active Modules */}
      <Panel>
        <PanelHeader
          title="Active modules"
          subtitle="Live operational modules connected to the central database"
          actions={
            <Link href="/registry">
              <PillButton variant="outline" size="sm">
                {can("manageModules") ? (
                  <>
                    <Plus className="size-3.5" /> Manage modules
                  </>
                ) : (
                  <>
                    View registry <ArrowRight className="size-3.5" />
                  </>
                )}
              </PillButton>
            </Link>
          }
        />
        <div className="p-6">
          {activeModules.length === 0 ? (
            <EmptyState
              icon={<Box className="size-5" />}
              title="No active modules"
              description="Activate an existing module or register a new native or external system in the Module Registry."
              action={
                <Link href="/registry">
                  <PillButton size="sm">Open module registry</PillButton>
                </Link>
              }
            />
          ) : (
            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
              {activeModules.map((mod) => {
                const primaryMetric = mod.dashboard.metrics[0]
                const primaryVal = primaryMetric
                  ? computeMetric(mod, primaryMetric)
                  : mod.records.length
                const isDown = mod.source.state === "down"

                return (
                  <Link
                    key={mod.id}
                    href={`/module/${mod.id}`}
                    className="group flex flex-col justify-between gap-4 rounded-lg border border-border-soft bg-background/70 p-5 transition-colors hover:border-signal hover:bg-background"
                  >
                    <div className="flex items-center justify-between gap-3">
                      <div className="flex min-w-0 items-center gap-2">
                        {isDown && (
                          <span
                            title="Source unreachable"
                            className="size-2 shrink-0 rounded-full bg-warn"
                          />
                        )}
                        <span className="truncate text-sm font-semibold text-foreground group-hover:text-signal">
                          {mod.name}
                        </span>
                      </div>
                      <Badge variant={mod.kind === "native" ? "native" : "external"}>
                        {mod.kind === "native" ? "Native" : "External"}
                      </Badge>
                    </div>

                    <div>
                      <p className="text-2xl font-semibold leading-none tracking-tight text-foreground tabular-nums">
                        {fmtInt(primaryVal)}
                      </p>
                      <p className="mt-1.5 text-xs text-muted-foreground">
                        {primaryMetric?.label ?? "Records"} · {fmtInt(mod.records.length)} rows
                      </p>
                    </div>

                    <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                      <span>
                        {mod.source.lastSyncedAt
                          ? `Updated ${relTime(mod.source.lastSyncedAt)}`
                          : "Awaiting first record"}
                      </span>
                      <span className="inline-flex items-center gap-1 font-medium text-signal opacity-0 transition-opacity group-hover:opacity-100">
                        Open <ArrowRight className="size-3" />
                      </span>
                    </div>
                  </Link>
                )
              })}
            </div>
          )}
        </div>
      </Panel>

      {/* Attention & Recent Activity */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Panel>
          <PanelHeader
            title="Needs attention"
            subtitle="Stale sources, rejected records, and deactivated modules"
            actions={
              attentionCount > 0 ? (
                <StatusChip label={`${attentionCount} open`} tone="warn" dot />
              ) : (
                <StatusChip label="All clear" tone="ok" dot />
              )
            }
          />
          <div className="px-6 py-4">
            {attentionCount === 0 ? (
              <EmptyState
                compact
                icon={<CheckCircle2 className="size-5 text-success-text" />}
                title="Nothing needs attention"
                description="Every active module is reachable and the rejected-record queue is empty."
              />
            ) : (
              <div className="divide-y divide-border-soft">
                {staleModules.map((mod) => (
                  <Link
                    key={mod.id}
                    href={`/module/${mod.id}`}
                    className="group flex items-center gap-3.5 py-3 first:pt-1 last:pb-1"
                  >
                    <AlertTriangle className="size-4 shrink-0 text-warn-text" />
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-foreground group-hover:text-signal">
                        {mod.name} source unreachable
                      </p>
                      <p className="text-xs text-muted-foreground">
                        {mod.source.lastSyncedAt
                          ? `Serving snapshot from ${stamp(mod.source.lastSyncedAt)}`
                          : "No snapshot synced yet"}
                      </p>
                    </div>
                    <span className="shrink-0 text-xs font-medium text-signal">Open</span>
                  </Link>
                ))}

                {rejectedCount > 0 && (
                  <Link
                    href="/pipeline"
                    className="group flex items-center gap-3.5 py-3 first:pt-1 last:pb-1"
                  >
                    <Inbox className="size-4 shrink-0 text-danger-text" />
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-foreground group-hover:text-signal">
                        {fmtInt(rejectedCount)} rejected record{rejectedCount === 1 ? "" : "s"}
                      </p>
                      <p className="text-xs text-muted-foreground">
                        Failing validation rules, waiting for triage
                      </p>
                    </div>
                    <span className="shrink-0 text-xs font-medium text-signal">Review</span>
                  </Link>
                )}

                {disabledModules.length > 0 && (
                  <Link
                    href="/registry"
                    className="group flex items-center gap-3.5 py-3 first:pt-1 last:pb-1"
                  >
                    <Ban className="size-4 shrink-0 text-muted-foreground" />
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-foreground group-hover:text-signal">
                        {disabledModules.length} module{disabledModules.length === 1 ? "" : "s"} deactivated
                      </p>
                      <p className="truncate text-xs text-muted-foreground">
                        {disabledModules.map((m) => m.name).join(", ")} hidden from navigation
                      </p>
                    </div>
                    <span className="shrink-0 text-xs font-medium text-signal">Registry</span>
                  </Link>
                )}
              </div>
            )}
          </div>
        </Panel>

        <Panel>
          <PanelHeader
            title="Recent activity"
            subtitle="Pipeline runs, registry changes, stock movements, and backups"
          />
          <div className="px-6 py-4">
            {state.activity.length === 0 ? (
              <EmptyState
                compact
                icon={<Clock className="size-5" />}
                title="No activity recorded yet"
                description="Actions you take—such as adding records, running the pipeline, or creating backups—will appear here."
              />
            ) : (
              <div className="divide-y divide-border-soft">
                {state.activity.slice(0, 7).map((item, idx) => (
                  <div
                    key={`${item.at}-${idx}`}
                    className="flex items-start justify-between gap-4 py-3 first:pt-1 last:pb-1"
                  >
                    <div className="min-w-0">
                      <p className="text-sm font-medium text-foreground">
                        {item.action}
                      </p>
                      <p className="truncate text-xs text-muted-foreground">
                        {item.detail} · {item.actor}
                      </p>
                    </div>
                    <span className="shrink-0 font-mono text-[11px] text-muted-foreground">
                      {relTime(item.at)}
                    </span>
                  </div>
                ))}
              </div>
            )}
          </div>
        </Panel>
      </div>

      {/* Telemetry Charts */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Panel>
          <PanelHeader
            title="Records held per module"
            subtitle="Validated rows currently stored in the central database"
          />
          <div className="p-6">
            <BarChart
              data={moduleVolumeData}
              emptyText="Add records or run a pipeline to compare module volume."
            />
          </div>
        </Panel>

        <Panel>
          <PanelHeader
            title="Records ingested per pipeline run"
            subtitle={
              state.runs.length
                ? `Last ${runThroughputData.length} runs · ${fmtPct(passRate)} overall pass rate`
                : "Run the data pipeline to track ingestion throughput"
            }
          />
          <div className="p-6">
            <BarChart
              data={runThroughputData}
              emptyText="No pipeline runs recorded yet."
            />
          </div>
        </Panel>
      </div>
    </div>
  )
}
