"use client"

import Link from "next/link"
import { useParams } from "next/navigation"
import { ChevronLeft, PackageX, Printer } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PillButton,
} from "@/components/ui/workspace-ui"
import { useDeliveryStickers } from "@/lib/order-tracking/queries"
import type { DeliverySticker } from "@/lib/order-tracking/types"

// Only the stickers show on paper, one per page. The screen grid is turned off,
// since a wide (landscape) page would match md:grid-cols-2 and pair them up.
const PRINT_CSS = `
@media print {
  body * { visibility: hidden; }
  html, body { background: white !important; }
  #printable-stickers, #printable-stickers * { visibility: visible; }
  #printable-stickers { display: block; position: absolute; inset: 0 auto auto 0; width: 100%; }
  #printable-stickers > article { break-after: page; break-inside: avoid; border-radius: 0; box-shadow: none; }
}
`

export default function StickersPage() {
  const { dealId } = useParams<{ dealId: string }>()
  const query = useDeliveryStickers(dealId)
  const sheet = query.data

  const back = (
    <Link
      href={`/order-tracking/${dealId}`}
      className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
    >
      <ChevronLeft aria-hidden="true" className="size-4" />
      Back to the deal
    </Link>
  )

  if (query.error) {
    return (
      <div className="space-y-6">
        {back}
        <Banner
          tone="danger"
          title="Couldn't load the stickers"
          description={
            query.error.status === 403
              ? "You don't have permission to view this deal."
              : query.error.message
          }
        />
      </div>
    )
  }

  if (sheet === null) {
    return (
      <div className="space-y-6">
        {back}
        <Panel>
          <EmptyState
            icon={<PackageX className="size-5" />}
            title="No delivery yet"
            description="Schedule the delivery first. Its box count decides how many stickers print."
          />
        </Panel>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <style>{PRINT_CSS}</style>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {back}
        <PillButton size="sm" disabled={!sheet} onClick={() => window.print()}>
          <Printer aria-hidden="true" className="size-3.5" />
          Print {sheet ? `${sheet.box_count} ` : ""}sticker
          {sheet?.box_count === 1 ? "" : "s"}
        </PillButton>
      </div>

      {!sheet ? (
        <div
          aria-busy="true"
          aria-label="Loading the stickers"
          className="h-64 animate-pulse rounded-2xl bg-muted"
        />
      ) : (
        <div
          id="printable-stickers"
          className="grid grid-cols-1 gap-4 md:grid-cols-2"
        >
          {sheet.stickers.map((sticker) => (
            <Sticker
              key={sticker.sequence}
              sticker={sticker}
              dealNumber={sheet.deal_number}
            />
          ))}
        </div>
      )}
    </div>
  )
}

function Sticker({
  sticker,
  dealNumber,
}: {
  sticker: DeliverySticker
  dealNumber: string
}) {
  const rows: [string, string][] = [
    ["To", sticker.to ?? "Not recorded"],
    ["Where", sticker.where],
    [
      sticker.document_type === "wr" ? "WR" : "SI",
      sticker.invoice_number ?? "No invoice",
    ],
    ["From", sticker.from ?? "Not recorded"],
  ]

  return (
    <article className="space-y-4 rounded-xl border border-neutral-300 bg-white p-5 text-sm text-neutral-900 shadow-sm">
      <header className="flex items-start justify-between gap-4 border-b border-neutral-300 pb-3">
        <div>
          <p className="text-xs text-neutral-500">Deal</p>
          <p className="font-mono font-semibold">{dealNumber}</p>
        </div>
        <div className="text-right">
          <p className="text-xs text-neutral-500">Box</p>
          <p className="font-mono text-2xl font-semibold">{sticker.box}</p>
        </div>
      </header>
      <dl className="space-y-2">
        {rows.map(([label, value]) => (
          <div key={label} className="flex gap-3">
            <dt className="w-14 shrink-0 text-neutral-500">{label}</dt>
            <dd className="min-w-0 break-words">{value}</dd>
          </div>
        ))}
      </dl>
      <p className="font-mono text-xs text-neutral-500">
        Delivery {sticker.delivery_id}
      </p>
    </article>
  )
}
