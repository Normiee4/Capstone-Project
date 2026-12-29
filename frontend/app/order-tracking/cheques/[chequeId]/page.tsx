"use client"

import Link from "next/link"
import { useParams } from "next/navigation"
import { ChevronLeft, Printer } from "lucide-react"
import { Banner, PillButton } from "@/components/ui/workspace-ui"
import { usePrintCheque } from "@/lib/order-tracking/queries"
import type { PrintableCheque } from "@/lib/order-tracking/types"
import { dateFull, fmtDec } from "@/lib/workspace/format"

// Only the cheque shows on paper, not the app around it.
const PRINT_CSS = `
@media print {
  body * { visibility: hidden; }
  html, body { background: white !important; }
  #printable-cheque, #printable-cheque * { visibility: visible; }
  #printable-cheque { position: absolute; inset: 0 auto auto 0; width: 100%; max-width: none; border: 0; border-radius: 0; box-shadow: none; }
}
`

export default function ChequePrintPage() {
  const { chequeId } = useParams<{ chequeId: string }>()
  const query = usePrintCheque(chequeId)
  const cheque = query.data

  const back = (
    <Link
      href="/order-tracking"
      className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
    >
      <ChevronLeft aria-hidden="true" className="size-4" />
      All deals
    </Link>
  )

  if (query.error) {
    return (
      <div className="space-y-6">
        {back}
        <Banner
          tone="danger"
          title="Couldn't load the cheque"
          description={
            query.error.status === 404
              ? "This cheque does not exist."
              : query.error.status === 403
                ? "You don't have permission to view this cheque."
                : query.error.message
          }
        />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <style>{PRINT_CSS}</style>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {back}
        <PillButton size="sm" disabled={!cheque} onClick={() => window.print()}>
          <Printer aria-hidden="true" className="size-3.5" />
          Print cheque
        </PillButton>
      </div>
      {!cheque ? (
        <div
          aria-busy="true"
          aria-label="Loading the cheque"
          className="mx-auto h-64 max-w-3xl animate-pulse rounded-2xl bg-muted"
        />
      ) : (
        <ChequeSheet cheque={cheque} />
      )}
    </div>
  )
}

function ChequeSheet({ cheque }: { cheque: PrintableCheque }) {
  return (
    <article
      id="printable-cheque"
      className="mx-auto max-w-3xl space-y-6 rounded-xl border border-neutral-300 bg-white p-6 text-sm text-neutral-900 shadow-sm sm:p-8"
    >
      <header className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <p className="text-xs text-neutral-500">Bank</p>
          <p className="font-medium">{cheque.bank ?? "Not recorded"}</p>
        </div>
        <dl className="text-right">
          <div>
            <dt className="inline text-neutral-500">No. </dt>
            <dd className="inline font-mono font-semibold">
              {cheque.cheque_number}
            </dd>
          </div>
          <div>
            <dt className="inline text-neutral-500">Date </dt>
            <dd className="inline">{dateFull(cheque.cheque_date)}</dd>
          </div>
        </dl>
      </header>

      <div className="flex flex-wrap items-end justify-between gap-4 border-b border-neutral-300 pb-2">
        <p className="min-w-0">
          <span className="block text-xs text-neutral-500">
            Pay to the order of
          </span>
          <span className="text-base font-semibold break-words">
            {cheque.payee ?? "Payee not recorded"}
          </span>
        </p>
        <p className="font-mono text-lg font-semibold tabular-nums">
          ₱{fmtDec(cheque.amount, 2)}
        </p>
      </div>

      <p className="border-b border-neutral-300 pb-2 font-medium tracking-wide break-words">
        {cheque.amount_in_words}
      </p>

      <footer className="flex flex-wrap justify-between gap-4 text-xs text-neutral-500">
        <span>PO {cheque.po_number}</span>
        <span>Prepared by {cheque.created_by.name}</span>
      </footer>
    </article>
  )
}
