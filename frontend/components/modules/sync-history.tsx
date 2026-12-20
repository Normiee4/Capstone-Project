"use client"

import * as React from "react"
import { Badge } from "@/components/ui/badge"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import type { ModuleSyncRun } from "@/lib/types"

const STATUS = {
  success: { label: "Complete", variant: "success" },
  partial: { label: "Some rejected", variant: "warning" },
  failed: { label: "Failed", variant: "destructive" },
} as const

function runTime(value: string) {
  return new Date(value).toLocaleString("en-PH", {
    dateStyle: "medium",
    timeStyle: "short",
  })
}

export function SyncHistory({ moduleId }: { moduleId: number }) {
  const [runs, setRuns] = React.useState<ModuleSyncRun[] | null>(null)
  const [error, setError] = React.useState<string | null>(null)

  React.useEffect(() => {
    let active = true
    modulesApi
      .syncRuns(moduleId)
      .then((data) => {
        if (active) setRuns(data)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError
            ? err.message
            : "Unable to load the sync history."
        )
      })
    return () => {
      active = false
    }
  }, [moduleId])

  return (
    <Card>
      <CardHeader>
        <CardTitle>Recent syncs</CardTitle>
        <CardDescription>
          The last 10 times this module read its connected system.
        </CardDescription>
      </CardHeader>
      <CardContent>
        {error ? (
          <p role="alert" className="text-sm text-destructive">
            {error}
          </p>
        ) : runs === null ? (
          <div className="h-10 animate-pulse rounded bg-muted" />
        ) : runs.length === 0 ? (
          <p className="text-sm text-muted-foreground">No syncs yet.</p>
        ) : (
          <ul className="divide-y divide-border">
            {runs.map((run) => (
              <li
                key={run.sync_run_id}
                className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2.5 text-sm first:pt-0 last:pb-0"
              >
                <span className="flex flex-wrap items-center gap-2.5">
                  <Badge variant={STATUS[run.status].variant}>
                    {STATUS[run.status].label}
                  </Badge>
                  {runTime(run.started_at)}
                </span>
                <span className="text-xs text-muted-foreground">
                  {run.added_count} added, {run.updated_count} updated,{" "}
                  {run.rejected_count} rejected
                </span>
                {run.message ? (
                  <span className="basis-full text-xs text-muted-foreground">
                    {run.message}
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}
