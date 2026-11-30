"use client"

import * as React from "react"
import Link from "next/link"
import { ArrowRight, Boxes, Network, RefreshCw } from "lucide-react"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import { useAuth } from "@/lib/auth"
import type { ModuleItem, ModuleOverview } from "@/lib/types"

export default function WorkspaceOverviewPage() {
  const { user, hasAction } = useAuth()
  const [overview, setOverview] = React.useState<ModuleOverview | null>(null)
  const [modules, setModules] = React.useState<ModuleItem[]>([])
  const [loading, setLoading] = React.useState(true)
  const [error, setError] = React.useState<string | null>(null)

  const canViewMonitoring = hasAction("monitoring.view")

  const fetchOverview = React.useCallback(async () => {
    const [listRes, overviewRes] = await Promise.all([
      modulesApi.list({ page: 1 }),
      canViewMonitoring ? modulesApi.overview() : Promise.resolve(null),
    ])
    return { listRes, overviewRes }
  }, [canViewMonitoring])

  const load = React.useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const { listRes, overviewRes } = await fetchOverview()
      setModules(listRes.data)
      setOverview(overviewRes)
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : "Unable to load workspace summary."
      )
    } finally {
      setLoading(false)
    }
  }, [fetchOverview])

  React.useEffect(() => {
    let active = true
    fetchOverview()
      .then(({ listRes, overviewRes }) => {
        if (!active) return
        setModules(listRes.data)
        setOverview(overviewRes)
        setError(null)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError
            ? err.message
            : "Unable to load workspace summary."
        )
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [fetchOverview])

  const externalCount = modules.filter((m) => m.type === "external").length
  const activeCount = modules.filter((m) => m.status === "active").length

  return (
    <div className="space-y-8">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="space-y-1">
          <h1 className="text-2xl font-semibold tracking-tight">
            Workspace overview
          </h1>
          <p className="text-sm text-muted-foreground">
            Signed in as {user?.name}. Inspect registered modules and connected
            external systems.
          </p>
        </div>

        <div className="flex items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void load()}
            disabled={loading}
          >
            <RefreshCw className={`size-3.5 ${loading ? "animate-spin" : ""}`} />
            Refresh
          </Button>
          <Link href="/workspace/modules">
            <Button size="sm">
              Open module registry
              <ArrowRight className="size-3.5" />
            </Button>
          </Link>
        </div>
      </div>

      {error ? (
        <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
          {error}
        </div>
      ) : null}

      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {overview?.role === "super_admin" ? (
          <>
            <StatCard
              label="Total modules"
              value={overview.modules.total}
              detail={`${overview.modules.active} active, ${overview.modules.inactive} inactive`}
            />
            <StatCard
              label="Native vs external"
              value={`${overview.modules.native} / ${overview.modules.external}`}
              detail="Internal and external modules"
            />
            <StatCard
              label="Connected systems"
              value={overview.integration_hub.connected}
              detail="External modules online"
            />
            <StatCard
              label="Attention needed"
              value={
                overview.integration_hub.pending +
                overview.integration_hub.disconnected
              }
              detail={`${overview.integration_hub.pending} pending, ${overview.integration_hub.disconnected} disconnected`}
            />
          </>
        ) : overview?.role === "dept_head" ? (
          <>
            <StatCard
              label="Department modules"
              value={overview.department_modules}
              detail={`${overview.active_modules} active`}
            />
            <StatCard
              label="Total records"
              value={overview.kpis.total_records}
              detail="Across department modules"
            />
            <StatCard
              label="Completed records"
              value={overview.kpis.completed_records}
              detail="Completed or approved"
            />
            <StatCard
              label="Completion rate"
              value={`${overview.kpis.completion_rate}%`}
              detail="Department throughput"
            />
          </>
        ) : overview?.role === "employee" ? (
          <>
            <StatCard
              label="Department modules"
              value={overview.department_modules}
              detail="Active in department"
            />
            <StatCard
              label="Open tasks"
              value={overview.tasks.open}
              detail={`${overview.tasks.total} total assigned`}
            />
            <StatCard
              label="Completed tasks"
              value={overview.tasks.completed}
              detail="Completed or approved"
            />
            <StatCard
              label="Completion rate"
              value={`${overview.performance.completion_rate}%`}
              detail={`Active load: ${overview.bandwidth.active_load}`}
            />
          </>
        ) : (
          <>
            <StatCard
              label="Visible modules"
              value={modules.length}
              detail={`${activeCount} active`}
            />
            <StatCard
              label="External systems"
              value={externalCount}
              detail="Tracked in integration hub"
            />
            <StatCard
              label="Role"
              value={user?.role ?? "member"}
              detail={user?.department ?? "No department"}
            />
            <StatCard
              label="Permissions"
              value={user?.actions.length ?? 0}
              detail="Granted actions"
            />
          </>
        )}
      </section>

      <section className="grid gap-4 md:grid-cols-2">
        <Card className="transition-colors hover:border-foreground/25">
          <CardHeader>
            <div className="flex items-center justify-between">
              <span className="flex size-9 items-center justify-center rounded-md border border-border bg-muted/50">
                <Boxes className="size-4" />
              </span>
              <Badge variant="secondary">Tool</Badge>
            </div>
            <CardTitle className="pt-2">Module registry</CardTitle>
            <CardDescription>
              Register department modules, define typed fields, configure
              pipeline validation rules, and import records.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Link
              href="/workspace/modules"
              className="inline-flex items-center gap-1.5 text-sm font-medium text-foreground underline-offset-4 hover:underline"
            >
              Manage modules
              <ArrowRight className="size-3.5" />
            </Link>
          </CardContent>
        </Card>

        <Card className="transition-colors hover:border-foreground/25">
          <CardHeader>
            <div className="flex items-center justify-between">
              <span className="flex size-9 items-center justify-center rounded-md border border-border bg-muted/50">
                <Network className="size-4" />
              </span>
              <Badge variant="secondary">Tracking</Badge>
            </div>
            <CardTitle className="pt-2">Integration hub</CardTitle>
            <CardDescription>
              Monitor external connected systems, inspect endpoint
              configuration, and update connection state.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Link
              href="/workspace/integrations"
              className="inline-flex items-center gap-1.5 text-sm font-medium text-foreground underline-offset-4 hover:underline"
            >
              View connected systems
              <ArrowRight className="size-3.5" />
            </Link>
          </CardContent>
        </Card>
      </section>

      <Card>
        <CardHeader className="flex-row items-center justify-between space-y-0">
          <div>
            <CardTitle>Recent modules</CardTitle>
            <CardDescription>
              Latest modules returned by your department scope.
            </CardDescription>
          </div>
          <Link href="/workspace/modules">
            <Button variant="outline" size="sm">
              View all
            </Button>
          </Link>
        </CardHeader>
        <CardContent>
          {loading ? (
            <div className="space-y-2">
              <div className="h-10 animate-pulse rounded bg-muted/50" />
              <div className="h-10 animate-pulse rounded bg-muted/50" />
              <div className="h-10 animate-pulse rounded bg-muted/50" />
            </div>
          ) : modules.length === 0 ? (
            <p className="py-6 text-center text-sm text-muted-foreground">
              No modules registered yet.
            </p>
          ) : (
            <div className="divide-y divide-border rounded-md border border-border">
              {modules.slice(0, 6).map((mod) => (
                <Link
                  key={mod.module_id}
                  href={`/workspace/modules/${mod.module_id}`}
                  className="flex items-center justify-between gap-4 px-4 py-3 text-sm transition-colors hover:bg-muted/40"
                >
                  <div className="min-w-0">
                    <div className="truncate font-medium text-foreground">
                      {mod.name}
                    </div>
                    <div className="truncate font-mono text-xs text-muted-foreground">
                      {mod.address_key} · {mod.aggregate_record}
                    </div>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <Badge variant="outline">{mod.type}</Badge>
                    <Badge
                      variant={
                        mod.status === "active" ? "success" : "secondary"
                      }
                    >
                      {mod.status}
                    </Badge>
                  </div>
                </Link>
              ))}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

function StatCard({
  label,
  value,
  detail,
}: {
  label: string
  value: string | number
  detail: string
}) {
  return (
    <Card>
      <CardHeader className="pb-2">
        <CardDescription className="text-xs font-medium uppercase tracking-wider">
          {label}
        </CardDescription>
        <div className="text-2xl font-semibold tracking-tight tabular-nums">
          {value}
        </div>
      </CardHeader>
      <CardContent>
        <p className="text-xs text-muted-foreground">{detail}</p>
      </CardContent>
    </Card>
  )
}
