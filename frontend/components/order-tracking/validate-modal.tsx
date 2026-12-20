"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useValidateDeal } from "@/lib/order-tracking/queries"
import { useWorkspace } from "@/lib/workspace/store"
import { FIELD_CLASS } from "./search-picker"

interface Props {
  dealId: string
  remarks: string | null
  unpaidCount: number
  onClose: () => void
}

export function ValidateModal({ open, ...props }: Props & { open: boolean }) {
  // Unmounting on close resets the form and error state for free.
  return open ? <ValidateForm {...props} /> : null
}

function ValidateForm({ dealId, remarks, unpaidCount, onClose }: Props) {
  const validate = useValidateDeal(dealId)
  const { pushToast } = useWorkspace()
  const [value, setValue] = React.useState(remarks ?? "")

  const failure = !validate.error
    ? null
    : validate.error.status === 409
      ? {
          title: "Cannot validate",
          description: "This deal is already approved or on hold.",
        }
      : checkFailure(validate.error)

  function submit(event: React.FormEvent) {
    event.preventDefault()
    validate.mutate(
      { remarks: value.trim() || null },
      {
        onSuccess: () => {
          pushToast({ tone: "ok", title: "Deal validated" })
          onClose()
        },
      }
    )
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="Validate deal"
      subtitle="Checks the client, items and prices, and records that you reviewed the deal."
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={validate.isPending}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="validate-deal-form"
            size="sm"
            disabled={validate.isPending}
          >
            {validate.isPending ? "Validating…" : "Validate deal"}
          </PillButton>
        </>
      }
    >
      <form id="validate-deal-form" onSubmit={submit} className="space-y-4">
        {failure ? <Banner tone="danger" {...failure} /> : null}
        {unpaidCount > 0 ? (
          <Banner
            tone="warn"
            title={`The client has ${unpaidCount} unpaid deal${unpaidCount === 1 ? "" : "s"}`}
            description="You can still validate. Put the deal on hold if it has to wait for payment."
          />
        ) : null}
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">Remarks</span>
          <textarea
            autoFocus
            value={value}
            maxLength={1000}
            rows={4}
            disabled={validate.isPending}
            onChange={(event) => setValue(event.target.value)}
            placeholder="Payment status, or GP for a TPC deal"
            className={FIELD_CLASS}
          />
        </label>
      </form>
    </Modal>
  )
}
