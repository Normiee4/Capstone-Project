"use client"

import { useApproveConfirm } from "@/lib/order-tracking/hooks/use-approve-confirm"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"

export function ApproveModal({
  open,
  dealId,
  onClose,
}: {
  open: boolean
  dealId: string
  onClose: () => void
}) {
  // Unmounting on close resets the error state for free.
  if (!open) return null
  return <ApproveConfirm dealId={dealId} onClose={onClose} />
}

function ApproveConfirm({
  dealId,
  onClose,
}: {
  dealId: string
  onClose: () => void
}) {
  const { error, isPending, serviceOnly, setServiceOnly, confirm } =
    useApproveConfirm(dealId, onClose)

  return (
    <Modal
      open
      onClose={() => {
        if (isPending) return
        onClose()
      }}
      title="Approve deal"
      subtitle={`Approving locks the Accounting review. Then move the deal on to ${serviceOnly ? "Invoicing" : "Purchasing"}.`}
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={isPending}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="button"
            size="sm"
            disabled={isPending}
            onClick={confirm}
          >
            {isPending ? "Approving…" : "Approve deal"}
          </PillButton>
        </>
      }
    >
      <div className="space-y-4">
        {error ? (
          <Banner tone="danger" title="Cannot approve" description={error} />
        ) : null}
        <label className="flex cursor-pointer items-start gap-2.5 text-sm text-foreground">
          <input
            type="checkbox"
            checked={serviceOnly}
            disabled={isPending}
            onChange={(event) => setServiceOnly(event.target.checked)}
            className="mt-0.5 size-4 rounded border-border"
          />
          <span>
            This deal has only services
            <span className="block text-xs leading-relaxed text-muted-foreground">
              Skips Purchasing, Inventory and Technical. Leave this off if any
              item is a product.
            </span>
          </span>
        </label>
        <p className="text-sm leading-relaxed text-foreground-2">
          You cannot undo an approval from this screen.
        </p>
      </div>
    </Modal>
  )
}
