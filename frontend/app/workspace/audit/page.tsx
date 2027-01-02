"use client"

import * as React from "react"
import { keepPreviousData, useQuery } from "@tanstack/react-query"
import { DataTable } from "@/components/admin/data-table"
import { Input } from "@/components/ui/input"
import { Panel, PanelHeader } from "@/components/ui/workspace-ui"
import { adminApi, type AuditLog } from "@/lib/api/admin"
import { useDebouncedValue } from "@/lib/order-tracking/hooks/use-debounced-value"
import { dateTime } from "@/lib/workspace/format"

function target(log: AuditLog) {
  if (log.subject_label) return log.subject_label
  return log.subject_type ? `${log.subject_type} #${log.subject_id}` : "—"
}

export default function AuditPage() {
  const [page, setPage] = React.useState(1)
  const [search, setSearch] = React.useState("")
  const q = useDebouncedValue(search.trim(), 300)

  const logs = useQuery({
    queryKey: ["audit-logs", { page, q }],
    queryFn: () => adminApi.auditLogs({ page, q }),
    placeholderData: keepPreviousData,
    staleTime: 0,
  })

  return (
    <Panel>
      <PanelHeader
        title="User actions"
        subtitle="Sign-ins and changes, newest first"
        actions={
          <Input
            type="search"
            aria-label="Search audit log"
            placeholder="Search action, person, or target"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setPage(1)
            }}
            className="w-64"
          />
        }
      />
      <DataTable
        label="User actions"
        headers={["When", "Who", "Action", "Target", "Details"]}
        isLoading={logs.isPending}
        error={logs.error}
        onRetry={() => void logs.refetch()}
        isEmpty={logs.data?.data.length === 0}
        emptyText="No recorded actions match."
        meta={logs.data?.meta}
        onPage={setPage}
      >
        {logs.data?.data.map((log) => (
          <tr key={log.id}>
            <td className="whitespace-nowrap">{dateTime(log.created_at)}</td>
            <td>{log.actor_label ?? "Not signed in"}</td>
            <td className="font-mono text-xs">{log.event}</td>
            <td>{target(log)}</td>
            <td className="max-w-xs font-mono text-xs break-words text-muted-foreground">
              {log.metadata && Object.keys(log.metadata).length > 0
                ? JSON.stringify(log.metadata)
                : "—"}
            </td>
          </tr>
        ))}
      </DataTable>
    </Panel>
  )
}
