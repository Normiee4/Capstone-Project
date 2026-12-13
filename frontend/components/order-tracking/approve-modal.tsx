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
  const { error, isPending, confirm } = useApproveConfirm(dealId, onClose)

  return (
    <Modal
      open
      onClose={() => {
        if (isPending) return
        onClose()
      }}
      title="Approve deal"
      subtitle="Approving locks the Accounting review and advances Purchasing."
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
        <p className="text-sm leading-relaxed text-foreground-2">
          Confirm that the validated totals and payment terms for this deal are
          correct. The approval is recorded on the deal&apos;s order activity and
          cannot be undone from this screen.
        </p>
      </div>
    </Modal>
  )
}
