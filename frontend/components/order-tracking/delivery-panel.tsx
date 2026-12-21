"use client"

import * as React from "react"
import Link from "next/link"
import { CalendarClock, ImageOff, Printer, Truck } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { STAGE_STATUS_META } from "@/lib/order-tracking/stages"
import { useDeliveryContext } from "./DeliveryProvider"
import { ConfirmDeliveryModal, ScheduleDeliveryModal } from "./delivery-modals"

export function DeliveryPanel() {
  const {
    dealId,
    status,
    delivery,
    isLoading,
    error,
    delivered,
    canAct,
    stagePending,
  } = useDeliveryContext()
  const [modal, setModal] = React.useState<"schedule" | "confirm" | null>(null)

  const meta = STAGE_STATUS_META[status]
  const inProgress = status === "in_progress"
  const sticker = delivery?.stickers[0]

  const subtitle = delivered
    ? "Delivered"
    : delivery
      ? `Delivery ${delivery.delivery_id} is scheduled`
      : inProgress
        ? "Not scheduled yet"
        : "Waiting for Invoicing"

  return (
    <Panel>
      <PanelHeader
        title="Delivery"
        subtitle={subtitle}
        actions={<StatusChip dot tone={meta.tone} label={meta.label} />}
      />

      {(canAct && inProgress && !isLoading && !error) || delivery ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          {canAct && inProgress && delivery === null ? (
            <PillButton
              size="sm"
              disabled={stagePending}
              title={
                stagePending
                  ? "Checking your Delivery stage assignment…"
                  : undefined
              }
              onClick={() => setModal("schedule")}
            >
              Schedule delivery
            </PillButton>
          ) : null}
          {canAct && inProgress && delivery ? (
            <PillButton
              size="sm"
              disabled={stagePending}
              title={
                stagePending
                  ? "Checking your Delivery stage assignment…"
                  : undefined
              }
              onClick={() => setModal("confirm")}
            >
              Confirm delivery
            </PillButton>
          ) : null}
          {delivery ? (
            <Link
              href={`/order-tracking/${dealId}/stickers`}
              target="_blank"
              className="inline-flex h-9 items-center gap-2 rounded-lg border border-border-soft bg-surface-warm px-3.5 text-xs font-medium text-foreground-2 transition-colors duration-150 hover:border-border"
            >
              <Printer aria-hidden="true" className="size-3.5" />
              Print box stickers
            </Link>
          ) : null}
        </div>
      ) : null}

      {status === "not_started" || status === "not_required" ? (
        <EmptyState
          compact
          icon={<Truck className="size-5" />}
          title="Not started yet"
          description="Delivery starts when Invoicing moves the deal on."
        />
      ) : isLoading ? (
        <p
          role="status"
          aria-busy="true"
          className="px-6 py-5 text-sm text-muted-foreground"
        >
          Loading the delivery…
        </p>
      ) : error ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Couldn't load the delivery"
            description={error.message}
          />
        </div>
      ) : delivery && sticker ? (
        <div className="space-y-5 px-6 py-5">
          <dl className="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            {(
              [
                ["Deliver to", sticker.to ?? "Not recorded"],
                ["Address", sticker.where],
                [
                  "Boxes",
                  `${delivery.box_count} box${delivery.box_count === 1 ? "" : "es"}`,
                ],
                ["Invoice", sticker.invoice_number ?? "No invoice"],
              ] as const
            ).map(([label, value]) => (
              <div key={label}>
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="mt-0.5 text-sm break-words text-foreground">
                  {value}
                </dd>
              </div>
            ))}
          </dl>
          {delivered ? <ProofPhoto /> : null}
        </div>
      ) : (
        <EmptyState
          compact
          icon={<CalendarClock className="size-5" />}
          title="No delivery scheduled"
          description="Pick a date, slot and crew. The delivery shows on the board for that day."
        />
      )}

      <div className="border-t border-border-soft px-6 py-3 text-xs">
        <Link
          href="/order-tracking/deliveries"
          className="font-medium text-signal hover:underline"
        >
          Open the delivery board
        </Link>
      </div>

      {modal === "schedule" ? (
        <ScheduleDeliveryModal onClose={() => setModal(null)} />
      ) : null}
      {modal === "confirm" ? (
        <ConfirmDeliveryModal onClose={() => setModal(null)} />
      ) : null}
    </Panel>
  )
}

function ProofPhoto() {
  const { proofPhotoUrl, proofPhotoError } = useDeliveryContext()

  return (
    <div>
      <h3 className="text-xs font-medium text-muted-foreground">
        Proof of delivery
      </h3>
      {proofPhotoUrl ? (
        <a
          href={proofPhotoUrl}
          target="_blank"
          rel="noreferrer"
          className="mt-2 block w-fit overflow-hidden rounded-lg border border-border-soft"
        >
          {/* An object URL, so next/image cannot optimise it. */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={proofPhotoUrl}
            alt="Proof of delivery photo"
            className="max-h-64 w-auto object-contain"
          />
        </a>
      ) : proofPhotoError ? (
        <p className="mt-2 flex items-center gap-2 text-sm text-muted-foreground">
          <ImageOff aria-hidden="true" className="size-4" />
          {proofPhotoError.status === 404
            ? "No photo was saved with this delivery."
            : "Couldn't load the photo."}
        </p>
      ) : (
        <div
          aria-busy="true"
          aria-label="Loading the photo"
          className="mt-2 h-40 w-56 animate-pulse rounded-lg bg-muted"
        />
      )}
    </div>
  )
}
