"use client"

import * as React from "react"
import Link from "next/link"
import { ChevronDown, Receipt, Wallet } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import {
  CERT_2307_LABELS,
  collectionStatusMeta,
  STAGE_STATUS_META,
  agingState,
} from "@/lib/order-tracking/stages"
import type { Collection, Payment } from "@/lib/order-tracking/types"
import { dateShort, fmtDec } from "@/lib/workspace/format"
import { useCollectionContext } from "./CollectionProvider"
import { Record2307Modal, RecordPaymentModal } from "./collection-modals"

function peso(amount: string): string {
  return `₱${fmtDec(amount, 2)}`
}

export function CollectionPanel() {
  const { status, collection, isLoading, error, canAct, stagePending } =
    useCollectionContext()
  const [modal, setModal] = React.useState<"payment" | "2307" | null>(null)

  // Collection is the last stage, so "ready" means ready to close the deal.
  const stageMeta =
    status === "ready"
      ? { ...STAGE_STATUS_META.ready, label: "Ready to close" }
      : STAGE_STATUS_META[status]
  const inProgress = status === "in_progress"
  const canPay =
    canAct && inProgress && !!collection && Number(collection.unpaid_amount) > 0
  const can2307 =
    canAct && inProgress && collection?.cert_2307_status === "pending"
  const pendingTitle = stagePending
    ? "Checking your Collection stage assignment…"
    : undefined

  return (
    <Panel>
      <PanelHeader
        title="Collection"
        subtitle={
          collection
            ? `${collection.document_type === "wr" ? "Warranty receipt" : "Invoice"} ${collection.invoice_number}, due ${dateShort(collection.due_date)}`
            : status === "not_started"
              ? "Waiting for Delivery"
              : "No invoice yet"
        }
        actions={
          <StatusChip dot tone={stageMeta.tone} label={stageMeta.label} />
        }
      />

      {canPay || can2307 ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          {canPay ? (
            <PillButton
              size="sm"
              disabled={stagePending}
              title={pendingTitle}
              onClick={() => setModal("payment")}
            >
              Record payment
            </PillButton>
          ) : null}
          {can2307 ? (
            <PillButton
              variant={canPay ? "secondary" : "primary"}
              size="sm"
              disabled={stagePending}
              title={pendingTitle}
              onClick={() => setModal("2307")}
            >
              Record 2307
            </PillButton>
          ) : null}
        </div>
      ) : null}

      {status === "not_started" || status === "not_required" ? (
        <EmptyState
          compact
          icon={<Wallet className="size-5" />}
          title="Not started yet"
          description="Collection starts when Delivery moves the deal on."
        />
      ) : isLoading ? (
        <p
          role="status"
          aria-busy="true"
          className="px-6 py-5 text-sm text-muted-foreground"
        >
          Loading the collection…
        </p>
      ) : error ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Couldn't load the collection"
            description={error.message}
          />
        </div>
      ) : collection ? (
        <>
          <Balance collection={collection} />
          <PaymentHistory payments={collection.payments} />
        </>
      ) : (
        <EmptyState
          compact
          icon={<Receipt className="size-5" />}
          title="No invoice on this deal"
          description="Payments go against the deal's invoice. Issue it in Invoicing first."
        />
      )}

      <div className="border-t border-border-soft px-6 py-3 text-xs">
        <Link
          href="/order-tracking/unpaid"
          className="font-medium text-signal hover:underline"
        >
          Open the unpaid report
        </Link>
      </div>

      {modal === "payment" && collection ? (
        <RecordPaymentModal
          collection={collection}
          onClose={() => setModal(null)}
        />
      ) : null}
      {modal === "2307" && collection ? (
        <Record2307Modal
          collection={collection}
          onClose={() => setModal(null)}
        />
      ) : null}
    </Panel>
  )
}

function Balance({ collection }: { collection: Collection }) {
  const meta = collectionStatusMeta(
    collection.status,
    collection.unpaid_amount,
    collection.cert_2307_status
  )
  const aging = agingState(collection.aging)
  const hasWithholding = collection.cert_2307_status !== "not_required"

  const rows: [string, string][] = [
    ["Amount due", peso(collection.amount_due)],
    ["Paid", peso(collection.paid_amount)],
    ["Payment term", collection.payment_term ?? "None"],
    [
      "Last payment",
      collection.latest_payment_date
        ? dateShort(collection.latest_payment_date)
        : "No payments yet",
    ],
  ]
  if (hasWithholding) {
    rows.push(
      ["Withholding (2307)", peso(collection.withholding_amount)],
      [
        "2307 certificate",
        collection.cert_2307_received_on
          ? `Received ${dateShort(collection.cert_2307_received_on)}`
          : CERT_2307_LABELS[collection.cert_2307_status],
      ]
    )
  }

  return (
    <div className="space-y-5 border-b border-border-soft px-6 py-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-xs font-medium text-muted-foreground">Balance</p>
          <p className="mt-1.5 font-sans text-2xl leading-none font-semibold tracking-tight text-foreground tabular-nums sm:text-3xl">
            {peso(collection.unpaid_amount)}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <StatusChip dot tone={meta.tone} label={meta.label} />
          {aging ? <StatusChip tone={aging.tone} label={aging.label} /> : null}
        </div>
      </div>
      <dl className="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
        {rows.map(([label, value]) => (
          <div key={label}>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 text-sm text-foreground">{value}</dd>
          </div>
        ))}
      </dl>
    </div>
  )
}

// Collapsed until opened (spec OT-CO-03).
function PaymentHistory({ payments }: { payments: Payment[] }) {
  if (payments.length === 0) {
    return (
      <p className="px-6 py-4 text-sm text-muted-foreground">
        No payments recorded yet.
      </p>
    )
  }

  return (
    <details className="group">
      <summary className="flex cursor-pointer list-none items-center justify-between px-6 py-4 text-sm font-medium text-foreground hover:bg-background/40 [&::-webkit-details-marker]:hidden">
        Payment history ({payments.length})
        <ChevronDown
          aria-hidden="true"
          className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
        />
      </summary>
      <ul className="divide-y divide-border-soft border-t border-border-soft">
        {payments.map((payment) => (
          <PaymentRow key={payment.payment_id} payment={payment} />
        ))}
      </ul>
    </details>
  )
}

function PaymentRow({ payment }: { payment: Payment }) {
  const details = (
    [
      ["Receipt", payment.collection_receipt_number],
      ["Reference", payment.reference_no],
      ["Bank", payment.bank],
      ["Cheque date", payment.cheque_date && dateShort(payment.cheque_date)],
      ["Approval code", payment.approval_code],
      ["Card term", payment.card_term],
    ] as const
  ).filter(([, value]) => value)

  return (
    <li className="space-y-1 px-6 py-3 text-sm">
      <div className="flex flex-wrap items-baseline justify-between gap-x-4">
        <span className="text-foreground">
          {dateShort(payment.paid_at)}
          <span className="text-muted-foreground">
            {" "}
            · {payment.payment_mode ?? "Mode not recorded"} · by{" "}
            {payment.recorded_by.name}
          </span>
        </span>
        <span className="font-mono font-semibold text-foreground tabular-nums">
          {peso(payment.amount)}
        </span>
      </div>
      {details.length > 0 ? (
        <p className="text-xs text-muted-foreground">
          {details.map(([label, value]) => `${label} ${value}`).join(" · ")}
        </p>
      ) : null}
      {payment.remarks ? (
        <p className="text-xs break-words whitespace-pre-wrap text-foreground-2">
          {payment.remarks}
        </p>
      ) : null}
    </li>
  )
}
