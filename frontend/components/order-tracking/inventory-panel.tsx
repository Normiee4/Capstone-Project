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

const FIELD_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

interface Props {
  dealId: string
  inventoryStage: StageDetail | undefined
  canReceive: boolean
  stagePending: boolean
}

function parseSerials(raw: string): string[] {
  return raw
    .split(",")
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
  const [drNumber, setDrNumber] = React.useState("")
  const [result, setResult] = React.useState<ReceiveResponse | null>(null)

  const po = lookup.data ?? null
  const lookupEnabled = canReceive && !stagePending && !lookup.isPending

  function runLookup(event: React.FormEvent) {
    event.preventDefault()
    const value = poNumberInput.trim()
    if (!value || !lookupEnabled) return
    setFailure(null)
    setResult(null)
    lookup.mutate(value, {
      onSuccess: (data) => {
        // Default every open line to its full open quantity — partials are an edit away.
        setQuantities(
          Object.fromEntries(
            data.items.map((item) => [
              item.po_item_id,
              item.quantity_open > 0 ? String(item.quantity_open) : "0",
            ])
          )
        )
        setSerials(
          Object.fromEntries(data.items.map((item) => [item.po_item_id, ""]))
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
    return { item, open, serialList, qtyValid }
  })
  const payloadRows = rows.filter((row) => row.open > 0)
  const serialsValid = rows.every((row) => row.serialList.length <= row.open)
  const canReceiveItems =
    Boolean(po) &&
    canReceive &&
    stageOpen &&
    !stagePending &&
    payloadRows.length > 0 &&
    rows.every((row) => row.qtyValid) &&
    serialsValid &&
    !receive.isPending

  const receiveTitle = !po
    ? undefined
    : stagePending
      ? "Checking your Inventory stage assignment…"
      : !canReceive
        ? "You can't receive stock for this deal"
        : !stageOpen
          ? "Inventory must be in progress"
          : payloadRows.length === 0
            ? "Enter a quantity above zero for at least one item"
            : !rows.every((row) => row.qtyValid)
              ? "Quantities must be whole numbers within the open amount"
              : !serialsValid
                ? "Serial count can't exceed the received quantity"
                : undefined

  function runReceive() {
    if (!po || !canReceiveItems) return
    const payload: ReceivePayload = {
      po_number: po.po_number,
      dr_number: drNumber.trim() || null,
      items: payloadRows.map((row) => ({
        po_item_id: row.item.po_item_id,
        quantity: row.open,
        ...(row.serialList.length > 0 ? { serials: row.serialList } : {}),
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
        actions={
          <StatusChip dot tone={stageMeta.tone} label={stageMeta.label} />
        }
      />

      <form
        onSubmit={runLookup}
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
              title={`Receiving report ${result.rr_number} created`}
              description={`PO ${result.po_number} is now ${PO_STATUS_META[
                result.po_status
              ].label.toLowerCase()} · Inventory ${STAGE_STATUS_META[
                result.stages.inventory
              ].label.toLowerCase()}.`}
            />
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

            <label className="block max-w-xs space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                DR number
              </span>
              <input
                value={drNumber}
                disabled={receive.isPending}
                maxLength={100}
                onChange={(event) => setDrNumber(event.target.value)}
                placeholder="Delivery receipt (optional)"
                className={FIELD_CLASS}
              />
            </label>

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
                              "w-20 text-right font-mono tabular-nums",
                              !qtyValid && "border-danger"
                            )}
                          />
                        </td>
                        <td className="py-3 pr-4 pl-3">
                          <input
                            value={serials[item.po_item_id] ?? ""}
                            disabled={disabled || open === 0}
                            onChange={(event) =>
                              setSerials((current) => ({
                                ...current,
                                [item.po_item_id]: event.target.value,
                              }))
                            }
                            placeholder="Comma-separated"
                            aria-label={`Serial numbers for ${item.product_name}`}
                            className={FIELD_CLASS}
                          />
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-[11px] text-muted-foreground">
                Partial receiving is allowed. Leave a line at zero to keep it
                open.
              </p>
              <PillButton
                type="button"
                size="sm"
                disabled={!canReceiveItems}
                title={receiveTitle}
                onClick={runReceive}
              >
                {receive.isPending ? "Receiving…" : "Receive items"}
              </PillButton>
            </div>
          </div>
        )}
      </div>
    </Panel>
  )
}
