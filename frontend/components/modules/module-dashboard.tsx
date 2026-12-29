"use client"

import * as React from "react"
import { AlertCircle, RotateCcw } from "lucide-react"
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
import type { ModuleItem, ModuleRecord } from "@/lib/types"

const RECENT_RECORD_LIMIT = 5

type SummaryState = {
  status: "idle" | "loading" | "ready" | "error"
  total: number | null
  recent: ModuleRecord[]
  error: string | null
}

interface ModuleDashboardProps {
  module: ModuleItem
  canViewRecords: boolean
  onViewRecords: () => void
}

export function ModuleDashboard({
  module,
  canViewRecords,
  onViewRecords,
}: ModuleDashboardProps) {
  const [summary, setSummary] = React.useState<SummaryState>({
    status: canViewRecords ? "loading" : "idle",
    total: null,
    recent: [],
    error: null,
  })
  const [attempt, setAttempt] = React.useState(0)

  React.useEffect(() => {
    if (!canViewRecords) return

    const controller = new AbortController()
    const { signal } = controller

    modulesApi
      .listRecords(module.module_id, 1, { signal })
      .then((res) => {
        if (signal.aborted) return
        setSummary({
          status: "ready",
          total: res.meta?.total ?? res.data.length,
          recent: res.data.slice(0, RECENT_RECORD_LIMIT),
          error: null,
        })
      })
      .catch((err: unknown) => {
        if (signal.aborted) return
        setSummary((prev) => ({
          ...prev,
          status: "error",
          error:
            err instanceof ApiError
              ? err.message
              : "Unable to load the dashboard.",
        }))
      })

    return () => controller.abort()
  }, [module.module_id, canViewRecords, attempt])

  const loading = summary.status === "loading"
  const error = summary.status === "error" ? summary.error : null

  function handleRetry() {
    setSummary((prev) => ({ ...prev, status: "loading", error: null }))
    setAttempt((value) => value + 1)
  }

  const activeRuleCount = (module.pipeline_rules ?? []).filter(
    (rule) => rule.is_active
  ).length
  const fieldCount = module.fields?.length ?? 0

  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
          <CardHeader>
            <CardDescription>Total records</CardDescription>
            <CardTitle className="text-2xl">
              {!canViewRecords ? "—" : loading ? "…" : (summary.total ?? 0)}
            </CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader>
            <CardDescription>Schema fields</CardDescription>
            <CardTitle className="text-2xl">{fieldCount}</CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader>
            <CardDescription>Active pipeline rules</CardDescription>
            <CardTitle className="text-2xl">{activeRuleCount}</CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader>
            <CardDescription>Module status</CardDescription>
            <CardTitle className="text-2xl capitalize">
              {module.status}
            </CardTitle>
          </CardHeader>
        </Card>
      </div>

      <Card>
        <CardHeader className="flex-row items-center justify-between space-y-0">
          <div>
            <CardTitle>Latest records</CardTitle>
            <CardDescription>
              The {RECENT_RECORD_LIMIT} newest records in this module.
            </CardDescription>
          </div>
          {canViewRecords ? (
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={onViewRecords}
            >
              View all records
            </Button>
          ) : null}
        </CardHeader>
        <CardContent>
          {!canViewRecords ? (
            <p className="text-sm text-muted-foreground">
              You do not have permission to view records.
            </p>
          ) : error ? (
            <div
              role="alert"
              className="flex flex-wrap items-center gap-3 rounded-2xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text"
            >
              <AlertCircle className="size-4 shrink-0" />
              <span>{error}</span>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={handleRetry}
              >
                <RotateCcw className="size-3.5" />
                Retry
              </Button>
            </div>
          ) : loading ? (
            <div className="h-24 animate-pulse rounded bg-muted" />
          ) : summary.recent.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              This module has no records yet. Import records from the Records
              and import tab.
            </p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="text-left text-xs tracking-wide text-muted-foreground uppercase">
                  <tr className="border-b border-border-soft">
                    <th className="py-2 pr-4 font-medium">Record</th>
                    <th className="py-2 pr-4 font-medium">Aggregate key</th>
                    <th className="py-2 pr-4 font-medium">Status</th>
                    <th className="py-2 font-medium">Created</th>
                  </tr>
                </thead>
                <tbody>
                  {summary.recent.map((record) => (
                    <tr
                      key={record.record_id}
                      className="border-b border-border-soft last:border-0"
                    >
                      <td className="py-2 pr-4 font-mono text-xs">
                        #{record.record_id}
                      </td>
                      <td className="py-2 pr-4 font-mono text-xs">
                        {record.aggregate_key ?? "—"}
                      </td>
                      <td className="py-2 pr-4">
                        <Badge
                          variant={
                            record.status === "active" ? "success" : "secondary"
                          }
                        >
                          {record.status}
                        </Badge>
                      </td>
                      <td className="py-2 text-xs text-muted-foreground">
                        {record.created_at
                          ? new Date(record.created_at).toLocaleString()
                          : "—"}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Module details</CardTitle>
          <CardDescription>
            Read-only summary of the module settings.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt className="text-muted-foreground">Department</dt>
              <dd className="font-medium">
                {module.department ?? `Department #${module.department_id}`}
              </dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Type</dt>
              <dd className="font-medium capitalize">{module.type}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Address key</dt>
              <dd className="font-mono text-xs">{module.address_key}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Aggregate record</dt>
              <dd className="font-mono text-xs">{module.aggregate_record}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Created</dt>
              <dd className="font-medium">
                {module.created_at
                  ? new Date(module.created_at).toLocaleString()
                  : "—"}
              </dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Last updated</dt>
              <dd className="font-medium">
                {module.updated_at
                  ? new Date(module.updated_at).toLocaleString()
                  : "—"}
              </dd>
            </div>
          </dl>
        </CardContent>
      </Card>
    </div>
  )
}
