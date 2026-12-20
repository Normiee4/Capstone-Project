"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useCreatePurchaseOrder, useLookup } from "@/lib/order-tracking/queries"
import type {
  CreatePoPayload,
  DealDetail,
  DealItemLine,
  Product,
  PurchaseOrderPreview,
  Supplier,
} from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { fmtDec } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { ProductPicker } from "./product-picker"
import { FIELD_CLASS } from "./search-picker"
import { SupplierPicker } from "./supplier-picker"

// Items already covered by an active PO cannot be drafted again (DuplicatePo).
const ACTIVE_PO_STATUSES = ["generated", "partially_received", "received"]

type RowProduct = Pick<
  Product,
  "product_id" | "item_code" | "description" | "suggested_unit_cost"
>

interface RowState {
  included: boolean
  product: RowProduct | null
  warning: string | null
  unitCost: string
}

function initialRows(items: DealItemLine[]): Record<number, RowState> {
  return Object.fromEntries(
    items.map((item) => [
      item.deal_item_id,
      {
        included: true,
        product: item.suggested_product,
        warning: null,
        unitCost: "",
      },
    ])
  )
}

function coveredItems(
  pos: PurchaseOrderPreview[] | undefined
): Map<number, string> {
  const map = new Map<number, string>()
  for (const po of pos ?? []) {
    if (!ACTIVE_PO_STATUSES.includes(po.status)) continue
    for (const item of po.items) {
      if (item.deal_item_id != null && !map.has(item.deal_item_id)) {
        map.set(item.deal_item_id, po.po_number)
      }
    }
  }
  return map
}

// The error can be above the visible part of the modal, so bring it into view.
function scrollToError(node: HTMLDivElement | null) {
  node?.scrollIntoView({ block: "nearest" })
}

function today(): string {
  const now = new Date()
  const month = String(now.getMonth() + 1).padStart(2, "0")
  return `${now.getFullYear()}-${month}-${String(now.getDate()).padStart(2, "0")}`
}

export function CreatePoModal({
  open,
  onClose,
  dealId,
  deal,
  pos,
}: {
  open: boolean
  onClose: () => void
  dealId: string
  deal: DealDetail
  pos: PurchaseOrderPreview[] | undefined
}) {
  // Unmounting on close resets form, error, and success state for free.
  if (!open) return null
  return (
    <CreatePoForm dealId={dealId} deal={deal} pos={pos} onClose={onClose} />
  )
}

function CreatePoForm({
  dealId,
  deal,
  pos,
  onClose,
}: {
  dealId: string
  deal: DealDetail
  pos: PurchaseOrderPreview[] | undefined
  onClose: () => void
}) {
  const create = useCreatePurchaseOrder(dealId)
  const { pushToast } = useWorkspace()
  // Supplier terms only. Client terms belong to Accounting (kind=client).
  const terms = useLookup("payment-terms", { kind: "supplier" })
  const covered = React.useMemo(() => coveredItems(pos), [pos])

  const [poNumber, setPoNumber] = React.useState("")
  const [supplier, setSupplier] = React.useState<Supplier | null>(null)
  const [salesperson, setSalesperson] = React.useState(deal.sales_agent ?? "")
  const [remark, setRemark] = React.useState("")
  const [paymentTermId, setPaymentTermId] = React.useState("")
  const [ewt, setEwt] = React.useState(false)
  const [requestDate, setRequestDate] = React.useState(today)
  const [deliveryDays, setDeliveryDays] = React.useState("")
  const [shipTo, setShipTo] = React.useState("")
  const [rows, setRows] = React.useState<Record<number, RowState>>(() =>
    initialRows(deal.items)
  )
  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)

  const busy = create.isPending
  // The PO list can refresh while this form is open, so check coverage here too.
  const isIncluded = (item: DealItemLine) =>
    rows[item.deal_item_id].included && !covered.has(item.deal_item_id)
  const included = deal.items.filter(isIncluded)
  const total = included.reduce(
    (sum, item) =>
      sum + item.quantity * (Number(rows[item.deal_item_id].unitCost) || 0),
    0
  )

  function firstMissing(): string | null {
    if (!supplier) return "Choose a supplier"
    if (!poNumber.trim()) return "Enter a PO number"
    if (!salesperson.trim()) return "Enter the salesperson"
    if (!remark.trim()) return "Enter the deal remark"
    if (included.length === 0) return "Include at least one item"
    if (included.some((item) => !rows[item.deal_item_id].product)) {
      return "Choose a catalog product for every included item"
    }
    if (
      included.some((item) => !(Number(rows[item.deal_item_id].unitCost) > 0))
    ) {
      return "Enter a unit cost above zero for every included item"
    }
    return null
  }
  const missing = firstMissing()

  function setRow(dealItemId: number, patch: Partial<RowState>) {
    setRows((current) => ({
      ...current,
      [dealItemId]: { ...current[dealItemId], ...patch },
    }))
  }

  function chooseSupplier(next: Supplier | null) {
    setSupplier(next)
    setPaymentTermId(String(next?.default_payment_term_id ?? ""))
    setEwt(next?.default_ewt ?? false)
    // The last cost was looked up for the previous supplier.
    setRows((current) =>
      Object.fromEntries(
        Object.entries(current).map(([id, row]) => [
          id,
          {
            ...row,
            product: row.product && {
              ...row.product,
              suggested_unit_cost: null,
            },
          },
        ])
      )
    )
  }

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (missing || !supplier || busy) return
    const payload: CreatePoPayload = {
      po_number: poNumber.trim(),
      source_type: "customer_order",
      supplier_id: supplier.supplier_id,
      salesperson_name: salesperson.trim(),
      deal_remark: remark.trim(),
      ewt,
      request_date: requestDate || null,
      delivery_days: deliveryDays ? Number(deliveryDays) : null,
      ship_to: shipTo.trim() || null,
      items: included.flatMap((item) => {
        const { product, unitCost } = rows[item.deal_item_id]
        return product
          ? [
              {
                deal_item_id: item.deal_item_id,
                product_id: product.product_id,
                quantity_ordered: item.quantity,
                unit_cost: Number(unitCost),
              },
            ]
          : []
      }),
    }
    // Without the list the term cannot be shown, so the server applies the
    // supplier's default. With it, send exactly what the select shows.
    if (terms.data) {
      const shown = terms.data.find((term) => String(term.id) === paymentTermId)
      payload.payment_term_id = shown?.id ?? null
    }
    setFailure(null)
    create.mutate(payload, {
      onSuccess: () => {
        pushToast({
          tone: "ok",
          title: "Purchase order created",
          detail: `PO ${payload.po_number}`,
        })
        onClose()
      },
      onError: (error) => {
        const nextFailure = checkFailure(error)
        setFailure(nextFailure)
        pushToast({
          tone: "danger",
          title: nextFailure.title,
          detail: nextFailure.description,
        })
      },
    })
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="New purchase order"
      subtitle={`Draft a PO for ${deal.deal_number}. One PO covers one supplier.`}
      maxWidth="max-w-3xl"
      footer={
        <>
          <p
            role="status"
            className="mr-auto text-[11px] text-muted-foreground"
          >
            {busy ? null : missing}
          </p>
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
            form="create-po-form"
            size="sm"
            disabled={busy || missing != null}
          >
            {busy ? "Creating…" : "Create PO"}
          </PillButton>
        </>
      }
    >
      <form id="create-po-form" onSubmit={submit} className="space-y-5">
        {failure ? (
          <div ref={scrollToError} role="alert">
            <Banner
              tone="danger"
              title={failure.title}
              description={failure.description}
            />
          </div>
        ) : null}

        <div className="space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Supplier *
          </span>
          <SupplierPicker
            supplier={supplier}
            onChange={chooseSupplier}
            disabled={busy}
          />
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="PO number *">
            <input
              value={poNumber}
              disabled={busy}
              maxLength={100}
              onChange={(event) => setPoNumber(event.target.value)}
              placeholder="Must be unique"
              className={FIELD_CLASS}
            />
          </Field>
          <Field label="Salesperson *">
            <input
              value={salesperson}
              disabled={busy}
              maxLength={255}
              onChange={(event) => setSalesperson(event.target.value)}
              className={FIELD_CLASS}
            />
          </Field>
          <Field label="Payment term">
            <select
              value={paymentTermId}
              disabled={busy || terms.isPending}
              onChange={(event) => setPaymentTermId(event.target.value)}
              className={cn(FIELD_CLASS, terms.isPending && "animate-pulse")}
            >
              <option value="">{terms.isPending ? "Loading…" : "None"}</option>
              {terms.data?.map((term) => (
                <option key={term.id} value={term.id}>
                  {term.name}
                </option>
              ))}
            </select>
          </Field>
          <label className="flex cursor-pointer items-center gap-2 self-end py-2 text-xs font-medium text-foreground-2">
            <input
              type="checkbox"
              checked={ewt}
              disabled={busy}
              onChange={(event) => setEwt(event.target.checked)}
              className="size-4 rounded border-border"
            />
            Has EWT (expanded withholding tax)
          </label>
          <Field label="Request date">
            <input
              type="date"
              value={requestDate}
              disabled={busy}
              onChange={(event) => setRequestDate(event.target.value)}
              className={FIELD_CLASS}
            />
          </Field>
          <Field label="Delivery days">
            <input
              type="number"
              min="0"
              max="3650"
              step="1"
              value={deliveryDays}
              disabled={busy}
              onChange={(event) => setDeliveryDays(event.target.value)}
              placeholder="Days the supplier needs"
              className={FIELD_CLASS}
            />
          </Field>
          <Field label="Ship to" className="sm:col-span-2">
            <input
              value={shipTo}
              disabled={busy}
              maxLength={1000}
              onChange={(event) => setShipTo(event.target.value)}
              placeholder="Leave blank to use the default iFixz address"
              className={FIELD_CLASS}
            />
          </Field>
          <Field label="Deal remark *" className="sm:col-span-2">
            <textarea
              value={remark}
              disabled={busy}
              maxLength={5000}
              rows={2}
              onChange={(event) => setRemark(event.target.value)}
              className={FIELD_CLASS}
            />
          </Field>
        </div>

        {terms.isError ? (
          <Banner
            tone="warn"
            title="Payment terms unavailable"
            description="The list could not load. The PO will use the supplier's default term, which you can change while it is a draft."
          />
        ) : null}

        <fieldset className="space-y-3">
          <legend className="text-xs font-medium text-foreground-2">
            Items from this supplier *
          </legend>
          <ul className="divide-y divide-border-soft rounded-xl border border-border-soft">
            {deal.items.map((item) => (
              <ItemRow
                key={item.deal_item_id}
                item={item}
                row={rows[item.deal_item_id]}
                included={isIncluded(item)}
                coveredBy={covered.get(item.deal_item_id)}
                supplier={supplier}
                busy={busy}
                onChange={(patch) => setRow(item.deal_item_id, patch)}
              />
            ))}
          </ul>
          <div className="flex items-baseline justify-between gap-4 px-4">
            <p className="text-[11px] text-muted-foreground">
              Quantities come from the deal. Untick items you will buy from
              another supplier.
            </p>
            <p className="shrink-0 text-xs font-semibold text-foreground">
              Total{" "}
              <span className="ml-1 font-mono text-sm tabular-nums">
                ₱{fmtDec(total, 2)}
              </span>
            </p>
          </div>
        </fieldset>
      </form>
    </Modal>
  )
}

function Field({
  label,
  className,
  children,
}: {
  label: string
  className?: string
  children: React.ReactNode
}) {
  return (
    <label className={cn("block space-y-1.5", className)}>
      <span className="text-xs font-medium text-foreground-2">{label}</span>
      {children}
    </label>
  )
}

function ItemRow({
  item,
  row,
  included,
  coveredBy,
  supplier,
  busy,
  onChange,
}: {
  item: DealItemLine
  row: RowState
  included: boolean
  coveredBy: string | undefined
  supplier: Supplier | null
  busy: boolean
  onChange: (patch: Partial<RowState>) => void
}) {
  const suggested = row.product?.suggested_unit_cost

  return (
    <li className="space-y-3 px-4 py-3.5">
      <label className="flex items-start gap-3">
        <input
          type="checkbox"
          checked={included}
          disabled={Boolean(coveredBy) || busy}
          onChange={(event) => onChange({ included: event.target.checked })}
          className="mt-0.5 size-4 rounded border-border disabled:opacity-40"
        />
        <span className="min-w-0 flex-1 text-sm font-medium text-foreground">
          {item.product_name}
          {coveredBy ? (
            <span className="block text-[11px] font-normal text-muted-foreground">
              Already on PO {coveredBy}
            </span>
          ) : null}
        </span>
        <span className="shrink-0 text-xs text-foreground-2 tabular-nums">
          Qty {item.quantity}
        </span>
      </label>

      {included ? (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem] sm:pl-7">
          <div className="space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Catalog product *
            </span>
            <ProductPicker
              itemName={item.product_name}
              supplierId={supplier?.supplier_id ?? null}
              product={row.product}
              onChange={(product, warning) =>
                onChange({ product, warning: warning ?? null })
              }
              disabled={busy}
            />
            {item.suggested_product &&
            row.product?.product_id === item.suggested_product.product_id ? (
              <p className="text-[11px] text-muted-foreground">
                Suggested from the product name. Check that it is the right one.
              </p>
            ) : null}
            {row.warning ? (
              <p role="status" className="text-[11px] text-warn-text">
                {row.warning} The new product was saved. Check that it is not a
                duplicate.
              </p>
            ) : null}
          </div>
          <div className="space-y-1.5">
            <Field label="Unit cost *">
              <input
                type="number"
                min="0"
                step="0.01"
                inputMode="decimal"
                value={row.unitCost}
                disabled={busy}
                aria-label={`Unit cost for ${item.product_name}`}
                onChange={(event) => onChange({ unitCost: event.target.value })}
                placeholder="0.00"
                className={cn(FIELD_CLASS, "text-right font-mono tabular-nums")}
              />
            </Field>
            {suggested && Number(suggested) !== Number(row.unitCost) ? (
              <button
                type="button"
                disabled={busy}
                onClick={() => onChange({ unitCost: suggested })}
                className="text-left text-[11px] font-medium text-signal hover:underline"
              >
                Use last cost ₱{fmtDec(suggested, 2)}
              </button>
            ) : null}
          </div>
        </div>
      ) : null}
    </li>
  )
}
