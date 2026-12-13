"use client"

import { History } from "lucide-react"
import {
  Badge,
  EmptyState,
  Panel,
  PanelHeader,
} from "@/components/ui/workspace-ui"
import { EVENT_LABELS, STAGE_LABELS } from "@/lib/order-tracking/stages"
import { dateTime } from "@/lib/workspace/format"
import type { TimelineEvent } from "@/lib/order-tracking/types"

function actorLabel(userId: number | null): string {
  return userId == null ? "System" : `User #${userId}`
}

export function OrderTimeline({
  events,
  isLoading = false,
}: {
  events: TimelineEvent[]
  isLoading?: boolean
}) {
  // The API returns events ascending — render newest first.
  const ordered = [...events].reverse()

  return (
    <Panel>
      <PanelHeader title="Order activity" subtitle="Newest first" />
      <div className="px-6 py-5" aria-busy={isLoading || undefined}>
        <h3 className="sr-only">Order activity, newest first</h3>
        {isLoading ? (
          <ol className="space-y-4" aria-label="Loading order activity">
            {Array.from({ length: 3 }).map((_, index) => (
              <li key={index} className="flex gap-3">
                <span
                  aria-hidden="true"
                  className="mt-1.5 size-2 shrink-0 rounded-full bg-muted"
                />
                <div className="min-w-0 flex-1 space-y-2">
                  <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
                  <div className="h-3 w-1/3 animate-pulse rounded bg-muted" />
                </div>
              </li>
            ))}
          </ol>
        ) : ordered.length === 0 ? (
          <EmptyState
            compact
            icon={<History className="size-5" />}
            title="No activity yet"
            description="Stage changes and Accounting actions will appear here."
          />
        ) : (
          <ol className="space-y-4">
            {ordered.map((event) => (
              <li key={event.event_id} className="flex gap-3">
                <span
                  aria-hidden="true"
                  className="mt-1.5 size-2 shrink-0 rounded-full bg-signal"
                />
                <div className="min-w-0 flex-1 space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="neutral">{STAGE_LABELS[event.stage]}</Badge>
                    <span className="text-xs font-medium text-foreground">
                      {EVENT_LABELS[event.type]}
                    </span>
                  </div>
                  <p className="text-[11px] text-muted-foreground">
                    {actorLabel(event.user_id)}
                    {" · "}
                    <time dateTime={event.occurred_at}>
                      {dateTime(event.occurred_at)}
                    </time>
                  </p>
                  {event.reason ? (
                    <p className="text-[11px] leading-relaxed text-foreground-2">
                      Reason: {event.reason}
                    </p>
                  ) : null}
                </div>
              </li>
            ))}
          </ol>
        )}
      </div>
    </Panel>
  )
}
