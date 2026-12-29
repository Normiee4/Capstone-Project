"use client"

import * as React from "react"
import Link from "next/link"
import { Printer } from "lucide-react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import type { ApiError } from "@/lib/api/client"
import { checkFailure } from "@/lib/order-tracking/failures"
import type { SupplierCheque } from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { dateShort, fmtDec } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { useChequesContext } from "./ChequesProvider"
import { Field, INPUT_CLASS, todayIso } from "./form-field"

const AMOUNT_PATTERN = /^\d+(\.\d{1,2})?$/

function peso(amount: string | number): string {
  return `₱${fmtDec(amount, 2)}`
}

export function ChequesModal({ onClose }: { onClose: () => void }) {
  const { po, cheques, isLoading, error, remaining, canCreate, creating } =
    useChequesContext()

  return (
    <Modal
      open
      onClose={() => {
        if (!creating) onClose()
      }}
      title={`Cheques for ${po.po_number}`}
      subtitle={`${po.supplier_name ?? "Supplier not recorded"}, PO total ${peso(po.total)}, ${peso(remaining)} left to pay`}
      maxWidth="max-w-2xl"
    >
      <div className="space-y-5">
        {isLoading ? (
          <div
            aria-busy="true"
            aria-label="Loading cheques"
            className="h-16 animate-pulse rounded-2xl bg-muted"
          />
        ) : error ? (
          <Banner
            tone="danger"
            title="Couldn't load the cheques"
            description={error.message}
          />
        ) : cheques.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            No cheques for this PO yet.
          </p>
        ) : (
          <ul className="divide-y divide-border-soft rounded-xl border border-border-soft">
            {cheques.map((cheque) => (
              <ChequeRow key={cheque.cheque_id} cheque={cheque} />
            ))}
          </ul>
        )}

        {/* key: after a cheque is added, start over with what is left. */}
        {canCreate ? (
          <ChequeForm key={cheques.length} />
        ) : !isLoading && !error && cheques.length > 0 && remaining === 0 ? (
          <p className="text-sm text-muted-foreground">
            The cheques cover the full PO total.
          </p>
        ) : null}
      </div>
    </Modal>
  )
}

function ChequeRow({ cheque }: { cheque: SupplierCheque }) {
  return (
    <li className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
      <span className="min-w-0">
        <span className="font-mono font-medium text-foreground">
          {cheque.cheque_number}
        </span>
        <span className="block text-xs text-muted-foreground">
          {dateShort(cheque.cheque_date)}
          {cheque.bank ? `, ${cheque.bank}` : ""}, by {cheque.created_by.name}
        </span>
      </span>
      <span className="flex items-center gap-3">
        <span className="font-mono font-semibold text-foreground tabular-nums">
          {peso(cheque.amount)}
        </span>
        <Link
          href={`/order-tracking/cheques/${cheque.cheque_id}`}
          target="_blank"
          aria-label={`Print cheque ${cheque.cheque_number}`}
          className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
        >
          <Printer aria-hidden="true" className="size-3.5" />
          Print
        </Link>
      </span>
    </li>
  )
}

function ChequeForm() {
  const { remaining, create, creating } = useChequesContext()
  const { pushToast } = useWorkspace()
  const [number, setNumber] = React.useState("")
  const [date, setDate] = React.useState(todayIso)
  const [amount, setAmount] = React.useState(remaining.toFixed(2))
  const [bank, setBank] = React.useState("")
  const [error, setError] = React.useState<{
    title: string
    description: string
  } | null>(null)

  const trimmedAmount = amount.trim()
  const amountShape = AMOUNT_PATTERN.test(trimmedAmount)
  const overRemaining = amountShape && Number(trimmedAmount) > remaining
  const canSubmit =
    !creating &&
    number.trim() !== "" &&
    date !== "" &&
    amountShape &&
    Number(trimmedAmount) > 0 &&
    !overRemaining

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    setError(null)
    try {
      await create({
        cheque_number: number.trim(),
        cheque_date: date,
        amount: trimmedAmount,
        bank: bank.trim() || undefined,
      })
      // The new cheque remounts this form (its key), clearing the fields.
      pushToast({ tone: "ok", title: `Cheque ${number.trim()} recorded` })
    } catch (caught) {
      const failure = checkFailure(caught as ApiError)
      setError(failure)
      pushToast({
        tone: "danger",
        title: "Couldn't record the cheque",
        detail: failure.description,
      })
    }
  }

  return (
    <form
      onSubmit={(event) => void submit(event)}
      className="space-y-4 border-t border-border-soft pt-5"
    >
      <h3 className="text-sm font-semibold text-foreground">New cheque</h3>
      {error ? (
        <Banner
          tone="danger"
          title={error.title}
          description={error.description}
        />
      ) : null}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Cheque number *">
          <input
            autoFocus
            required
            maxLength={50}
            value={number}
            disabled={creating}
            onChange={(event) => setNumber(event.target.value)}
            className={cn(INPUT_CLASS, "font-mono")}
          />
        </Field>
        <Field label="Cheque date *">
          <input
            type="date"
            required
            value={date}
            disabled={creating}
            onChange={(event) => setDate(event.target.value)}
            className={INPUT_CLASS}
          />
        </Field>
        <Field
          label="Amount (₱) *"
          invalid={overRemaining}
          hint={
            overRemaining
              ? `Only ${peso(remaining)} is left to pay on this PO.`
              : undefined
          }
        >
          <input
            inputMode="decimal"
            required
            value={amount}
            disabled={creating}
            onChange={(event) => setAmount(event.target.value)}
            className={cn(INPUT_CLASS, "font-mono")}
          />
        </Field>
        <Field label="Bank">
          <input
            maxLength={100}
            value={bank}
            disabled={creating}
            onChange={(event) => setBank(event.target.value)}
            className={INPUT_CLASS}
          />
        </Field>
      </div>
      <div className="flex justify-end">
        <PillButton type="submit" size="sm" disabled={!canSubmit}>
          {creating ? "Recording…" : "Record cheque"}
        </PillButton>
      </div>
    </form>
  )
}
