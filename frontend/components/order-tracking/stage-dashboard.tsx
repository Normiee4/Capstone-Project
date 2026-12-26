"use client"

import Link from "next/link"
import { ArrowRight, CheckCircle2, UserX } from "lucide-react"
import {
  EmptyState,
  Panel,
  PanelHeader,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { STAGE_LABELS, STAGE_STATUS_META } from "@/lib/order-tracking/stages"
import type {
  DashboardKpi,
  NeedsActionDeal,
  StageDashboard as StageDashboardData,
  StageKey,
  StageWorkload,
} from "@/lib/order-tracking/types"
import { fmtCurrency, fmtDec, fmtInt } from "@/lib/workspace/format"
import { cn } from "@/lib/utils"

// Where each card opens. Cards with no page of their own open the deal list.
const KPI_LINKS: Record<string, string> = {
  mentions: "/order-tracking/mentions",
  unpaid: "/order-tracking/unpaid",
  overdue: "/order-tracking/unpaid",
  collected: "/order-tracking/unpaid",
}

function kpiHref(key: string, stage: StageKey): string {
  // v7.5: your deals and the unclaimed ones open the filtered deal list.
  if (key === "mine") return `/order-tracking?stage=${stage}&handled_by=me`
  if (key === "unclaimed")
    return `/order-tracking?stage=${stage}&handled_by=none`
  return KPI_LINKS[key] ?? "/order-tracking"
}

/**
 * The KPIs and "needs action" list for a department head or employee
 * (dashboards.md, v7.4). Renders nothing for a user with no stage.
 */
export function StageDashboard({ data }: { data: StageDashboardData }) {
  if (data.stage === null) return null

  const stage: StageKey = data.stage
  const stageName = STAGE_LABELS[stage]
  const stageName = STAGE_LABELS[data.stage]

  if (data.assigned === false) {
    return (
      <Panel>
        <EmptyState
          icon={<UserX className="size-5" />}
          title={`You are not assigned to ${stageName} yet`}
          description={`Your department head assigns employees to the ${stageName} stage. Your numbers appear here once they do.`}
        />
      </Panel>
    )
  }

  const isHead = data.role === "dept_head"
  const periodNote =
    data.period.days === 7
      ? "Your queue now, and your work over the last 7 days."
      : "The last 30 days, compared with the 30 days before."

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">
        {stageName} stage. {periodNote}
      </p>

      <section
        className={cn(
          "grid gap-4 sm:grid-cols-2",
          data.kpis.length >= 4 ? "lg:grid-cols-4" : "lg:grid-cols-3"
        )}
      >
        {data.kpis.map((kpi) => (
          <KpiCard
            key={kpi.key}
            kpi={kpi}
            days={data.period.days}
            href={kpiHref(kpi.key, stage)}
          />
          <KpiCard key={kpi.key} kpi={kpi} days={data.period.days} />
        ))}
      </section>

      <Panel>
        <PanelHeader
          title="Needs action"
          subtitle={
            data.stage === "lead_crm"
              ? "Active deals, the oldest first."
              : isHead
                ? `Deals waiting at ${stageName}, the oldest first.`
                : "Your deals and the unclaimed ones, the oldest first."
                : "Your queue, the oldest first."
          }
          actions={
            <Link
              href="/order-tracking"
              className="inline-flex items-center gap-1.5 text-xs font-medium text-foreground underline-offset-4 hover:underline"
            >
              All deals
              <ArrowRight className="size-3.5" />
            </Link>
          }
        />
        {data.needs_action.length === 0 ? (
          <EmptyState
            compact
            icon={<CheckCircle2 className="size-5" />}
            title="Nothing is waiting"
            description={
              data.stage === "lead_crm"
                ? "There are no active deals."
                : `No deal is waiting at ${stageName}.`
            }
          />
        ) : (
          <ul className="divide-y divide-border-soft">
            {data.needs_action.map((deal) => (
              <NeedsActionRow
                key={deal.deal_id}
                deal={deal}
                showHandler={data.stage !== "lead_crm"}
              />
              <NeedsActionRow key={deal.deal_id} deal={deal} />
            ))}
          </ul>
        )}
      </Panel>

      {data.workload ? (
        <WorkloadPanel workload={data.workload} stageName={stageName} />
      ) : null}
    </div>
  )
}

/** Who handles the deals open at the head's stage (v7.5). */
function WorkloadPanel({
  workload,
  stageName,
}: {
  workload: StageWorkload
  stageName: string
}) {
  return (
    <Panel>
      <PanelHeader
        title="Who is handling what"
        subtitle={`Open ${stageName} deals per person.`}
      />
      <ul className="divide-y divide-border-soft">
        {workload.people.map((person) => (
          <li
            key={person.user_id}
            className="flex items-center justify-between gap-4 px-6 py-3 text-sm"
          >
            <span className="truncate text-foreground">{person.name}</span>
            <span className="text-xs text-muted-foreground tabular-nums">
              {person.open === 1 ? "1 deal" : `${fmtInt(person.open)} deals`}
            </span>
          </li>
        ))}
        <li className="flex items-center justify-between gap-4 px-6 py-3 text-sm">
          <span
            className={cn(
              "font-medium",
              workload.unclaimed > 0 ? "text-danger-text" : "text-foreground"
            )}
          >
            Unclaimed
          </span>
          <span className="text-xs text-muted-foreground tabular-nums">
            {workload.unclaimed === 1
              ? "1 deal"
              : `${fmtInt(workload.unclaimed)} deals`}
          </span>
        </li>
      </ul>
    </Panel>
  )
}

function KpiCard({
  kpi,
  days,
  href,
}: {
  kpi: DashboardKpi
  days: number
  href: string
}) {
function KpiCard({ kpi, days }: { kpi: DashboardKpi; days: number }) {
  const href = KPI_LINKS[kpi.key] ?? "/order-tracking"
  const change = describeChange(kpi, days)

  return (
    <Link
      href={href}
      className={cn(
        "flex flex-col justify-between gap-3 rounded-xl border bg-card p-5 shadow-soft transition-shadow duration-200 hover:shadow-float focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-6",
        kpi.alert ? "border-danger/50" : "border-border-soft"
      )}
    >
      <div className="flex items-center justify-between gap-2">
        <p className="text-xs font-medium text-muted-foreground">{kpi.label}</p>
        {kpi.alert ? <StatusChip label="Late" tone="danger" dot /> : null}
      </div>
      <p
        className={cn(
          "text-2xl leading-none font-semibold tracking-tight tabular-nums sm:text-3xl",
          kpi.alert ? "text-danger-text" : "text-foreground"
        )}
      >
        {formatValue(kpi.unit, kpi.value)}
      </p>
      <div className="space-y-0.5 text-xs leading-relaxed text-muted-foreground">
        {kpi.detail ? <p>{kpi.detail}</p> : null}
        {change ? <p>{change}</p> : null}
        {!kpi.detail && !change ? <p>&nbsp;</p> : null}
      </div>
    </Link>
  )
}

function NeedsActionRow({
  deal,
  showHandler,
}: {
  deal: NeedsActionDeal
  showHandler: boolean
}) {
function NeedsActionRow({ deal }: { deal: NeedsActionDeal }) {
  const status = deal.stage_status ? STAGE_STATUS_META[deal.stage_status] : null

  return (
    <li>
      <Link
        href={`/order-tracking/${deal.deal_id}`}
        className="flex items-center justify-between gap-4 px-6 py-3 text-sm transition-colors hover:bg-muted/40"
      >
        <div className="min-w-0">
          <div className="truncate font-medium text-foreground">
            {deal.deal_number}
          </div>
          <div className="truncate text-xs text-muted-foreground">
            {deal.client_name ?? "No client name"}
            {deal.stage ? ` · ${STAGE_LABELS[deal.stage]}` : ""}
            {showHandler
              ? deal.handler_name
                ? ` · Handled by ${deal.handler_name}`
                : " · Unclaimed"
              : ""}
          </div>
        </div>
        <div className="flex shrink-0 items-center gap-3">
          {status ? (
            <StatusChip label={status.label} tone={status.tone} />
          ) : null}
          <span className="w-20 text-right text-xs text-muted-foreground tabular-nums">
            {waitingLabel(deal.waiting_days)}
          </span>
        </div>
      </Link>
    </li>
  )
}

function formatValue(unit: DashboardKpi["unit"], value: DashboardKpi["value"]) {
  if (value === null) return "No data"
  if (unit === "money") return fmtCurrency(value)
  if (unit === "hours") return formatHours(Number(value))
  return fmtInt(value)
}

function formatHours(hours: number) {
  if (hours >= 48) return `${fmtDec(hours / 24)} days`
  return `${fmtDec(hours)} hours`
}

/** "Up 4 from the previous 30 days", or null when the KPI does not compare. */
function describeChange(kpi: DashboardKpi, days: number): string | null {
  if (kpi.previous === null || kpi.value === null) return null

  const period = `the previous ${days} days`
  const previous = Number(kpi.previous)
  const diff = Number(kpi.value) - previous
  if (diff === 0) return `Same as ${period}`

  const amount =
    kpi.unit === "money"
      ? fmtCurrency(Math.abs(diff))
      : kpi.unit === "hours"
        ? formatHours(Math.abs(diff))
        : fmtInt(Math.abs(diff))

  return `${diff > 0 ? "Up" : "Down"} ${amount} from ${period}`
}

function waitingLabel(days: number) {
  if (days === 0) return "Today"
  return days === 1 ? "1 day" : `${days} days`
}
