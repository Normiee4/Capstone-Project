"use client"

import { Banner, PillButton, StatusChip } from "@/components/ui/workspace-ui"
import { useReceivingReports } from "@/lib/order-tracking/queries"
import { RR_STATUS_META } from "@/lib/order-tracking/stages"
import { dateTime, fmtDec } from "@/lib/workspace/format"

export function ReceivingReports({
  dealId,
  onContinue,
}: {
  dealId: string
  // Missing when the user can't receive stock.
  onContinue?: (poNumber: string) => void
}) {
  const reports = useReceivingReports(dealId)

  if (reports.isPending || reports.data?.length === 0) return null

  return (
    <section className="border-t border-border-soft px-6 py-5">
      <h3 className="text-xs font-medium text-muted-foreground">
        Receiving reports
      </h3>
      {reports.isError ? (
        <div className="mt-2">
          <Banner
            tone="danger"
            title="Receiving reports unavailable"
            description="The reports of this deal could not be loaded."
            action={
              <PillButton
                variant="secondary"
                size="sm"
                onClick={() => void reports.refetch()}
              >
                Retry
              </PillButton>
            }
          />
        </div>
      ) : (
        <ul className="mt-1 divide-y divide-border-soft">
          {reports.data.map((report) => (
            <li key={report.rr_id} className="space-y-2 py-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-mono text-sm font-medium text-foreground">
                    {report.rr_number}
                  </span>
                  <StatusChip dot {...RR_STATUS_META[report.status]} />
                </div>
                {report.status === "active" && onContinue ? (
                  <PillButton
                    variant="secondary"
                    size="sm"
                    onClick={() => onContinue(report.po_number)}
                  >
                    Continue
                  </PillButton>
                ) : null}
              </div>
              <p className="text-xs text-muted-foreground">
                {report.po_number}
                {report.supplier_invoice_number
                  ? `, supplier SI ${report.supplier_invoice_number}`
                  : ""}
                {report.dr_number ? `, DR ${report.dr_number}` : ""}
                {report.posted_at ? `, ${dateTime(report.posted_at)}` : ""}
              </p>
              <ul className="space-y-1 text-xs">
                {report.items.map((item) => (
                  <li
                    key={item.rr_item_id}
                    className="flex flex-wrap justify-between gap-x-4"
                  >
                    <span className="min-w-0 break-words text-foreground">
                      {item.quantity_received} × {item.product_name}
                      {item.serials.length > 0 ? (
                        <span className="block font-mono break-all text-muted-foreground">
                          S/N {item.serials.join(", ")}
                        </span>
                      ) : null}
                    </span>
                    <span className="font-mono text-foreground-2 tabular-nums">
                      ₱{fmtDec(item.total, 2)}
                    </span>
                  </li>
                ))}
              </ul>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
