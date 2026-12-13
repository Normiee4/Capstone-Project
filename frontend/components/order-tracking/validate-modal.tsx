"use client"

import { fmtDec } from "@/lib/workspace/format"
import {
  Banner,
  Modal,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { useValidateForm } from "@/lib/order-tracking/hooks/use-validate-form"
import { ValidateFields } from "./validate-fields"
import type { AccountingReview } from "@/lib/order-tracking/types"

export function ValidateModal({
  open,
  dealId,
  initial,
  onClose,
}: {
  open: boolean
  dealId: string
  initial: AccountingReview | null
  onClose: () => void
}) {
  // Unmounting on close resets form, error, and success state for free.
  if (!open) return null
  return <ValidateForm dealId={dealId} initial={initial} onClose={onClose} />
}

function ValidateForm({
  dealId,
  initial,
  onClose,
}: {
  dealId: string
  initial: AccountingReview | null
  onClose: () => void
}) {
  const form = useValidateForm(dealId, initial)

  if (form.result) {
    const review = form.result.review
    return (
      <Modal
        open
        onClose={onClose}
        title="Validation complete"
        subtitle="Recorded against this deal's Accounting review."
        footer={
          <PillButton size="sm" onClick={onClose}>
            Done
          </PillButton>
        }
      >
        <div className="space-y-4">
          <div className="flex items-center gap-3">
            <StatusChip dot tone="ok" label="Validated" />
            <p className="text-sm text-foreground-2">
              Validation recorded for this deal.
            </p>
          </div>
          {form.result.warnings.map((warning) => (
            <Banner
              key={warning.code}
              tone="warn"
              title={`Warning · ${warning.code}`}
              description={warning.message}
            />
          ))}
          {form.result.warnings.length > 0 ? (
            <p className="text-[11px] text-muted-foreground">
              Warnings do not block approval.
            </p>
          ) : null}
          <div className="rounded-xl border border-border-soft bg-background px-4 py-3 font-mono text-[11px] leading-relaxed text-foreground-2">
            Subtotal ₱{fmtDec(review.subtotal, 2)} · VAT ₱
            {fmtDec(review.vat_amount, 2)} · Withholding ₱
            {fmtDec(review.withholding_amount, 2)} · Amount due ₱
            {fmtDec(review.total, 2)}
          </div>
        </div>
      </Modal>
    )
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="Validate deal"
      subtitle="Record payment terms and tax treatment for this deal."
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
            form="validate-deal-form"
            size="sm"
            disabled={!form.canSubmit}
          >
            {form.isPending ? "Validating…" : "Validate deal"}
          </PillButton>
        </>
      }
    >
      <form
        id="validate-deal-form"
        onSubmit={form.submit}
        className="space-y-4"
      >
        {form.failure ? (
          <Banner
            tone="danger"
            title={form.failure.title}
            description={form.failure.description}
          />
        ) : null}
        <ValidateFields
          values={form.values}
          onChange={form.setValues}
          busy={form.isPending}
        />
      </form>
    </Modal>
  )
}
