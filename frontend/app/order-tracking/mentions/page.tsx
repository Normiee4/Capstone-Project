"use client"

import * as React from "react"
import Link from "next/link"
import { AtSign, ChevronLeft } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
} from "@/components/ui/workspace-ui"
import { commentTime } from "@/components/order-tracking/stage-comments"
import { useMentions } from "@/lib/order-tracking/queries"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"

export default function MentionsPage() {
  const [page, setPage] = React.useState(1)
  const mentions = useMentions(page)
  const meta = mentions.data?.meta
  const lastPage = meta?.last_page ?? 1
  const rows = mentions.data?.data

  return (
    <div className="space-y-6">
      <Link
        href="/order-tracking"
        className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
      >
        <ChevronLeft aria-hidden="true" className="size-4" />
        All deals
      </Link>

      <Panel>
        <PanelHeader
          title="My mentions"
          subtitle="Comments that mention you, newest first"
        />

        {mentions.error ? (
          <div className="px-6 py-5">
            <Banner
              tone="danger"
              title="Couldn't load your mentions"
              description={mentions.error.message}
              action={
                <PillButton
                  variant="secondary"
                  size="sm"
                  onClick={() => void mentions.refetch()}
                >
                  Retry
                </PillButton>
              }
            />
          </div>
        ) : !rows ? (
          <div
            aria-busy="true"
            aria-label="Loading your mentions"
            className="m-6 h-40 animate-pulse rounded-2xl bg-muted"
          />
        ) : rows.length === 0 ? (
          <EmptyState
            compact
            icon={<AtSign className="size-5" />}
            title="Nobody has mentioned you yet"
            description="When a comment mentions you on a deal you can view, it shows here."
          />
        ) : (
          <ol
            aria-busy={mentions.isFetching || undefined}
            className="divide-y divide-border-soft"
          >
            {rows.map((mention) => (
              <li key={mention.comment_id}>
                <Link
                  href={`/order-tracking/${mention.deal_id}`}
                  className="block space-y-1.5 px-6 py-4 transition-colors hover:bg-background/40"
                >
                  <p className="text-xs text-muted-foreground">
                    <span className="font-medium text-signal">
                      {mention.deal_number}
                    </span>
                    {" · "}
                    {STAGE_LABELS[mention.stage]}
                    {" · "}
                    {mention.user.name}, {commentTime(mention.created_at)}
                  </p>
                  <p className="line-clamp-3 text-sm leading-relaxed break-words whitespace-pre-wrap text-foreground">
                    {mention.body}
                  </p>
                </Link>
              </li>
            ))}
          </ol>
        )}

        {meta && meta.total > 0 ? (
          <div className="flex min-h-14 items-center justify-between border-t border-border-soft px-6 py-2.5 text-xs text-muted-foreground">
            <span>
              {meta.total} mention{meta.total === 1 ? "" : "s"}
              {lastPage > 1 ? `, page ${page} of ${lastPage}` : ""}
            </span>
            {lastPage > 1 ? (
              <div className="flex gap-2">
                <PillButton
                  variant="secondary"
                  size="sm"
                  disabled={page <= 1 || mentions.isFetching}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Previous
                </PillButton>
                <PillButton
                  variant="secondary"
                  size="sm"
                  disabled={page >= lastPage || mentions.isFetching}
                  onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                >
                  Next
                </PillButton>
              </div>
            ) : null}
          </div>
        ) : null}
      </Panel>
    </div>
  )
}
