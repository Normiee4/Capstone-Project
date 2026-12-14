"use client"

import Link from "next/link"
import { Inbox } from "lucide-react"
import {
  EmptyState,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import {
  DEAL_STATUS_META,
  STAGE_ABBR,
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
  currentStage,
  stageOf,
} from "@/lib/order-tracking/stages"
import { dateFull } from "@/lib/workspace/format"
import type { DealListItem, DealListResponse } from "@/lib/order-tracking/types"

const HEADERS = ["Deal", "Current stage", "Stages", "Status", "Imported"]

function SkeletonRow() {
  return (
    <tr>
      {HEADERS.map((header) => (
        <td key={header} className="px-3 py-3.5 first:pl-6 last:pr-6">
          <div className="h-4 animate-pulse rounded bg-muted" />
        </td>
      ))}
    </tr>
  )
}

function StageCells({ deal }: { deal: DealListItem }) {
  const current = currentStage(deal.stages, deal.status)
  const currentStatus = current.stage
    ? stageOf(deal.stages, current.stage)?.status
    : undefined

  return (
    <>
      <td className="px-3 py-3.5">
        <StatusChip
          label={current.label}
          tone={
            currentStatus
              ? STAGE_STATUS_META[currentStatus].tone
              : current.label === "Completed"
                ? "ok"
                : "signal"
          }
          title={
            currentStatus
              ? `${current.label} — ${STAGE_STATUS_META[currentStatus].label}`
              : current.label
          }
        />
      </td>
      <td className="px-3 py-3.5">
        <div className="flex flex-wrap gap-1.5">
          {STAGE_ORDER.map((key) => {
            const status = stageOf(deal.stages, key)?.status ?? "not_started"
            const meta = STAGE_STATUS_META[status]
            return (
              <StatusChip
                key={key}
                mono
                tone={meta.tone}
                title={`${STAGE_LABELS[key]}: ${meta.label}`}
                label={
                  <>
                    {STAGE_ABBR[key]}
                    <span className="sr-only">
                      {" "}
                      — {STAGE_LABELS[key]}: {meta.label}
                    </span>
                  </>
                }
              />
            )
          })}
        </div>
      </td>
    </>
  )
}

export function DealsTable({
  data,
  isLoading,
  page,
  onPage,
  filtered,
}: {
  data?: DealListResponse
  isLoading: boolean
  page: number
  onPage: (page: number) => void
  filtered: boolean
}) {
  const rows = data?.data
  const meta = data?.meta
  const lastPage = meta?.last_page ?? 1
  const safePage = Math.min(page, lastPage)

  return (
    <>
      {isLoading || (rows?.length ?? 0) > 0 ? (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                <th className="py-3 pr-3 pl-6 font-semibold">Deal</th>
                <th className="px-3 py-3 font-semibold">Current stage</th>
                <th className="px-3 py-3 font-semibold">
                  Stages
                  <span className="sr-only">
                    {" "}
                    (Lead CRM through Collection)
                  </span>
                </th>
                <th className="px-3 py-3 font-semibold">Status</th>
                <th className="py-3 pr-6 pl-3 font-semibold">Imported</th>
              </tr>
            </thead>
            <tbody
              aria-busy={isLoading || undefined}
              className="divide-y divide-border-soft"
            >
              {isLoading
                ? Array.from({ length: 6 }).map((_, index) => (
                    <SkeletonRow key={index} />
                  ))
                : rows?.map((deal) => (
                    <tr key={deal.id} className="hover:bg-background/40">
                      <td className="py-3.5 pr-3 pl-6 font-mono font-semibold text-foreground">
                        <Link
                          href={`/order-tracking/${deal.id}`}
                          className="hover:text-signal"
                        >
                          {deal.deal_number}
                        </Link>
                      </td>
                      <StageCells deal={deal} />
                      <td className="px-3 py-3.5">
                        <StatusChip
                          dot
                          label={DEAL_STATUS_META[deal.status].label}
                          tone={DEAL_STATUS_META[deal.status].tone}
                        />
                      </td>
                      <td className="py-3.5 pr-6 pl-3 text-foreground-2">
                        {dateFull(deal.imported_at ?? undefined)}
                      </td>
                    </tr>
                  ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="p-6">
          <EmptyState
            icon={<Inbox className="size-5" />}
            title={filtered ? "No matching deals" : "No deals yet"}
            description={
              filtered
                ? "Try clearing or adjusting your stage, status, or search filters."
                : "Imported deals will appear here once the pipeline runs."
            }
          />
        </div>
      )}

      {meta ? (
        <div className="flex items-center justify-between border-t border-border-soft px-6 py-3.5 text-xs text-muted-foreground">
          <span>
            Page {safePage} of {lastPage} · {meta.total} total
          </span>
          <div className="flex gap-2">
            <PillButton
              variant="secondary"
              size="sm"
              disabled={safePage <= 1 || isLoading}
              onClick={() => onPage(Math.max(1, safePage - 1))}
            >
              Previous
            </PillButton>
            <PillButton
              variant="secondary"
              size="sm"
              disabled={safePage >= lastPage || isLoading}
              onClick={() => onPage(Math.min(lastPage, safePage + 1))}
            >
              Next
            </PillButton>
          </div>
        </div>
      ) : null}
    </>
  )
}
