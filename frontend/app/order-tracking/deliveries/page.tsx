"use client"

import * as React from "react"
import Link from "next/link"
import { ChevronLeft, ChevronRight, Download, Truck } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { orderTrackingApi } from "@/lib/api/order-tracking"
import { useDeliveryBoard } from "@/lib/order-tracking/queries"
import type { DeliveryBoardRow } from "@/lib/order-tracking/types"
import { dateFull } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"

function toIsoDate(date: Date): string {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
  return local.toISOString().slice(0, 10)
}

function shiftDay(iso: string, days: number): string {
  const [year, month, day] = iso.split("-").map(Number)
  return toIsoDate(new Date(year, month - 1, day + days))
}

export default function DeliveryBoardPage() {
  const [date, setDate] = React.useState(() => toIsoDate(new Date()))
  const board = useDeliveryBoard(date)
  const { pushToast } = useWorkspace()
  const [downloading, setDownloading] = React.useState(false)

  const rows = board.data?.date === date ? board.data.data : undefined

  async function downloadCsv() {
    setDownloading(true)
    try {
      const blob = await orderTrackingApi.deliveryBoardCsv(date)
      const url = URL.createObjectURL(blob)
      const link = document.createElement("a")
      link.href = url
      link.download = `delivery-board-${date}.csv`
      link.click()
      URL.revokeObjectURL(url)
    } catch (error) {
      pushToast({
        tone: "danger",
        title: "Couldn't download the CSV",
        detail: (error as Error).message,
      })
    } finally {
      setDownloading(false)
    }
  }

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
          title="Delivery board"
          subtitle={dateFull(date)}
          actions={
            <>
              <div className="flex items-center gap-1">
                <PillButton
                  variant="ghost"
                  size="sm"
                  aria-label="Previous day"
                  onClick={() => setDate(shiftDay(date, -1))}
                >
                  <ChevronLeft aria-hidden="true" className="size-4" />
                </PillButton>
                <input
                  type="date"
                  aria-label="Board date"
                  value={date}
                  onChange={(event) => {
                    if (event.target.value) setDate(event.target.value)
                  }}
                  className="h-9 rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                />
                <PillButton
                  variant="ghost"
                  size="sm"
                  aria-label="Next day"
                  onClick={() => setDate(shiftDay(date, 1))}
                >
                  <ChevronRight aria-hidden="true" className="size-4" />
                </PillButton>
              </div>
              <PillButton
                variant="secondary"
                size="sm"
                disabled={downloading || !rows?.length}
                onClick={() => void downloadCsv()}
              >
                <Download aria-hidden="true" className="size-3.5" />
                {downloading ? "Downloading…" : "Download CSV"}
              </PillButton>
            </>
          }
        />

        {board.error ? (
          <div className="px-6 py-5">
            <Banner
              tone="danger"
              title="Couldn't load the board"
              description={
                board.error.status === 403
                  ? "You don't have permission to view deliveries."
                  : board.error.message
              }
              action={
                <PillButton
                  variant="secondary"
                  size="sm"
                  onClick={() => void board.refetch()}
                >
                  Retry
                </PillButton>
              }
            />
          </div>
        ) : !rows ? (
          <div
            aria-busy="true"
            aria-label="Loading the board"
            className="m-6 h-40 animate-pulse rounded-lg bg-muted"
          />
        ) : rows.length === 0 ? (
          <EmptyState
            compact
            icon={<Truck className="size-5" />}
            title="No deliveries on this day"
            description="Deliveries show here once Delivery schedules them for this date."
          />
        ) : (
          <BoardTable rows={rows} />
        )}
      </Panel>
    </div>
  )
}

function BoardTable({ rows }: { rows: DeliveryBoardRow[] }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[56rem] text-left text-xs">
        <caption className="sr-only">Deliveries for the day</caption>
        <thead>
          <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
            <th scope="col" className="py-3 pr-3 pl-6 font-semibold">
              Slot
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Deal
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Address
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Crew
            </th>
            <th scope="col" className="px-3 py-3 text-right font-semibold">
              Boxes
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Payment
            </th>
            <th scope="col" className="py-3 pr-6 pl-3 font-semibold">
              Status
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border-soft">
          {rows.map((row) => (
            <tr
              key={row.delivery_id}
              className="align-top hover:bg-background/40"
            >
              <td className="py-3.5 pr-3 pl-6 font-mono text-foreground-2">
                {row.slot}
              </td>
              <td className="px-3 py-3.5">
                <Link
                  href={`/order-tracking/${row.deal_id}`}
                  className="font-medium text-signal hover:underline"
                >
                  {row.deal_number}
                </Link>
                <span className="mt-0.5 block text-muted-foreground">
                  {row.client_name ?? "Client not recorded"}
                </span>
              </td>
              <td className="max-w-64 px-3 py-3.5 break-words text-foreground-2">
                {row.address}
                {row.remarks ? (
                  <span className="mt-0.5 block text-muted-foreground">
                    {row.remarks}
                  </span>
                ) : null}
              </td>
              <td className="px-3 py-3.5 text-foreground-2">
                {row.personnel.join(", ")}
                {row.vehicle_type ? (
                  <span className="mt-0.5 block text-muted-foreground">
                    {row.vehicle_type}
                  </span>
                ) : null}
              </td>
              <td className="px-3 py-3.5 text-right font-mono text-foreground-2 tabular-nums">
                {row.box_count}
              </td>
              <td className="px-3 py-3.5 text-foreground-2">
                {row.payment_mode ?? "Not recorded"}
                {row.invoice_number ? (
                  <span className="mt-0.5 block font-mono text-muted-foreground">
                    {row.document_type === "wr" ? "WR" : "SI"}{" "}
                    {row.invoice_number}
                  </span>
                ) : null}
              </td>
              <td className="py-3.5 pr-6 pl-3">
                <StatusChip
                  dot
                  tone={row.status === "delivered" ? "ok" : "signal"}
                  label={row.status === "delivered" ? "Delivered" : "Scheduled"}
                />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
