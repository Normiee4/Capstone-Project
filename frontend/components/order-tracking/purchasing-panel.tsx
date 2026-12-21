"use client"

import * as React from "react"
import { ClipboardList, Plus } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { usePurchaseOrders } from "@/lib/order-tracking/queries"
import { PO_STATUS_META, STAGE_STATUS_META } from "@/lib/order-tracking/stages"
import type {
  DealDetail,
  PurchaseOrderPreview,
  StageDetail,
} from "@/lib/order-tracking/types"
import { fmtDec } from "@/lib/workspace/format"
import { ChequesModal } from "./cheques-modal"
import { ChequesProvider, isChequeable } from "./ChequesProvider"
import { CreatePoModal } from "./create-po-modal"
import { PoPreviewModal } from "./po-preview-modal"

interface Props {
  dealId: string
  deal: DealDetail
  purchasingStage: StageDetail | undefined
  canPurchase: boolean
  stagePending: boolean
}

export function PurchasingPanel({
  dealId,
  deal,
  purchasingStage,
  canPurchase,
  stagePending,
}: Props) {
  const pos = usePurchaseOrders(dealId)
  const [createOpen, setCreateOpen] = React.useState(false)
  const [previewPo, setPreviewPo] = React.useState<PurchaseOrderPreview | null>(
    null
  )
  const [chequesPo, setChequesPo] = React.useState<PurchaseOrderPreview | null>(
    null
  )

  const status = purchasingStage?.status ?? "not_started"
  const stageMeta = STAGE_STATUS_META[status]
  const stageOpen = status === "in_progress" || status === "partial"
  const approved = deal.accounting_review?.approved_at != null
  const hasItems = deal.items.length > 0

  const createEnabled = stageOpen && approved && hasItems && !stagePending
  const createTitle = stagePending
    ? "Checking your Purchasing stage assignment…"
    : !approved
      ? "Approve the deal in Accounting first"
      : !hasItems
        ? "This deal has no line items"
        : !stageOpen
          ? "Purchasing must be in progress"
          : undefined

  const list = pos.data ?? []

  return (
    <Panel>
      <PanelHeader
        title="Purchase orders"
        subtitle={
          list.length === 0
            ? "No POs yet"
            : `${list.length} PO${list.length === 1 ? "" : "s"}`
        }
        actions={
          <StatusChip dot tone={stageMeta.tone} label={stageMeta.label} />
        }
      />

      {canPurchase ? (
        <div className="flex flex-wrap gap-2 border-b border-border-soft px-6 py-4">
          <PillButton
            variant="primary"
            size="sm"
            disabled={!createEnabled}
            title={createTitle}
            onClick={() => setCreateOpen(true)}
          >
            <Plus className="size-3.5" /> New PO
          </PillButton>
        </div>
      ) : null}

      {pos.isPending ? (
        <div
          className="space-y-3 px-6 py-5"
          aria-busy="true"
          aria-label="Loading purchase orders"
        >
          {Array.from({ length: 2 }).map((_, index) => (
            <div key={index} className="h-10 animate-pulse rounded bg-muted" />
          ))}
        </div>
      ) : pos.isError ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Purchase orders unavailable"
            description="The PO list could not be loaded for this deal."
            action={
              <PillButton
                variant="secondary"
                size="sm"
                onClick={() => void pos.refetch()}
              >
                Retry
              </PillButton>
            }
          />
        </div>
      ) : list.length === 0 ? (
        <EmptyState
          compact
          icon={<ClipboardList className="size-5" />}
          title="No purchase orders yet"
          description={
            approved
              ? "Draft the first PO from this deal's items once Purchasing is in progress."
              : "Approve the deal in Accounting, then draft the first PO."
          }
        />
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                <th className="py-3 pr-3 pl-6 font-semibold">PO #</th>
                <th className="px-3 py-3 font-semibold">Status</th>
                <th className="px-3 py-3 font-semibold">Supplier</th>
                <th className="px-3 py-3 text-right font-semibold">Total</th>
                <th className="py-3 pr-6 pl-3 text-right font-semibold">
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border-soft">
              {list.map((po) => {
                const poStatus = PO_STATUS_META[po.status]
                return (
                  <tr key={po.po_id} className="hover:bg-background/40">
                    <td className="py-3.5 pr-3 pl-6 font-mono font-medium whitespace-nowrap text-foreground">
                      {po.po_number}
                    </td>
                    <td className="px-3 py-3.5">
                      <StatusChip
                        dot
                        tone={poStatus.tone}
                        label={poStatus.label}
                      />
                    </td>
                    <td
                      className="max-w-28 truncate px-3 py-3.5 text-foreground-2"
                      title={po.supplier_name ?? undefined}
                    >
                      {po.supplier_name ?? "—"}
                    </td>
                    <td className="px-3 py-3.5 text-right font-mono whitespace-nowrap text-foreground-2 tabular-nums">
                      ₱{fmtDec(po.total, 2)}
                    </td>
                    <td className="py-3.5 pr-6 pl-3 text-right">
                      <div className="flex justify-end gap-2">
                        {isChequeable(po) ? (
                          <PillButton
                            variant="secondary"
                            size="sm"
                            aria-label={`Cheques for ${po.po_number}`}
                            onClick={() => setChequesPo(po)}
                          >
                            Cheques
                          </PillButton>
                        ) : null}
                        <PillButton
                          variant="secondary"
                          size="sm"
                          aria-label={`Preview ${po.po_number}`}
                          onClick={() => setPreviewPo(po)}
                        >
                          Preview
                        </PillButton>
                      </div>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}

      <CreatePoModal
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        dealId={dealId}
        deal={deal}
        pos={list}
      />
      {chequesPo ? (
        <ChequesProvider
          dealId={dealId}
          po={chequesPo}
          canPurchase={canPurchase}
        >
          <ChequesModal onClose={() => setChequesPo(null)} />
        </ChequesProvider>
      ) : null}
      <PoPreviewModal
        po={previewPo}
        dealId={dealId}
        canGenerate={canPurchase}
        stageOpen={stageOpen}
        onClose={() => setPreviewPo(null)}
      />
    </Panel>
  )
}
