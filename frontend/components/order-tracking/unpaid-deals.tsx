"use client"

import Link from "next/link"
import { Banner, PillButton } from "@/components/ui/workspace-ui"
import type { useUnpaidDeals } from "@/lib/order-tracking/queries"
import { dateShort, fmtDec } from "@/lib/workspace/format"

// The client's other invoiced deals that Collection has not closed yet.
export function UnpaidDeals({
  query,
}: {
  query: ReturnType<typeof useUnpaidDeals>
}) {
  const deals = query.data ?? []

  return (
    <section
      aria-busy={query.isPending || undefined}
      className="border-b border-border-soft px-6 py-5"
    >
      <h3 className="text-xs font-medium text-muted-foreground">
        Client&apos;s unpaid deals
      </h3>
      {query.isPending ? (
        <div className="mt-2 h-5 w-1/2 animate-pulse rounded bg-muted" />
      ) : query.isError ? (
        <div className="mt-2">
          <Banner
            tone="danger"
            title="Unpaid deals unavailable"
            description="The client's other deals could not be loaded."
            action={
              <PillButton
                variant="secondary"
                size="sm"
                onClick={() => void query.refetch()}
              >
                Retry
              </PillButton>
            }
          />
        </div>
      ) : deals.length === 0 ? (
        <p className="mt-1 text-sm text-foreground">None found in Zentra.</p>
      ) : (
        <ul className="mt-2 divide-y divide-border-soft">
          {deals.map((deal) => (
            <li
              key={deal.deal_id}
              className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 py-2 text-sm"
            >
              <span className="min-w-0">
                <Link
                  href={`/order-tracking/${deal.deal_id}`}
                  className="font-medium text-signal hover:underline"
                >
                  {deal.deal_number}
                </Link>
                <span className="block text-xs text-muted-foreground">
                  Invoice {deal.invoice_number}, {dateShort(deal.si_date)}
                </span>
              </span>
              <span className="font-mono font-semibold text-foreground tabular-nums">
                ₱{fmtDec(deal.total, 2)}
              </span>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
