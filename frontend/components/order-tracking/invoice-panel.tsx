"use client"

import * as React from "react"
import Link from "next/link"
import { FileText, Printer } from "lucide-react"
import {
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { useLookup } from "@/lib/order-tracking/queries"
import { STAGE_STATUS_META } from "@/lib/order-tracking/stages"
import type {
  DealDetail,
  SalesInvoice,
  StageDetail,
} from "@/lib/order-tracking/types"
import { dateShort } from "@/lib/workspace/format"
import { InvoiceAmounts } from "./invoice-amounts"
import { InvoiceModal } from "./invoice-modal"

interface Props {
  dealId: string
  deal: DealDetail
  invoiceStage: StageDetail | undefined
  canInvoice: boolean
  stagePending: boolean
}

export function InvoicePanel({
  dealId,
  deal,
  invoiceStage,
  canInvoice,
  stagePending,
}: Props) {
  const [open, setOpen] = React.useState(false)

  const status = invoiceStage?.status ?? "not_started"
  const meta = STAGE_STATUS_META[status]
  const invoice = deal.sales_invoice
  const stageOpen = status === "in_progress" || status === "partial"
  const remarks = deal.accounting_review?.remarks

  return (
    <Panel>
      <PanelHeader
        title={
          invoice?.document_type === "wr" ? "Warranty receipt" : "Sales invoice"
        }
        subtitle={
          invoice
            ? `${invoice.invoice_number}${invoice.dr_number ? ` with ${invoice.dr_number}` : ""}, dated ${dateShort(invoice.si_date)}`
            : "No invoice yet"
        }
        actions={<StatusChip dot tone={meta.tone} label={meta.label} />}
      />

      {canInvoice && !invoice ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          <PillButton
            size="sm"
            disabled={!stageOpen || stagePending}
            title={
              stagePending
                ? "Checking your Invoicing stage assignment…"
                : stageOpen
                  ? undefined
                  : "Invoicing must be in progress"
            }
            onClick={() => setOpen(true)}
          >
            New invoice
          </PillButton>
        </div>
      ) : null}

      {invoice ? (
        <>
          <PrintLinks dealId={dealId} invoice={invoice} />
          <InvoiceDetails invoice={invoice} />
        </>
      ) : (
        <EmptyState
          compact
          icon={<FileText className="size-5" />}
          title="No invoice yet"
          description={
            stageOpen
              ? "Choose the payment terms and taxes, then issue the invoice."
              : "You can invoice this deal once the earlier steps are done."
          }
        />
      )}

      {!invoice && remarks ? (
        <div className="border-t border-border-soft px-6 py-4">
          <h3 className="text-xs font-medium text-muted-foreground">
            Remarks from Accounting
          </h3>
          <p className="mt-1 text-sm leading-relaxed break-words whitespace-pre-wrap text-foreground">
            {remarks}
          </p>
        </div>
      ) : null}

      {open ? (
        <InvoiceModal
          dealId={dealId}
          serviceOnly={deal.accounting_review?.service_only ?? false}
          onClose={() => setOpen(false)}
        />
      ) : null}
    </Panel>
  )
}

function PrintLinks({
  dealId,
  invoice,
}: {
  dealId: string
  invoice: SalesInvoice
}) {
  const links =
    invoice.document_type === "wr"
      ? [{ type: "warranty-receipt", label: "Print warranty receipt" }]
      : [
          { type: "sales-invoice", label: "Print sales invoice" },
          { type: "delivery-receipt", label: "Print delivery receipt" },
        ]

  return (
    <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
      {links.map((link) => (
        <Link
          key={link.type}
          href={`/order-tracking/${dealId}/documents/${link.type}`}
          target="_blank"
          className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
        >
          <Printer aria-hidden="true" className="size-3.5" />
          {link.label}
        </Link>
      ))}
    </div>
  )
}

function InvoiceDetails({ invoice }: { invoice: SalesInvoice }) {
  const modes = useLookup("payment-modes")
  const terms = useLookup("payment-terms", { kind: "client" })
  const vats = useLookup("vat-types")
  // Lookups list active rows only, so an old choice may have no name.
  const nameOf = (
    lookup: typeof modes,
    id: number | null,
    none = "Not recorded"
  ) =>
    id == null
      ? none
      : lookup.isPending
        ? "Loading…"
        : (lookup.data?.find((item) => item.id === id)?.name ?? `No. ${id}`)

  const rows: [string, string][] = [
    ["Payment mode", nameOf(modes, invoice.payment_mode_id)],
    ["Client payment term", nameOf(terms, invoice.payment_term_id, "None")],
    ["VAT type", nameOf(vats, invoice.vat_type_id)],
    [
      "Sale category",
      invoice.sale_category === null
        ? "Not recorded"
        : `${invoice.sale_category === "products" ? "Products" : "Services"}${invoice.is_government ? ", government" : ""}`,
    ],
  ]

  return (
    <div className="space-y-5 px-6 py-5">
      <dl className="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
        {rows.map(([label, value]) => (
          <div key={label}>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 text-sm text-foreground">{value}</dd>
          </div>
        ))}
      </dl>
      <InvoiceAmounts amounts={invoice} />
    </div>
  )
}
