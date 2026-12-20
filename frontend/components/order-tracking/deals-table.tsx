"use client"

import Link from "next/link"
import { ChevronRight, Inbox } from "lucide-react"
import { cn } from "@/lib/utils"
import { EmptyState, PillButton } from "@/components/ui/workspace-ui"
import {
  DEAL_STATUS_META,
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
  focusStage,
  isFinished,
  stageOf,
} from "@/lib/order-tracking/stages"
import { dateFull } from "@/lib/workspace/format"
import type { DealListItem, DealListResponse } from "@/lib/order-tracking/types"
import { StageNode } from "./stage-node"

// Deal, current step, one column per stage, chevron.
const COLUMN_COUNT = STAGE_ORDER.length + 3

function SkeletonRow() {
  return (
    <tr>
      <td colSpan={COLUMN_COUNT} className="px-6 py-4">
        <div className="h-8 animate-pulse rounded bg-muted" />
      </td>
    </tr>
  )
}

function CurrentStep({ deal }: { deal: DealListItem }) {
  const key = focusStage(deal.stages)
  const status = stageOf(deal.stages, key)?.status ?? "not_started"
  const open = deal.status === "active"

  return (
    <>
      <span
        className={cn(
          "block text-sm font-semibold",
          deal.status === "cancelled"
            ? "text-danger-text"
            : deal.status === "completed"
              ? "text-success-text"
              : "text-foreground"
        )}
      >
        {open ? STAGE_LABELS[key] : DEAL_STATUS_META[deal.status].label}
      </span>
      {open ? (
        <span
          className={cn(
            "mt-0.5 block text-xs",
            status === "returned" ? "text-warn-text" : "text-muted-foreground"
          )}
        >
          Step {STAGE_ORDER.indexOf(key) + 1} of {STAGE_ORDER.length},{" "}
          {STAGE_STATUS_META[status].label.toLowerCase()}
        </span>
      ) : null}
      {/* Below xl the stage columns are hidden and this bar replaces them. */}
      <span aria-hidden="true" className="mt-2 flex max-w-48 gap-1 xl:hidden">
        {STAGE_ORDER.map((stage) => (
          <span
            key={stage}
            className={cn(
              "h-1.5 flex-1 rounded-full",
              isFinished(stageOf(deal.stages, stage)?.status)
                ? "bg-success"
                : open && stage === key
                  ? status === "returned"
                    ? "bg-warn"
                    : "bg-signal"
                  : "bg-border"
            )}
          />
        ))}
      </span>
    </>
  )
}

function DealRow({ deal }: { deal: DealListItem }) {
  return (
    <tr className="group relative transition-colors hover:bg-surface-warm">
      <td className="py-4 pr-3 pl-6">
        {/* The link covers the whole row, so any click opens the deal. */}
        <Link
          href={`/order-tracking/${deal.id}`}
          className="text-sm font-semibold whitespace-nowrap text-foreground group-hover:text-signal after:absolute after:inset-0"
        >
          {deal.deal_number}
        </Link>
        {deal.client_name ? (
          <span className="mt-0.5 block text-xs wrap-anywhere text-foreground-2">
            {deal.client_name}
          </span>
        ) : null}
        <span className="mt-0.5 block text-xs text-muted-foreground">
          {dateFull(deal.imported_at ?? undefined)}
        </span>
      </td>
      <td className="px-3 py-4">
        <CurrentStep deal={deal} />
      </td>
      {STAGE_ORDER.map((key) => (
        <td
          key={key}
          className={cn(
            "hidden py-4 xl:table-cell",
            deal.status === "cancelled" && "opacity-50"
          )}
        >
          <StageNode stages={deal.stages} stageKey={key} size="sm" />
          <span className="sr-only">
            {
              STAGE_STATUS_META[
                stageOf(deal.stages, key)?.status ?? "not_started"
              ].label
            }
          </span>
        </td>
      ))}
      <td className="py-4 pr-5 pl-2">
        <ChevronRight
          aria-hidden="true"
          className="ml-auto size-4 text-muted-foreground group-hover:text-signal"
        />
      </td>
    </tr>
  )
}

export function DealsTable({
  data,
  isLoading,
  page,
  onPage,
  filtered,
  onClear,
}: {
  data?: DealListResponse
  isLoading: boolean
  page: number
  onPage: (page: number) => void
  filtered: boolean
  onClear?: () => void
}) {
  const rows = data?.data
  const meta = data?.meta
  const lastPage = meta?.last_page ?? 1
  const safePage = Math.min(page, lastPage)

  return (
    <>
      {isLoading || (rows?.length ?? 0) > 0 ? (
        <div className="overflow-x-auto">
          <table className="w-full text-left">
            <thead>
              <tr className="border-b border-border-soft bg-background/40 text-xs text-muted-foreground">
                <th scope="col" className="py-3 pr-3 pl-6 font-semibold">
                  Deal
                </th>
                <th scope="col" className="px-3 py-3 font-semibold">
                  Current step
                </th>
                {STAGE_ORDER.map((key) => (
                  <th
                    key={key}
                    scope="col"
                    className="hidden w-[8.5%] py-3 text-center font-semibold xl:table-cell"
                  >
                    {STAGE_LABELS[key]}
                  </th>
                ))}
                <th scope="col" className="w-10">
                  <span className="sr-only">Open deal</span>
                </th>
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
                : rows?.map((deal) => <DealRow key={deal.id} deal={deal} />)}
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
                ? "No deal matches this search and status."
                : "Deals imported from the CRM will appear here."
            }
            action={
              filtered && onClear ? (
                <PillButton variant="secondary" size="sm" onClick={onClear}>
                  Show all deals
                </PillButton>
              ) : undefined
            }
          />
        </div>
      )}

      {meta && meta.total > 0 ? (
        <div className="flex min-h-14 items-center justify-between border-t border-border-soft px-6 py-2.5 text-xs text-muted-foreground">
          <span>
            {meta.total} deal{meta.total === 1 ? "" : "s"}
            {lastPage > 1 ? `, page ${safePage} of ${lastPage}` : ""}
          </span>
          {lastPage > 1 ? (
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
          ) : null}
        </div>
      ) : null}
    </>
  )
}
