"use client"

import * as React from "react"
import Link from "next/link"
import { ChevronLeft, Download, CircleCheck } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { orderTrackingApi } from "@/lib/api/order-tracking"
import { saveBlob, toIsoDate } from "@/lib/order-tracking/download"
import { useUnpaidReport } from "@/lib/order-tracking/queries"
import {
  CERT_2307_LABELS,
  collectionStatusMeta,
  agingState,
} from "@/lib/order-tracking/stages"
import type { UnpaidReportRow } from "@/lib/order-tracking/types"
import { dateFull, dateShort, fmtDec } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"

function peso(amount: string | number): string {
  return `₱${fmtDec(amount, 2)}`
}

export default function UnpaidReportPage() {
  const [asOf, setAsOf] = React.useState(() => toIsoDate(new Date()))
  const report = useUnpaidReport(asOf)
  const { pushToast } = useWorkspace()
  const [downloading, setDownloading] = React.useState(false)

  const rows = report.data?.as_of === asOf ? report.data.data : undefined
  const totalUnpaid = rows?.reduce((sum, row) => sum + Number(row.unpaid), 0)

  async function downloadCsv() {
    setDownloading(true)
    try {
      saveBlob(
        await orderTrackingApi.unpaidReportCsv(asOf),
        `unpaid-report-${asOf}.csv`
      )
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
          title="Unpaid report"
          subtitle={
            rows
              ? `${rows.length} open invoice${rows.length === 1 ? "" : "s"}, ${peso(totalUnpaid ?? 0)} unpaid as of ${dateFull(asOf)}`
              : `As of ${dateFull(asOf)}`
          }
          actions={
            <>
              <input
                type="date"
                aria-label="Report date"
                value={asOf}
                onChange={(event) => {
                  if (event.target.value) setAsOf(event.target.value)
                }}
                className="h-10 rounded-full border border-transparent bg-muted pr-3 pl-4 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15"
              />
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

        {report.error ? (
          <div className="px-6 py-5">
            <Banner
              tone="danger"
              title="Couldn't load the report"
              description={
                report.error.status === 403
                  ? "You don't have permission to view the unpaid report."
                  : report.error.message
              }
              action={
                <PillButton
                  variant="secondary"
                  size="sm"
                  onClick={() => void report.refetch()}
                >
                  Retry
                </PillButton>
              }
            />
          </div>
        ) : !rows ? (
          <div
            aria-busy="true"
            aria-label="Loading the report"
            className="m-6 h-40 animate-pulse rounded-2xl bg-muted"
          />
        ) : rows.length === 0 ? (
          <EmptyState
            compact
            icon={<CircleCheck className="size-5" />}
            title="Every invoice is paid"
            description="No open invoices on the deals you can view."
          />
        ) : (
          <ReportTable rows={rows} />
        )}
      </Panel>
    </div>
  )
}

function ReportTable({ rows }: { rows: UnpaidReportRow[] }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[64rem] text-left text-xs">
        <caption className="sr-only">Unpaid invoices</caption>
        <thead>
          <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
            <th scope="col" className="py-3 pr-3 pl-6 font-semibold">
              Deal
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Invoice
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Due
            </th>
            <th scope="col" className="px-3 py-3 text-right font-semibold">
              Amount due
            </th>
            <th scope="col" className="px-3 py-3 text-right font-semibold">
              Paid
            </th>
            <th scope="col" className="px-3 py-3 text-right font-semibold">
              Unpaid
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              Status
            </th>
            <th scope="col" className="px-3 py-3 font-semibold">
              2307
            </th>
            <th scope="col" className="py-3 pr-6 pl-3 font-semibold">
              Salesman
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border-soft">
          {rows.map((row) => {
            const status = collectionStatusMeta(
              row.status,
              row.unpaid,
              row.cert_2307_status
            )
            const aging = agingState(row.aging)
            return (
              <tr
                key={`${row.deal_id}-${row.invoice_number}`}
                className="align-top hover:bg-background/40"
              >
                <td className="py-3.5 pr-3 pl-6">
                  <Link
                    href={`/order-tracking/${row.deal_id}`}
                    className="font-medium text-signal hover:underline"
                  >
                    {row.deal_number}
                  </Link>
                  <span className="mt-0.5 block text-muted-foreground">
                    {row.customer ?? "Client not recorded"}
                  </span>
                </td>
                <td className="px-3 py-3.5 font-mono text-foreground-2">
                  {row.document_type === "wr" ? "WR" : "SI"}{" "}
                  {row.invoice_number}
                  <span className="mt-0.5 block font-sans text-muted-foreground">
                    {dateShort(row.sales_date)}
                  </span>
                </td>
                <td className="px-3 py-3.5 text-foreground-2">
                  {dateShort(row.due_date)}
                  {aging ? (
                    <span
                      className={
                        aging.tone === "danger"
                          ? "mt-0.5 block text-danger"
                          : "mt-0.5 block text-muted-foreground"
                      }
                    >
                      {aging.label}
                    </span>
                  ) : null}
                </td>
                <td className="px-3 py-3.5 text-right font-mono text-foreground-2 tabular-nums">
                  {peso(row.credit_amount)}
                </td>
                <td className="px-3 py-3.5 text-right font-mono text-foreground-2 tabular-nums">
                  {peso(row.paid)}
                </td>
                <td className="px-3 py-3.5 text-right font-mono font-semibold text-foreground tabular-nums">
                  {peso(row.unpaid)}
                </td>
                <td className="px-3 py-3.5">
                  <StatusChip dot tone={status.tone} label={status.label} />
                </td>
                <td className="px-3 py-3.5 text-foreground-2">
                  {CERT_2307_LABELS[row.cert_2307_status]}
                </td>
                <td className="py-3.5 pr-6 pl-3 text-foreground-2">
                  {row.salesman ?? "Not recorded"}
                  {row.remarks ? (
                    <span className="mt-0.5 block break-words text-muted-foreground">
                      {row.remarks}
                    </span>
                  ) : null}
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )
}
