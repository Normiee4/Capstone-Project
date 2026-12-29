"use client"

import { useHoldDeal, useReturnDeal } from "@/lib/order-tracking/queries"
import { useReasonForm } from "@/lib/order-tracking/hooks/use-reason-form"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"

const MAX_REASON = 1000

interface ModalProps {
  open: boolean
  dealId: string
  onClose: () => void
}

const HOLD_TEXT = {
  title: "Put deal on hold",
  subtitle: "The deal stays in Accounting until someone releases it.",
  submit: "Put on hold",
  error: "Cannot put on hold",
  placeholder: "Explain why this deal has to wait.",
}

const RETURN_TEXT = {
  title: "Return deal",
  subtitle: "Send this deal back to sales with a reason for re-work.",
  submit: "Return deal",
  error: "Cannot return",
  placeholder: "Explain what needs to change before this deal can continue.",
}

// Unmounting on close resets the reason and error state for free.
export function HoldModal({ open, ...props }: ModalProps) {
  return open ? <HoldForm {...props} /> : null
}

export function ReturnModal({ open, ...props }: ModalProps) {
  return open ? <ReturnForm {...props} /> : null
}

function HoldForm({ dealId, onClose }: Omit<ModalProps, "open">) {
  const form = useReasonForm(useHoldDeal(dealId), "Deal put on hold", onClose)
  return <ReasonForm form={form} text={HOLD_TEXT} onClose={onClose} />
}

function ReturnForm({ dealId, onClose }: Omit<ModalProps, "open">) {
  const form = useReasonForm(useReturnDeal(dealId), "Deal returned", onClose)
  return <ReasonForm form={form} text={RETURN_TEXT} onClose={onClose} />
}

function ReasonForm({
  form,
  text,
  onClose,
}: {
  form: ReturnType<typeof useReasonForm>
  text: typeof HOLD_TEXT
  onClose: () => void
}) {
  return (
    <Modal
      open
      onClose={onClose}
      title={text.title}
      subtitle={text.subtitle}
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
            form="deal-reason-form"
            size="sm"
            disabled={!form.canSubmit}
          >
            {form.isPending ? "Saving…" : text.submit}
          </PillButton>
        </>
      }
    >
      <form id="deal-reason-form" onSubmit={form.submit} className="space-y-4">
        {form.error ? (
          <Banner tone="danger" title={text.error} description={form.error} />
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
            placeholder={text.placeholder}
            className="w-full resize-y rounded-2xl border border-transparent bg-muted px-4 py-2.5 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15 disabled:opacity-60"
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
