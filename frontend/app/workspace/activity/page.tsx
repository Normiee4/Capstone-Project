"use client"

import * as React from "react"
import { keepPreviousData, useQuery } from "@tanstack/react-query"
import { DataTable } from "@/components/admin/data-table"
import { Panel, PanelHeader, StatusChip } from "@/components/ui/workspace-ui"
import { adminApi } from "@/lib/api/admin"
import {
  EVENT_LABELS,
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
} from "@/lib/order-tracking/stages"
import type { StageStatus, TimelineEventType } from "@/lib/order-tracking/types"
import { dateTime } from "@/lib/workspace/format"

const SHOWN: StageStatus[] = ["in_progress", "partial", "returned", "done"]

export default function ActivityPage() {
  const [page, setPage] = React.useState(1)
  const activity = useQuery({
    queryKey: ["monitoring-activity", page],
    queryFn: () => adminApi.activity({ page }),
    placeholderData: keepPreviousData,
    staleTime: 0,
  })
  const retry = () => void activity.refetch()

  return (
    <div className="space-y-6">
      <Panel>
        <PanelHeader
          title="Active deals by stage"
          subtitle="Number of active deals at each status"
        />
        <DataTable
          label="Active deals by stage"
          headers={["Stage", ...SHOWN.map((s) => STAGE_STATUS_META[s].label)]}
          isLoading={activity.isPending}
          error={activity.error}
          onRetry={retry}
        >
          {STAGE_ORDER.map((stage) => (
            <tr key={stage}>
              <td className="font-medium">{STAGE_LABELS[stage]}</td>
              {SHOWN.map((status) => (
                <td key={status} className="tabular-nums">
                  {activity.data?.stages[stage]?.[status] ?? 0}
                </td>
              ))}
            </tr>
          ))}
        </DataTable>
      </Panel>

      {activity.error ? null : (
        <Panel>
          <PanelHeader
            title="Recent activity"
            subtitle="Recorded steps across all deals, newest first"
          />
          <DataTable
            label="Recent activity"
            headers={["When", "Deal", "Stage", "Activity", "By"]}
            isLoading={activity.isPending}
            error={null}
            onRetry={retry}
            isEmpty={activity.data?.data.length === 0}
            emptyText="Activity appears here once deals start moving."
            meta={activity.data?.meta}
            onPage={setPage}
          >
            {activity.data?.data.map((event) => (
              <tr key={event.event_id}>
                <td className="whitespace-nowrap">
                  {dateTime(event.occurred_at)}
                </td>
                <td className="font-medium">{event.deal_number ?? "—"}</td>
                <td>
                  <StatusChip label={STAGE_LABELS[event.stage]} />
                </td>
                <td>
                  {EVENT_LABELS[event.type as TimelineEventType] ?? event.type}
                </td>
                <td>{event.actor ?? "System"}</td>
              </tr>
            ))}
          </DataTable>
        </Panel>
      )}
    </div>
  )
}
