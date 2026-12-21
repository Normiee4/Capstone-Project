"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import {
  useInvoicePreview,
  useIssueInvoice,
} from "@/lib/order-tracking/queries"
import type {
  InvoiceDocumentType,
  InvoiceSelections,
} from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"
import { InvoiceAmounts } from "./invoice-amounts"
import { InvoiceFields, type InvoiceFieldValues } from "./invoice-fields"
import { FIELD_CLASS } from "./search-picker"

// Today in local time as YYYY-MM-DD.
const today = () => new Date().toLocaleDateString("en-CA")

const DOCUMENT_TYPES: {
  value: InvoiceDocumentType
  label: string
  hint: string
}[] = [
  {
    value: "si",
    label: "Sales invoice",
    hint: "Prints with a delivery receipt. Type the number from the invoice pad.",
  },
  {
    value: "wr",
    label: "Warranty receipt",
    hint: "Issued instead of a sales invoice. Zentra gives it the next WR number.",
  },
]

export function InvoiceModal({
  dealId,
  serviceOnly,
  onClose,
}: {
  dealId: string
  serviceOnly: boolean
  onClose: () => void
}) {
  const { pushToast } = useWorkspace()
  const [values, setValues] = React.useState<InvoiceFieldValues>({
    paymentModeId: "",
    paymentTermId: "",
    vatTypeId: "",
    saleCategory: serviceOnly ? "services" : "products",
    isGovernment: false,
  })
  const [documentType, setDocumentType] =
    React.useState<InvoiceDocumentType>("si")
  const [invoiceNumber, setInvoiceNumber] = React.useState("")
  const isWarranty = documentType === "wr"
  const [siDate, setSiDate] = React.useState(today)

  const selections: InvoiceSelections | null =
    values.paymentModeId && values.vatTypeId
      ? {
          payment_mode_id: Number(values.paymentModeId),
          payment_term_id: values.paymentTermId
            ? Number(values.paymentTermId)
            : null,
          vat_type_id: Number(values.vatTypeId),
          sale_category: values.saleCategory,
          is_government: values.isGovernment,
        }
      : null

  const preview = useInvoicePreview(dealId, selections)
  const issue = useIssueInvoice(dealId)

  // An issue error explains the last attempt, so it wins over the preview's.
  const error = issue.error ?? (selections ? preview.error : null)
  const failure = error ? checkFailure(error) : null
  const canIssue =
    selections !== null &&
    preview.isSuccess &&
    !preview.isFetching &&
    (isWarranty || invoiceNumber.trim() !== "") &&
    siDate !== "" &&
    !issue.isPending

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canIssue) return
    issue.mutate(
      {
        ...selections,
        document_type: documentType,
        ...(isWarranty ? {} : { invoice_number: invoiceNumber.trim() }),
        si_date: siDate,
      },
      {
        onSuccess: (invoice) => {
          pushToast({
            tone: "ok",
            title:
              invoice.document_type === "wr"
                ? `Warranty receipt ${invoice.invoice_number} issued`
                : `Invoice ${invoice.invoice_number} and ${invoice.dr_number} issued`,
          })
          onClose()
        },
      }
    )
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!issue.isPending) onClose()
      }}
      title="New invoice"
      subtitle="Issuing it finishes Invoicing. You cannot edit it afterwards."
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={issue.isPending}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="issue-invoice-form"
            size="sm"
            disabled={!canIssue}
          >
            {issue.isPending
              ? "Issuing…"
              : isWarranty
                ? "Issue warranty receipt"
                : "Issue invoice"}
          </PillButton>
        </>
      }
    >
      <form id="issue-invoice-form" onSubmit={submit} className="space-y-5">
        {failure ? <Banner tone="danger" {...failure} /> : null}

        <fieldset className="space-y-2">
          <legend className="text-xs font-medium text-foreground-2">
            Document
          </legend>
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {DOCUMENT_TYPES.map((option) => (
              <label
                key={option.value}
                className="flex cursor-pointer gap-3 rounded-xl border border-border-soft p-3 hover:border-border has-[:checked]:border-signal has-[:checked]:bg-signal-soft/60"
              >
                <input
                  type="radio"
                  name="document_type"
                  value={option.value}
                  checked={documentType === option.value}
                  disabled={issue.isPending}
                  onChange={() => {
                    issue.reset()
                    setDocumentType(option.value)
                  }}
                  className="mt-0.5 accent-signal"
                />
                <span className="space-y-0.5">
                  <span className="block text-sm font-medium text-foreground">
                    {option.label}
                  </span>
                  <span className="block text-xs text-muted-foreground">
                    {option.hint}
                  </span>
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        <InvoiceFields
          values={values}
          onChange={(patch) => {
            issue.reset()
            setValues((current) => ({ ...current, ...patch }))
          }}
          busy={issue.isPending}
        />

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          {isWarranty ? (
            <div className="space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                Warranty receipt number
              </span>
              <p className="flex h-10 items-center text-sm text-muted-foreground">
                Given when you issue it
              </p>
            </div>
          ) : (
            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                Invoice number *
              </span>
              <input
                value={invoiceNumber}
                maxLength={100}
                disabled={issue.isPending}
                onChange={(event) => {
                  issue.reset()
                  setInvoiceNumber(event.target.value)
                }}
                className={FIELD_CLASS}
              />
            </label>
          )}
          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Date *
            </span>
            <input
              type="date"
              value={siDate}
              disabled={issue.isPending}
              onChange={(event) => setSiDate(event.target.value)}
              className={FIELD_CLASS}
            />
          </label>
        </div>

        {selections === null ? (
          <p className="text-sm text-muted-foreground">
            Choose a payment mode and a VAT type to see the amounts.
          </p>
        ) : preview.isPending ? (
          <div
            aria-busy="true"
            aria-label="Computing the amounts"
            className="h-48 animate-pulse rounded-xl bg-muted"
          />
        ) : preview.data ? (
          <InvoiceAmounts amounts={preview.data} />
        ) : null}
      </form>
    </Modal>
  )
}
