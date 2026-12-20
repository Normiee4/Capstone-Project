"use client"

import * as React from "react"
import { PackageCheck, Search } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import {
  useLookupPurchaseOrder,
  useReceiveReport,
} from "@/lib/order-tracking/queries"
import {
  PO_SOURCE_LABELS,
  PO_STATUS_META,
  STAGE_STATUS_META,
} from "@/lib/order-tracking/stages"
import type {
  ReceivePayload,
  ReceiveResponse,
  StageDetail,
} from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { useWorkspace } from "@/lib/workspace/store"
import { ReceivingReports } from "./receiving-reports"

const FIELD_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

interface Props {
  dealId: string
  inventoryStage: StageDetail | undefined
  canReceive: boolean
  stagePending: boolean
}

// Barcode scanners press Enter after each scan, so a new line also separates.
function parseSerials(raw: string): string[] {
  return raw
    .split(/[,\n]/)
    .map((serial) => serial.trim())
    .filter((serial) => serial.length > 0)
}

export function InventoryPanel({
  dealId,
  inventoryStage,
  canReceive,
  stagePending,
}: Props) {
  const lookup = useLookupPurchaseOrder()
  const receive = useReceiveReport(dealId)
  const { pushToast } = useWorkspace()

  const status = inventoryStage?.status ?? "not_started"
  const stageMeta = STAGE_STATUS_META[status]
  const stageOpen = status === "in_progress" || status === "partial"

  const [poNumberInput, setPoNumberInput] = React.useState("")
  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)
  const [quantities, setQuantities] = React.useState<Record<number, string>>({})
  const [serials, setSerials] = React.useState<Record<number, string>>({})
  const [costs, setCosts] = React.useState<Record<number, string>>({})
  const [drNumber, setDrNumber] = React.useState("")
  const [supplierInvoice, setSupplierInvoice] = React.useState("")
  const [result, setResult] = React.useState<ReceiveResponse | null>(null)

  const po = lookup.data ?? null
  const lookupEnabled = canReceive && !stagePending && !lookup.isPending

  function submitLookup(event: React.FormEvent) {
    event.preventDefault()
    runLookup(poNumberInput.trim())
  }

  function runLookup(value: string) {
    if (!value || !lookupEnabled) return
    setPoNumberInput(value)
    setFailure(null)
    setResult(null)
    lookup.mutate(value, {
      onSuccess: (data) => {
        // A saved report brings back what was entered. Otherwise every line
        // starts at its full open quantity.
        const saved = data.active_report
        const savedItem = (id: number) =>
          saved?.items.find((item) => item.po_item_id === id)
        setQuantities(
          Object.fromEntries(
            data.items.map((item) => [
              item.po_item_id,
              String(
                saved
                  ? (savedItem(item.po_item_id)?.quantity_received ?? 0)
                  : item.quantity_open
              ),
            ])
          )
        )
        setSerials(
          Object.fromEntries(
            data.items.map((item) => [
              item.po_item_id,
              savedItem(item.po_item_id)?.serials.join("\n") ?? "",
            ])
          )
        )
        setDrNumber("")
        pushToast({
          tone: "ok",
          title: "Purchase order found",
          detail: `PO ${data.po_number}`,
        })
      },
      onError: (error) => {
        const nextFailure = checkFailure(error)
        setFailure(nextFailure)
        pushToast({
          tone: "danger",
          title: nextFailure.title,
          detail: nextFailure.description,
        })
        setCosts(
          Object.fromEntries(
            data.items.map((item) => [
              item.po_item_id,
              savedItem(item.po_item_id)?.unit_cost ?? item.unit_cost,
            ])
          )
        )
        setDrNumber(saved?.dr_number ?? "")
        setSupplierInvoice(saved?.supplier_invoice_number ?? "")
      },
    })
  }

  const rows = (po?.items ?? []).map((item) => {
    // Fallback to the full open quantity so inputs are correct even before
    // the lookup success state lands.
    const open = Number(quantities[item.po_item_id] ?? item.quantity_open)
    const serialList = parseSerials(serials[item.po_item_id] ?? "")
    const qtyValid =
      Number.isInteger(open) && open >= 0 && open <= item.quantity_open
    const cost = (costs[item.po_item_id] ?? item.unit_cost).trim()
    const costValid = /^\d+(\.\d{1,2})?$/.test(cost) && Number(cost) > 0
    const costDiffers = costValid && Number(cost) !== Number(item.unit_cost)
    return { item, open, serialList, qtyValid, cost, costValid, costDiffers }
  })
  const payloadRows = rows.filter((row) => row.open > 0)
  const serialsValid = rows.every((row) => row.serialList.length <= row.open)
  const costsValid = payloadRows.every((row) => row.costValid)
  // A restock PO belongs to no deal, so this deal's stage does not matter.
  const openForReceiving = stageOpen || (po !== null && po.deal_id === null)
  const canReceiveItems =
    Boolean(po) &&
    canReceive &&
    openForReceiving &&
    !stagePending &&
    payloadRows.length > 0 &&
    rows.every((row) => row.qtyValid) &&
    serialsValid &&
    costsValid &&
    !receive.isPending

  const receiveTitle = !po
    ? undefined
    : stagePending
      ? "Checking your Inventory stage assignment…"
      : !canReceive
        ? "You can't receive stock for this deal"
        : !openForReceiving
          ? "Inventory must be in progress"
          : payloadRows.length === 0
            ? "Enter a quantity above zero for at least one item"
            : !rows.every((row) => row.qtyValid)
              ? "Quantities must be whole numbers within the open amount"
              : !serialsValid
                ? "Serial count can't exceed the received quantity"
                : !costsValid
                  ? "Unit costs must be above zero, with at most two decimals"
                  : undefined

  function runReceive(post: boolean) {
    if (!po || !canReceiveItems) return
    const payload: ReceivePayload = {
      dr_number: drNumber.trim() || null,
      supplier_invoice_number: supplierInvoice.trim() || null,
      items: payloadRows.map((row) => ({
        po_item_id: row.item.po_item_id,
        quantity: row.open,
        unit_cost: row.cost,
        serials: row.serialList,
      })),
    }
    setFailure(null)
    receive.mutate(payload, {
      onSuccess: (response) => {
        setResult(response)
        pushToast({
          tone: "ok",
          title: "Items received",
          detail: `RR ${response.rr_number} created`,
        })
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
    receive.mutate(
      {
        poNumber: po.po_number,
        rrId: po.active_report?.rr_id ?? null,
        post,
        payload,
      },
      {
        onSuccess: (response) => {
          if (post) {
            setResult(response)
            return
          }
          pushToast({ tone: "ok", title: `${response.rr_number} saved` })
          // Reload the PO so the next save updates this report.
          runLookup(po.po_number)
        },
        onError: (error) => setFailure(checkFailure(error)),
      }
    )
  }

  function reset() {
    lookup.reset()
    receive.reset()
    setResult(null)
    setFailure(null)
    setPoNumberInput("")
  }

  const poStatus = po ? PO_STATUS_META[po.status] : null

  return (
    <Panel>
      <PanelHeader
        title="Receiving"
        subtitle={po ? `PO ${po.po_number}` : "Look up a PO to receive stock"}
        subtitle={po ? po.po_number : "Look up a PO to receive stock"}
        actions={
          <StatusChip dot tone={stageMeta.tone} label={stageMeta.label} />
        }
      />

      <form
        onSubmit={submitLookup}
        className="flex flex-wrap items-end gap-3 border-b border-border-soft px-6 py-4"
      >
        <label className="min-w-40 flex-1 space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            PO number
          </span>
          <input
            value={poNumberInput}
            disabled={lookup.isPending || Boolean(result)}
            maxLength={100}
            onChange={(event) => setPoNumberInput(event.target.value)}
            placeholder="e.g. PO-2026-001"
            className={FIELD_CLASS}
          />
        </label>
        <PillButton
          type="submit"
          variant="outline"
          size="sm"
          disabled={!lookupEnabled || !poNumberInput.trim()}
          title={
            lookupEnabled || !poNumberInput.trim()
              ? undefined
              : "You can't look up purchase orders for this deal"
          }
        >
          <Search className="size-3.5" />
          {lookup.isPending ? "Looking…" : "Look up"}
        </PillButton>
      </form>

      <div className="px-6 py-5">
        {failure ? (
          <div className="mb-4">
            <Banner
              tone="danger"
              title={failure.title}
              description={failure.description}
            />
          </div>
        ) : null}

        {result ? (
          <div className="space-y-4">
            <Banner
              tone="ok"
              title={`Receiving report ${result.rr_number} posted`}
              description={`${result.po_number} is now ${PO_STATUS_META[
                result.po_status
              ].label.toLowerCase()}. The items were added to stock.`}
            />
            {result.warnings.map((warning) => (
              <Banner
                key={warning.code}
                tone="warn"
                title="Supplier cost differs from the PO"
                description={`${warning.message}${result.deal_id === null ? "" : " Purchasing can see this in the order activity."}`}
              />
            ))}
            <ul className="space-y-1.5">
              {result.items.map((item) => (
                <li
                  key={item.rr_item_id}
                  className="flex flex-wrap items-baseline justify-between gap-2 rounded-lg border border-border-soft bg-background px-4 py-2.5 text-xs"
                >
                  <span className="font-medium text-foreground">
                    {item.product_name}
                  </span>
                  <span className="font-mono text-foreground-2 tabular-nums">
                    +{item.quantity_received}
                    {item.serials.length > 0
                      ? ` · S/N ${item.serials.join(", ")}`
                      : ""}
                  </span>
                </li>
              ))}
            </ul>
            <PillButton variant="secondary" size="sm" onClick={reset}>
              Look up another PO
            </PillButton>
          </div>
        ) : lookup.isPending ? (
          <div
            className="space-y-3"
            aria-busy="true"
            aria-label="Looking up purchase order"
          >
            <div className="h-6 w-1/3 animate-pulse rounded bg-muted" />
            <div className="h-24 animate-pulse rounded bg-muted" />
          </div>
        ) : !po ? (
          <EmptyState
            compact
            icon={<PackageCheck className="size-5" />}
            title="Look up a purchase order"
            description="Enter a PO number to see its open items and receive stock against it."
          />
        ) : (
          <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-2">
              <StatusChip
                mono
                label={po.po_number}
                tone={poStatus?.tone ?? "neutral"}
                dot
              />
              {po.supplier_name ? (
                <StatusChip label={po.supplier_name} />
              ) : null}
              <StatusChip
                label={PO_SOURCE_LABELS[po.source_type] ?? po.source_type}
              />
            </div>

            {po.active_report ? (
              <Banner
                tone="info"
                title={`Continuing ${po.active_report.rr_number}`}
                description="This report is saved but not posted, so its items are not in stock yet."
              />
            ) : null}

            <div className="overflow-x-auto rounded-xl border border-border-soft">
              <table className="w-full text-left text-xs">
                <thead>
                  <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                    <th className="py-3 pr-3 pl-4 font-semibold">Product</th>
                    <th className="px-3 py-3 text-right font-semibold">
                      Ordered
                    </th>
                    <th className="px-3 py-3 text-right font-semibold">
                      Received
                    </th>
                    <th className="px-3 py-3 text-right font-semibold">Open</th>
                    <th className="px-3 py-3 text-right font-semibold">
                      Receive qty
                    </th>
                    <th className="py-3 pr-4 pl-3 font-semibold">
                      Serials (optional)
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border-soft">
                  {rows.map(({ item, open, qtyValid }) => {
                    const disabled =
                      receive.isPending || item.quantity_open === 0
                    return (
                      <tr
                        key={item.po_item_id}
                        className="hover:bg-background/40"
                      >
                        <td className="py-3 pr-3 pl-4 font-medium text-foreground">
                          {item.product_name}
                          {item.quantity_open === 0 ? (
                            <span className="block text-[11px] text-muted-foreground">
                              Fully received
                            </span>
                          ) : null}
                        </td>
                        <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                          {item.quantity_ordered}
                        </td>
                        <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                          {item.quantity_received}
                        </td>
                        <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                          {item.quantity_open}
                        </td>
                        <td className="px-3 py-3 text-right">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Supplier invoice number
                </span>
                <input
                  value={supplierInvoice}
                  disabled={receive.isPending}
                  maxLength={100}
                  onChange={(event) => setSupplierInvoice(event.target.value)}
                  className={FIELD_CLASS}
                />
              </label>
              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  DR number
                </span>
                <input
                  value={drNumber}
                  disabled={receive.isPending}
                  maxLength={100}
                  onChange={(event) => setDrNumber(event.target.value)}
                  className={FIELD_CLASS}
                />
              </label>
            </div>

            <ul className="divide-y divide-border-soft rounded-xl border border-border-soft">
              {rows.map(({ item, open, qtyValid, costValid, costDiffers }) => {
                const disabled = receive.isPending || item.quantity_open === 0
                return (
                  <li key={item.po_item_id} className="space-y-3 px-4 py-4">
                    <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                      <p className="min-w-0 text-sm font-medium break-words text-foreground">
                        {item.product_name}
                        {item.item_code ? (
                          <span className="block font-mono text-xs font-normal text-muted-foreground">
                            {item.item_code}
                          </span>
                        ) : null}
                      </p>
                      <p className="text-xs text-muted-foreground tabular-nums">
                        {item.quantity_open === 0
                          ? `All ${item.quantity_ordered} received`
                          : `${item.quantity_received} of ${item.quantity_ordered} received`}
                      </p>
                    </div>
                    {item.quantity_open > 0 ? (
                      <div className="grid grid-cols-2 items-start gap-3 sm:grid-cols-[6rem_8rem_minmax(0,1fr)]">
                        <label className="block space-y-1.5">
                          <span className="text-xs text-muted-foreground">
                            Quantity
                          </span>
                          <input
                            type="number"
                            min={0}
                            max={item.quantity_open}
                            step={1}
                            inputMode="numeric"
                            value={
                              quantities[item.po_item_id] ??
                              String(item.quantity_open)
                            }
                            disabled={disabled}
                            aria-label={`Quantity to receive for ${item.product_name}`}
                            onChange={(event) =>
                              setQuantities((current) => ({
                                ...current,
                                [item.po_item_id]: event.target.value,
                              }))
                            }
                            className={cn(
                              FIELD_CLASS,
                              "text-right font-mono tabular-nums",
                              !qtyValid && "border-danger"
                            )}
                          />
                        </label>
                        <label className="block space-y-1.5">
                          <span className="text-xs text-muted-foreground">
                            Unit cost
                          </span>
                          <input
                            inputMode="decimal"
                            value={costs[item.po_item_id] ?? item.unit_cost}
                            disabled={disabled || open === 0}
                            maxLength={16}
                            aria-label={`Unit cost for ${item.product_name}`}
                            onChange={(event) =>
                              setCosts((current) => ({
                                ...current,
                                [item.po_item_id]: event.target.value,
                              }))
                            }
                            className={cn(
                              FIELD_CLASS,
                              "text-right font-mono tabular-nums",
                              open > 0 && !costValid && "border-danger"
                            )}
                          />
                          {costDiffers && open > 0 ? (
                            <span className="block text-right text-xs text-warn-text">
                              PO cost {item.unit_cost}
                            </span>
                          ) : null}
                        </label>
                        <label className="col-span-2 block space-y-1.5 sm:col-span-1">
                          <span className="text-xs text-muted-foreground">
                            Serial numbers, one per line
                          </span>
                          <textarea
                            rows={2}
                            value={serials[item.po_item_id] ?? ""}
                            disabled={disabled || open === 0}
                            onChange={(event) =>
                              setSerials((current) => ({
                                ...current,
                                [item.po_item_id]: event.target.value,
                              }))
                            }
                            placeholder={
                              item.is_serialized ? "Scan or type" : "Optional"
                            }
                            aria-label={`Serial numbers for ${item.product_name}`}
                            className={cn(FIELD_CLASS, "resize-y font-mono")}
                          />
                        </label>
                      </div>
                    ) : null}
                  </li>
                )
              })}
            </ul>

            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-[11px] text-muted-foreground">
                Posting adds the items to stock. Set a line to zero if it has
                not arrived.
              </p>
              <div className="flex flex-wrap gap-2">
                <PillButton
                  type="button"
                  variant="secondary"
                  size="sm"
                  disabled={!canReceiveItems}
                  title={receiveTitle}
                  onClick={() => runReceive(false)}
                >
                  Save for later
                </PillButton>
                <PillButton
                  type="button"
                  size="sm"
                  disabled={!canReceiveItems}
                  title={receiveTitle}
                  onClick={() => runReceive(true)}
                >
                  {receive.isPending ? "Saving…" : "Post report"}
                </PillButton>
              </div>
            </div>
          </div>
        )}
      </div>

      <ReceivingReports
        dealId={dealId}
        onContinue={
          canReceive
            ? (poNumber) => {
                setResult(null)
                runLookup(poNumber)
              }
            : undefined
        }
      />
    </Panel>
  )
}
