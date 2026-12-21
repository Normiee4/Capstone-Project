"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import type { ApiError } from "@/lib/api/client"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useLookup } from "@/lib/order-tracking/queries"
import type { Collection } from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { fmtDec } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { useCollectionContext } from "./CollectionProvider"
import { Field, INPUT_CLASS, todayIso } from "./form-field"

type Failure = { title: string; description: string }

type ExtraField = "reference" | "bank" | "chequeDate" | "approval" | "cardTerm"

// Which optional fields a payment mode needs. An unknown mode shows them all.
function fieldsFor(modeName: string | undefined): ExtraField[] {
  const name = modeName?.toLowerCase() ?? ""
  if (!name) return []
  if (name.includes("cash") || name === "cod") return []
  if (name.includes("check") || name.includes("cheque")) {
    return ["reference", "bank", "chequeDate"]
  }
  if (name.includes("card")) return ["bank", "approval", "cardTerm"]
  if (name.includes("bank") || name.includes("transfer")) {
    return ["reference", "bank"]
  }
  return ["reference", "bank", "chequeDate", "approval", "cardTerm"]
}

const AMOUNT_PATTERN = /^\d+(\.\d{1,2})?$/

export function RecordPaymentModal({
  collection,
  onClose,
}: {
  collection: Collection
  onClose: () => void
}) {
  const { dealNumber, recordPayment, recordingPayment } = useCollectionContext()
  const { pushToast } = useWorkspace()
  const modes = useLookup("payment-modes")

  const [amount, setAmount] = React.useState(collection.unpaid_amount)
  const [modeId, setModeId] = React.useState("")
  const [paidAt, setPaidAt] = React.useState(todayIso)
  const [receipt, setReceipt] = React.useState("")
  const [reference, setReference] = React.useState("")
  const [bank, setBank] = React.useState("")
  const [chequeDate, setChequeDate] = React.useState("")
  const [approval, setApproval] = React.useState("")
  const [cardTerm, setCardTerm] = React.useState("")
  const [remarks, setRemarks] = React.useState("")
  const [error, setError] = React.useState<Failure | null>(null)

  const mode = modes.data?.find((item) => String(item.id) === modeId)
  const extra = fieldsFor(mode?.name)
  const isCheque = /check|cheque/.test(mode?.name.toLowerCase() ?? "")

  const trimmedAmount = amount.trim()
  const amountShape = AMOUNT_PATTERN.test(trimmedAmount)
  const overBalance =
    amountShape && Number(trimmedAmount) > Number(collection.unpaid_amount)
  const amountValid = amountShape && Number(trimmedAmount) > 0 && !overBalance
  const busy = recordingPayment
  const canSubmit = !busy && amountValid && modeId !== "" && paidAt !== ""

  // Only the fields the chosen mode shows are sent.
  const optional = (field: ExtraField, value: string) =>
    extra.includes(field) && value.trim() ? value.trim() : undefined

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    setError(null)
    try {
      await recordPayment({
        amount: trimmedAmount,
        payment_mode_id: Number(modeId),
        paid_at: paidAt,
        collection_receipt_number: receipt.trim() || undefined,
        reference_no: optional("reference", reference),
        bank: optional("bank", bank),
        cheque_date: optional("chequeDate", chequeDate),
        approval_code: optional("approval", approval),
        card_term: optional("cardTerm", cardTerm),
        remarks: remarks.trim() || undefined,
      })
      pushToast({
        tone: "ok",
        title: `Payment of ₱${fmtDec(trimmedAmount, 2)} recorded`,
      })
      onClose()
    } catch (caught) {
      const failure = checkFailure(caught as ApiError)
      setError(failure)
      pushToast({
        tone: "danger",
        title: "Couldn't record the payment",
        detail: failure.description,
      })
    }
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!busy) onClose()
      }}
      title="Record payment"
      subtitle={`${dealNumber}, balance ₱${fmtDec(collection.unpaid_amount, 2)}`}
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={busy}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="record-payment-form"
            size="sm"
            disabled={!canSubmit}
          >
            {busy ? "Recording…" : "Record payment"}
          </PillButton>
        </>
      }
    >
      <form
        id="record-payment-form"
        onSubmit={(event) => void submit(event)}
        className="space-y-4"
      >
        {error ? (
          <Banner
            tone="danger"
            title={error.title}
            description={error.description}
          />
        ) : null}
        {modes.isError ? (
          <Banner
            tone="danger"
            title="Payment modes unavailable"
            description="Close this dialog and try again."
          />
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field
            label="Amount (₱) *"
            invalid={overBalance}
            hint={
              overBalance
                ? "The amount is more than the balance."
                : "Up to the balance, two decimals at most."
            }
          >
            <input
              autoFocus
              inputMode="decimal"
              required
              value={amount}
              disabled={busy}
              onChange={(event) => setAmount(event.target.value)}
              className={cn(INPUT_CLASS, "font-mono")}
            />
          </Field>
          <Field label="Date paid *">
            <input
              type="date"
              required
              max={todayIso()}
              value={paidAt}
              disabled={busy}
              onChange={(event) => setPaidAt(event.target.value)}
              className={INPUT_CLASS}
            />
          </Field>
          <Field label="Payment mode *">
            <select
              required
              value={modeId}
              disabled={busy || modes.isPending}
              onChange={(event) => setModeId(event.target.value)}
              className={cn(INPUT_CLASS, modes.isPending && "animate-pulse")}
            >
              <option value="">
                {modes.isPending ? "Loading…" : "Select payment mode"}
              </option>
              {modes.data?.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Collection receipt number">
            <input
              maxLength={100}
              value={receipt}
              disabled={busy}
              onChange={(event) => setReceipt(event.target.value)}
              className={INPUT_CLASS}
            />
          </Field>
          {extra.includes("reference") ? (
            <Field label={isCheque ? "Cheque number" : "Reference number"}>
              <input
                maxLength={100}
                value={reference}
                disabled={busy}
                onChange={(event) => setReference(event.target.value)}
                className={INPUT_CLASS}
              />
            </Field>
          ) : null}
          {extra.includes("bank") ? (
            <Field label="Bank">
              <input
                maxLength={100}
                value={bank}
                disabled={busy}
                onChange={(event) => setBank(event.target.value)}
                className={INPUT_CLASS}
              />
            </Field>
          ) : null}
          {extra.includes("chequeDate") ? (
            <Field label="Cheque date">
              <input
                type="date"
                value={chequeDate}
                disabled={busy}
                onChange={(event) => setChequeDate(event.target.value)}
                className={INPUT_CLASS}
              />
            </Field>
          ) : null}
          {extra.includes("approval") ? (
            <Field label="Approval code">
              <input
                maxLength={100}
                value={approval}
                disabled={busy}
                onChange={(event) => setApproval(event.target.value)}
                className={INPUT_CLASS}
              />
            </Field>
          ) : null}
          {extra.includes("cardTerm") ? (
            <Field label="Card term">
              <input
                maxLength={50}
                value={cardTerm}
                disabled={busy}
                onChange={(event) => setCardTerm(event.target.value)}
                className={INPUT_CLASS}
              />
            </Field>
          ) : null}
        </div>

        <Field label="Remarks">
          <textarea
            rows={2}
            maxLength={500}
            value={remarks}
            disabled={busy}
            onChange={(event) => setRemarks(event.target.value)}
            className={cn(INPUT_CLASS, "resize-y")}
          />
        </Field>
      </form>
    </Modal>
  )
}

export function Record2307Modal({
  collection,
  onClose,
}: {
  collection: Collection
  onClose: () => void
}) {
  const { record2307, recording2307 } = useCollectionContext()
  const { pushToast } = useWorkspace()
  const [receivedOn, setReceivedOn] = React.useState(todayIso)
  const [error, setError] = React.useState<Failure | null>(null)

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!receivedOn || recording2307) return
    setError(null)
    try {
      await record2307(receivedOn)
      pushToast({ tone: "ok", title: "2307 certificate recorded" })
      onClose()
    } catch (caught) {
      const failure = checkFailure(caught as ApiError)
      setError(failure)
      pushToast({
        tone: "danger",
        title: "Couldn't record the 2307",
        detail: failure.description,
      })
    }
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!recording2307) onClose()
      }}
      title="Record 2307 certificate"
      subtitle={`It covers the ₱${fmtDec(collection.withholding_amount, 2)} withheld from invoice ${collection.invoice_number}.`}
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={recording2307}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="record-2307-form"
            size="sm"
            disabled={!receivedOn || recording2307}
          >
            {recording2307 ? "Recording…" : "Record 2307"}
          </PillButton>
        </>
      }
    >
      <form
        id="record-2307-form"
        onSubmit={(event) => void submit(event)}
        className="space-y-4"
      >
        {error ? (
          <Banner
            tone="danger"
            title={error.title}
            description={error.description}
          />
        ) : null}
        <Field
          label="Date received *"
          hint="When the balance is also paid, recording the 2307 makes the deal ready to close."
        >
          <input
            autoFocus
            type="date"
            required
            max={todayIso()}
            value={receivedOn}
            disabled={recording2307}
            onChange={(event) => setReceivedOn(event.target.value)}
            className={INPUT_CLASS}
          />
        </Field>
      </form>
    </Modal>
  )
}
