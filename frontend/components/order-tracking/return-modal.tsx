"use client"

import { useReturnForm } from "@/lib/order-tracking/hooks/use-return-form"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"

const MAX_REASON = 1000

export function ReturnModal({
  open,
  dealId,
  onClose,
}: {
  open: boolean
  dealId: string
  onClose: () => void
}) {
  // Unmounting on close resets the reason and error state for free.
  if (!open) return null
  return <ReturnForm dealId={dealId} onClose={onClose} />
}

function ReturnForm({
  dealId,
  onClose,
}: {
  dealId: string
  onClose: () => void
}) {
  const form = useReturnForm(dealId, onClose)

  return (
    <Modal
      open
      onClose={onClose}
      title="Return deal"
      subtitle="Send this deal back to sales with a reason for re-work."
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={form.isPending}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="return-deal-form"
            size="sm"
            disabled={!form.canSubmit}
          >
            {form.isPending ? "Returning…" : "Return deal"}
          </PillButton>
        </>
      }
    >
      <form id="return-deal-form" onSubmit={form.submit} className="space-y-4">
        {form.error ? (
          <Banner
            tone="danger"
            title="Cannot return"
            description={form.error}
          />
        ) : null}

        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Reason *
          </span>
          <textarea
            autoFocus
            value={form.reason}
            maxLength={MAX_REASON}
            rows={4}
            disabled={form.isPending}
            onChange={(event) => form.setReason(event.target.value)}
            placeholder="Explain what needs to change before this deal can continue."
            className="w-full resize-y rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:opacity-60"
          />
        </label>

        <p
          aria-live="polite"
          className="text-right font-mono text-[11px] text-muted-foreground"
        >
          {form.trimmed.length}/{MAX_REASON}
        </p>
      </form>
    </Modal>
  )
}
