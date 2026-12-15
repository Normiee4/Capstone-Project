"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useCreatePurchaseOrder, useLookup } from "@/lib/order-tracking/queries"
import { PO_SOURCE_LABELS } from "@/lib/order-tracking/stages"
import type {
  CreatePoPayload,
  DealDetail,
  DealItemLine,
  PoSourceType,
  PurchaseOrderPreview,
} from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"

const FIELD_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

const SOURCE_TYPES: PoSourceType[] = ["customer_order", "reserved"]

// Items already covered by an active PO cannot be drafted again (DuplicatePo).
const ACTIVE_PO_STATUSES = ["generated", "partially_received", "received"]

interface RowState {
  included: boolean
  unitCost: string
}

function initialRows(
  items: DealItemLine[],
  covered: Map<number, string>
): Record<number, RowState> {
  return Object.fromEntries(
    items.map((item) => [
      item.deal_item_id,
      { included: !covered.has(item.deal_item_id), unitCost: "" },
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
      if (!map.has(item.deal_item_id)) map.set(item.deal_item_id, po.po_number)
    }
  }
  return map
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
  // Supplier terms only — client terms belong to Accounting (kind=client).
  const terms = useLookup("payment-terms", { kind: "supplier" })
  const covered = React.useMemo(() => coveredItems(pos), [pos])

  const [poNumber, setPoNumber] = React.useState("")
  const [sourceType, setSourceType] = React.useState<PoSourceType>(
    "customer_order"
  )
  const [supplierName, setSupplierName] = React.useState("")
  const [paymentTermId, setPaymentTermId] = React.useState("")
  const [rows, setRows] = React.useState<Record<number, RowState>>(() =>
    initialRows(deal.items, covered)
  )
  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)

  const included = deal.items.filter((item) => rows[item.deal_item_id]?.included)
  const trimmedNumber = poNumber.trim()
  const trimmedSupplier = supplierName.trim()
  const supplierOk =
    sourceType !== "customer_order" || trimmedSupplier.length > 0
  const costsOk = included.every((item) => {
    const raw = rows[item.deal_item_id].unitCost.trim()
    if (!raw) return false
    const value = Number(raw)
    return Number.isFinite(value) && value > 0
  })
  const canSubmit =
    trimmedNumber.length > 0 &&
    trimmedNumber.length <= 100 &&
    supplierOk &&
    costsOk &&
    included.length > 0 &&
    !create.isPending

  function setRow(dealItemId: number, patch: Partial<RowState>) {
    setRows((current) => ({
      ...current,
      [dealItemId]: { ...current[dealItemId], ...patch },
    }))
  }

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    const payload: CreatePoPayload = {
      po_number: trimmedNumber,
      source_type: sourceType,
      supplier_name: trimmedSupplier || null,
      payment_term_id: paymentTermId ? Number(paymentTermId) : null,
      items: included.map((item) => ({
        deal_item_id: item.deal_item_id,
        quantity: item.quantity,
        unit_cost: Number(rows[item.deal_item_id].unitCost),
      })),
    }
    setFailure(null)
    create.mutate(payload, { onSuccess: onClose, onError: (error) => setFailure(checkFailure(error)) })
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="New purchase order"
      subtitle={`Draft a PO for ${deal.deal_number} from its line items.`}
      maxWidth="max-w-2xl"
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={create.isPending}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="create-po-form"
            size="sm"
            disabled={!canSubmit}
            title={
              canSubmit
                ? undefined
                : trimmedNumber.length > 100
                  ? "PO number is limited to 100 characters"
                  : !supplierOk
                    ? "A supplier is required for a customer order"
                    : included.length === 0
                      ? "Include at least one line item"
                      : !costsOk
                        ? "Enter a unit cost above zero for every included item"
                        : "Creating…"
            }
          >
            {create.isPending ? "Creating…" : "Create PO"}
          </PillButton>
        </>
      }
    >
      <form id="create-po-form" onSubmit={submit} className="space-y-4">
        {failure ? (
          <Banner
            tone="danger"
            title={failure.title}
            description={failure.description}
          />
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              PO number *
            </span>
            <input
              autoFocus
              value={poNumber}
              disabled={create.isPending}
              maxLength={100}
              onChange={(event) => setPoNumber(event.target.value)}
              placeholder="Typed, unique number"
              className={FIELD_CLASS}
            />
          </label>

          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Source *
            </span>
            <select
              value={sourceType}
              disabled={create.isPending}
              onChange={(event) =>
                setSourceType(event.target.value as PoSourceType)
              }
              className={FIELD_CLASS}
            >
              {SOURCE_TYPES.map((source) => (
                <option key={source} value={source}>
                  {PO_SOURCE_LABELS[source]}
                </option>
              ))}
            </select>
          </label>

          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Supplier {sourceType === "customer_order" ? "*" : ""}
            </span>
            <input
              value={supplierName}
              disabled={create.isPending}
              maxLength={255}
              onChange={(event) => setSupplierName(event.target.value)}
              placeholder={
                sourceType === "customer_order"
                  ? "Required for customer orders"
                  : "Optional for reserved stock"
              }
              className={FIELD_CLASS}
            />
          </label>

          <label className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              Supplier payment term
            </span>
            <select
              value={paymentTermId}
              disabled={create.isPending || terms.isPending}
              onChange={(event) => setPaymentTermId(event.target.value)}
              className={cn(FIELD_CLASS, terms.isPending && "animate-pulse")}
            >
              <option value="">
                {terms.isPending ? "Loading…" : "None"}
              </option>
              {terms.data?.map((term) => (
                <option key={term.id} value={term.id}>
                  {term.name}
                  {term.days != null ? ` · ${term.days} days` : ""}
                </option>
              ))}
            </select>
          </label>
        </div>

        {terms.isError ? (
          <Banner
            tone="warn"
            title="Supplier terms unavailable"
            description="The payment-term list could not load. The PO can still be created without one."
          />
        ) : null}

        <div className="overflow-hidden rounded-xl border border-border-soft">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                <th className="py-3 pr-3 pl-4 font-semibold">Include</th>
                <th className="px-3 py-3 font-semibold">Product</th>
                <th className="px-3 py-3 text-right font-semibold">Qty</th>
                <th className="py-3 pr-4 pl-3 text-right font-semibold">
                  Unit cost *
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border-soft">
              {deal.items.map((item) => {
                const row = rows[item.deal_item_id]
                const coveredBy = covered.get(item.deal_item_id)
                const locked = Boolean(coveredBy) || create.isPending
                return (
                  <tr
                    key={item.deal_item_id}
                    className="hover:bg-background/40"
                  >
                    <td className="py-3 pr-3 pl-4">
                      <input
                        type="checkbox"
                        checked={row?.included ?? false}
                        disabled={locked}
                        aria-label={`Include ${item.product_name}`}
                        onChange={(event) =>
                          setRow(item.deal_item_id, {
                            included: event.target.checked,
                          })
                        }
                        className="size-4 rounded border-border disabled:opacity-40"
                      />
                    </td>
                    <td className="px-3 py-3">
                      <span className="font-medium text-foreground">
                        {item.product_name}
                      </span>
                      {coveredBy ? (
                        <span className="block text-[11px] text-muted-foreground">
                          Already on PO {coveredBy}
                        </span>
                      ) : null}
                    </td>
                    <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                      {item.quantity}
                    </td>
                    <td className="py-3 pr-4 pl-3 text-right">
                      <input
                        type="number"
                        min="0"
                        step="0.01"
                        inputMode="decimal"
                        value={row?.unitCost ?? ""}
                        disabled={locked || !(row?.included ?? false)}
                        aria-label={`Unit cost for ${item.product_name}`}
                        onChange={(event) =>
                          setRow(item.deal_item_id, {
                            unitCost: event.target.value,
                          })
                        }
                        placeholder="0.00"
                        className={cn(
                          FIELD_CLASS,
                          "w-28 text-right font-mono tabular-nums"
                        )}
                      />
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
        <p className="text-[11px] text-muted-foreground">
          Quantities match the deal exactly — the backend rejects any other
          amount. Items already on a generated PO cannot be drafted again.
        </p>
      </form>
    </Modal>
  )
}
