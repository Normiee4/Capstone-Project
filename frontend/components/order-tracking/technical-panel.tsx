"use client"

import * as React from "react"
import { CircleSlash, Wrench } from "lucide-react"
import {
  Banner,
  EmptyState,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import type { ApiError } from "@/lib/api/client"
import { STAGE_STATUS_META } from "@/lib/order-tracking/stages"
import type { StageStatus, TechnicalDetail } from "@/lib/order-tracking/types"
import { dateTime, fmtInt } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { useTechnicalContext } from "./TechnicalProvider"

function approveErrorMessage(error: ApiError): string {
  if (error.status === 409) return "The technical work is already approved."
  if (error.status === 403) {
    return "Technical must be in progress, and you need approval rights on it."
  }
  return error.message
}

function durationLabel(seconds: number): string {
  const hours = Math.floor(seconds / 3600)
  const minutes = Math.floor((seconds % 3600) / 60)
  if (hours >= 24) return `${Math.floor(hours / 24)}d ${hours % 24}h`
  if (hours > 0) return `${hours}h ${minutes}m`
  return `${minutes}m`
}

export function TechnicalPanel({ status }: { status: StageStatus }) {
  const { technical, isLoading, error, canApprove, stagePending } =
    useTechnicalContext()
  const [confirming, setConfirming] = React.useState(false)

  const meta = STAGE_STATUS_META[status]
  const inProgress = status === "in_progress"

  return (
    <Panel>
      <PanelHeader
        title="Technical work"
        subtitle={subtitleFor(status, technical)}
        actions={<StatusChip dot tone={meta.tone} label={meta.label} />}
      />

      {canApprove && inProgress ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          <PillButton
            size="sm"
            disabled={stagePending}
            title={
              stagePending
                ? "Checking your Technical stage assignment…"
                : undefined
            }
            onClick={() => setConfirming(true)}
          >
            Approve technical work
          </PillButton>
        </div>
      ) : null}

      {status === "not_required" ? (
        <EmptyState
          compact
          icon={<CircleSlash className="size-5" />}
          title="No technical work needed"
          description="Inventory sent this deal to Invoicing without technical work."
        />
      ) : status === "not_started" ? (
        <EmptyState
          compact
          icon={<Wrench className="size-5" />}
          title="Not started yet"
          description="Technical starts when Inventory moves the deal on and marks it as needing technical work."
        />
      ) : isLoading ? (
        <p
          role="status"
          aria-busy="true"
          className="px-6 py-5 text-sm text-muted-foreground"
        >
          Loading the Technical stage…
        </p>
      ) : error ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Couldn't load the Technical stage"
            description={error.message}
          />
        </div>
      ) : technical ? (
        <TechnicalItems technical={technical} />
      ) : null}

      {confirming ? (
        <ApproveTechnicalModal onClose={() => setConfirming(false)} />
      ) : null}
    </Panel>
  )
}

function subtitleFor(
  status: StageStatus,
  technical: TechnicalDetail | undefined
): string {
  if (status === "not_required") return "Skipped for this deal"
  if (!technical?.started_at) return "Waiting for Inventory"
  if (technical.completed_at) {
    const took =
      technical.duration_seconds != null
        ? `, took ${durationLabel(technical.duration_seconds)}`
        : ""
    return `Started ${dateTime(technical.started_at)}, finished ${dateTime(technical.completed_at)}${took}`
  }
  if (status === "ready") return "Approved, ready to move to Invoicing"
  return `Started ${dateTime(technical.started_at)}`
}

function TechnicalItems({ technical }: { technical: TechnicalDetail }) {
  if (technical.items.length === 0) {
    return (
      <EmptyState
        compact
        icon={<Wrench className="size-5" />}
        title="No items on this deal"
        description="The deal has no items to set up or test."
      />
    )
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-left text-xs">
        <caption className="sr-only">Items for technical work</caption>
        <thead>
          <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
            <th scope="col" className="py-3 pr-3 pl-6 font-semibold">
              Product
            </th>
            <th scope="col" className="py-3 pr-6 pl-3 text-right font-semibold">
              Qty
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border-soft">
          {technical.items.map((item) => (
            <tr key={item.deal_item_id} className="hover:bg-background/40">
              <td className="py-3.5 pr-3 pl-6 font-medium text-foreground">
                {item.product_name}
              </td>
              <td className="py-3.5 pr-6 pl-3 text-right font-mono text-foreground-2 tabular-nums">
                {fmtInt(item.quantity)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function ApproveTechnicalModal({ onClose }: { onClose: () => void }) {
  const { approve, approving } = useTechnicalContext()
  const { pushToast } = useWorkspace()
  const [error, setError] = React.useState<string | null>(null)

  async function confirm() {
    setError(null)
    try {
      await approve()
      pushToast({ tone: "ok", title: "Technical work approved" })
      onClose()
    } catch (caught) {
      const message = approveErrorMessage(caught as ApiError)
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't approve the technical work",
        detail: message,
      })
    }
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!approving) onClose()
      }}
      title="Approve technical work"
      subtitle="Approving marks Technical as ready. Move the deal on to start Invoicing."
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={approving}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="button"
            size="sm"
            disabled={approving}
            onClick={() => void confirm()}
          >
            {approving ? "Approving…" : "Approve technical work"}
          </PillButton>
        </>
      }
    >
      <div className="space-y-4">
        {error ? (
          <Banner tone="danger" title="Cannot approve" description={error} />
        ) : null}
        <p className="text-sm leading-relaxed text-foreground-2">
          Confirm that every item is set up and tested. You cannot undo an
          approval.
        </p>
      </div>
    </Modal>
  )
}
