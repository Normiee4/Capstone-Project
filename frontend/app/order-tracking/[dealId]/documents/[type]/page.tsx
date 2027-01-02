"use client"

import * as React from "react"
import Link from "next/link"
import { useParams } from "next/navigation"
import { ChevronLeft, FileSearch, Printer } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PillButton,
} from "@/components/ui/workspace-ui"
import { useAuth } from "@/lib/auth"
import { useDocument } from "@/lib/order-tracking/queries"
import type {
  PrintableDocument,
  PrintableDocumentType,
  SalesInvoiceTotals,
  WarrantyReceiptTotals,
} from "@/lib/order-tracking/types"
import { dateFull } from "@/lib/workspace/format"

const TITLES: Record<PrintableDocumentType, string> = {
  "sales-invoice": "Sales invoice",
  "delivery-receipt": "Delivery receipt",
  "warranty-receipt": "Warranty receipt",
}

// Fixed terms printed on the DR and WR (spec OT-IV-13). The exact wording is
// for iFixz to confirm.
const RELEASE_TERMS = [
  "Items carry a one-year limited warranty from the date of delivery.",
  "Items may be changed within seven days of delivery.",
]

// Only the printed document shows on paper, not the app around it.
const PRINT_CSS = `
@media print {
  body * { visibility: hidden; }
  html, body { background: white !important; }
  #printable-document, #printable-document * { visibility: visible; }
  #printable-document .print-blank, #printable-document .print-blank * { visibility: hidden; }
  #printable-document { position: absolute; inset: 0 auto auto 0; width: 100%; max-width: none; border: 0; border-radius: 0; box-shadow: none; padding: 0; }
}
`

function isDocumentType(value: string): value is PrintableDocumentType {
  return value in TITLES
}

export default function DocumentPage() {
  const { dealId, type } = useParams<{ dealId: string; type: string }>()
  const { isLoading: authLoading } = useAuth()
  const documentType: PrintableDocumentType = isDocumentType(type)
    ? type
    : "sales-invoice"
  const query = useDocument(isDocumentType(type) ? dealId : "", documentType)
  // Some sales invoices go on pre-printed forms that already have the header.
  const [withHeader, setWithHeader] = React.useState(true)

  const back = (
    <Link
      href={`/order-tracking/${dealId}`}
      className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
    >
      <ChevronLeft aria-hidden="true" className="size-4" />
      Back to the deal
    </Link>
  )

  if (!isDocumentType(type) || query.error?.status === 404) {
    return (
      <div className="space-y-6">
        {back}
        <Panel>
          <EmptyState
            icon={<FileSearch className="size-5" />}
            title="No such document"
            description="This deal does not have this document. Issue the invoice first, or open the document its invoice came with."
          />
        </Panel>
      </div>
    )
  }

  if (query.error) {
    return (
      <div className="space-y-6">
        {back}
        <Banner
          tone="danger"
          title="Couldn't load the document"
          description={
            query.error.status === 403
              ? "You don't have permission to view this deal."
              : query.error.message
          }
        />
      </div>
    )
  }

  const printable = query.data

  return (
    <div className="space-y-6">
      <style>{PRINT_CSS}</style>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {back}
        <div className="flex flex-wrap items-center gap-3">
          {documentType === "sales-invoice" ? (
            <label className="flex items-center gap-2 text-sm text-foreground-2">
              <input
                type="checkbox"
                checked={withHeader}
                onChange={(event) => setWithHeader(event.target.checked)}
                className="accent-signal"
              />
              Print the header
            </label>
          ) : null}
          <PillButton
            size="sm"
            disabled={!printable}
            onClick={() => window.print()}
          >
            <Printer aria-hidden="true" className="size-3.5" />
            Print
          </PillButton>
        </div>
      </div>

      {authLoading || !printable ? (
        <div
          aria-busy="true"
          aria-label="Loading the document"
          className="mx-auto h-[60vh] max-w-3xl animate-pulse rounded-2xl bg-muted"
        />
      ) : (
        <DocumentSheet document={printable} withHeader={withHeader} />
      )}
    </div>
  )
}

function DocumentSheet({
  document,
  withHeader,
}: {
  document: PrintableDocument
  withHeader: boolean
}) {
  const type = document.document_type
  const withPrices = type !== "delivery-receipt"
  const client = document.client

  const facts: [string, string | null][] = [
    ["Sold to", client.name],
    ["Address", client.address],
    ["Contact", [client.contact, client.phone].filter(Boolean).join(", ")],
    ["TIN", client.tin],
    ["Terms", document.terms],
    ["Sales agent", document.sales_agent],
    [
      type === "sales-invoice" ? "DR number" : "Invoice number",
      type === "sales-invoice" ? document.dr_number : document.invoice_number,
    ],
    ["Remarks", document.sale_remark],
  ]

  return (
    <article
      id="printable-document"
      className="mx-auto max-w-3xl space-y-6 rounded-xl border border-border-soft bg-white p-5 text-sm text-neutral-900 shadow-sm sm:p-8"
    >
      {/* Without the header the space stays blank, so the rest lines up with a pre-printed form. */}
      <header
        className={
          withHeader
            ? "flex flex-wrap items-start justify-between gap-4 border-b border-neutral-300 pb-4"
            : "print-blank invisible flex flex-wrap items-start justify-between gap-4 pb-4"
        }
      >
        <h1 className="text-xl font-semibold tracking-wide uppercase">
          {TITLES[type]}
        </h1>
        <dl className="text-right">
          <div>
            <dt className="inline text-neutral-500">No. </dt>
            <dd className="inline font-mono font-semibold">
              {document.number}
            </dd>
          </div>
          <div>
            <dt className="inline text-neutral-500">Date </dt>
            <dd className="inline">{dateFull(document.date)}</dd>
          </div>
        </dl>
      </header>

      <dl className="grid grid-cols-1 gap-x-8 gap-y-2 sm:grid-cols-2">
        {facts.map(([label, value]) => (
          <div key={label} className="flex gap-2">
            <dt className="w-28 shrink-0 text-neutral-500">{label}</dt>
            <dd className="min-w-0 break-words">{value || "—"}</dd>
          </div>
        ))}
      </dl>

      <div className="overflow-x-auto">
        <table className="w-full min-w-[32rem] border-collapse text-left">
          <thead>
            <tr className="border-y border-neutral-300 text-xs text-neutral-500 uppercase">
              <th className="py-2 pr-2 font-medium">#</th>
              <th className="py-2 pr-2 font-medium">Item code</th>
              <th className="py-2 pr-2 font-medium">Description</th>
              <th className="py-2 pr-2 text-right font-medium">Qty</th>
              {withPrices ? (
                <>
                  <th className="py-2 pr-2 text-right font-medium">
                    Unit price
                  </th>
                  <th className="py-2 text-right font-medium">Amount</th>
                </>
              ) : null}
            </tr>
          </thead>
          <tbody>
            {document.items.map((item) => (
              <tr
                key={item.line_no}
                className="border-b border-neutral-200 align-top"
              >
                <td className="py-2 pr-2">{item.line_no}</td>
                <td className="py-2 pr-2 font-mono text-xs">
                  {item.item_code ?? "—"}
                </td>
                <td className="py-2 pr-2">
                  {item.description}
                  {item.serials.length > 0 ? (
                    <p className="mt-0.5 font-mono text-xs text-neutral-500">
                      S/N: {item.serials.join(", ")}
                    </p>
                  ) : null}
                </td>
                <td className="py-2 pr-2 text-right tabular-nums">
                  {item.quantity}
                </td>
                {withPrices ? (
                  <>
                    <td className="py-2 pr-2 text-right tabular-nums">
                      {item.unit_price}
                    </td>
                    <td className="py-2 text-right tabular-nums">
                      {item.amount}
                    </td>
                  </>
                ) : null}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {type === "sales-invoice" && document.totals ? (
        <Totals
          rows={salesInvoiceRows(document.totals as SalesInvoiceTotals)}
        />
      ) : null}
      {type === "warranty-receipt" && document.totals ? (
        <Totals rows={warrantyRows(document.totals as WarrantyReceiptTotals)} />
      ) : null}

      {type !== "sales-invoice" ? (
        <section className="space-y-1 text-xs text-neutral-600">
          <h2 className="font-semibold text-neutral-900">Terms</h2>
          {RELEASE_TERMS.map((term) => (
            <p key={term}>{term}</p>
          ))}
        </section>
      ) : null}

      <footer className="grid grid-cols-2 gap-8 pt-8 text-xs text-neutral-500">
        <p className="border-t border-neutral-400 pt-1">Released by</p>
        <p className="border-t border-neutral-400 pt-1">
          Received in good condition by
        </p>
      </footer>
    </article>
  )
}

function salesInvoiceRows(totals: SalesInvoiceTotals): [string, string][] {
  return [
    ["VATable sales", totals.vatable_sales],
    ["VAT-exempt sales", totals.vat_exempt_sales],
    ["Zero-rated sales", totals.zero_rated_sales],
    ["VAT amount", totals.vat_amount],
    ["Total sales, VAT inclusive", totals.total_sales],
    ["Less VAT", totals.less_vat],
    ["Amount net of VAT", totals.net_of_vat],
    ["Less withholding tax", totals.withholding_amount],
    ["Total amount due", totals.amount_due],
  ]
}

function warrantyRows(totals: WarrantyReceiptTotals): [string, string][] {
  return [
    ["Grand total", totals.grand_total],
    ["Less VAT", totals.less_vat],
    ["Total, VAT inclusive", totals.payable],
    ["Less withholding tax", totals.withholding_amount],
    ["Total amount due", totals.amount_due],
  ]
}

function Totals({ rows }: { rows: [string, string][] }) {
  return (
    <dl className="ml-auto w-full max-w-xs space-y-1">
      {rows.map(([label, value], index) => (
        <div
          key={label}
          className={
            index === rows.length - 1
              ? "flex justify-between border-t border-neutral-300 pt-1 font-semibold"
              : "flex justify-between"
          }
        >
          <dt className="text-neutral-600">{label}</dt>
          <dd className="tabular-nums">{value}</dd>
        </div>
      ))}
    </dl>
  )
}
