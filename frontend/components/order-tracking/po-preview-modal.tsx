"use client"

import * as React from "react"
import { useQuery } from "@tanstack/react-query"
import { Banner, Modal, PillButton, StatusChip } from "@/components/ui/workspace-ui"
import { orderTrackingApi } from "@/lib/api/order-tracking"
import { checkFailure } from "@/lib/order-tracking/failures"
import {
  useGeneratePurchaseOrder,
  useLookup,
  otKeys,
} from "@/lib/order-tracking/queries"
import {
  PO_SOURCE_LABELS,
  PO_STATUS_META,
  STAGE_STATUS_META,
} from "@/lib/order-tracking/stages"
import type { GeneratePoResponse, PurchaseOrderPreview } from "@/lib/order-tracking/types"
import { fmtDec } from "@/lib/workspace/format"

export function PoPreviewModal({
  po,
  dealId,
  canGenerate,
  stageOpen,
  onClose,
}: {
  po: PurchaseOrderPreview | null
  dealId: string
  canGenerate: boolean
  stageOpen: boolean
  onClose: () => void
}) {
  if (!po) return null
  return (
    <PreviewBody
      po={po}
      dealId={dealId}
      canGenerate={canGenerate}
      stageOpen={stageOpen}
      onClose={onClose}
    />
  )
}

function PreviewBody({
  po,
  dealId,
  canGenerate,
  stageOpen,
  onClose,
}: {
  po: PurchaseOrderPreview
  dealId: string
  canGenerate: boolean
  stageOpen: boolean
  onClose: () => void
}) {
  const preview = useQuery({
    queryKey: otKeys.poPreview(po.po_id),
    queryFn: () => orderTrackingApi.previewPurchaseOrder(po.po_id),
    staleTime: 0,
  })
  const generate = useGeneratePurchaseOrder(dealId)
  const terms = useLookup("payment-terms", { kind: "supplier" })

  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)
  const [result, setResult] = React.useState<GeneratePoResponse | null>(null)

  const data = preview.data ?? po
  const termName = data.payment_term_id
    ? terms.data?.find((term) => term.id === data.payment_term_id)?.name
    : null
  const status = PO_STATUS_META[data.status]
  const isDraft = data.status === "draft"
  const generateEnabled = canGenerate && stageOpen && !generate.isPending

  function runGenerate() {
    setFailure(null)
    generate.mutate(data.po_id, {
      onSuccess: (response) => setResult(response),
      onError: (error) => setFailure(checkFailure(error)),
    })
  }

  if (result) {
    return (
      <Modal
        open
        onClose={onClose}
        title={`PO ${result.po_number} generated`}
        subtitle="The PO is locked — changes now require a re-PO."
        footer={
          <PillButton size="sm" onClick={onClose}>
            Done
          </PillButton>
        }
      >
        <div className="space-y-4">
          <div className="flex items-center gap-3">
            <StatusChip dot tone="ok" label="Generated" />
            <p className="text-sm text-foreground-2">
              Purchasing is now {STAGE_STATUS_META[result.stages.purchasing].label.toLowerCase()}
              .
            </p>
          </div>
          <div className="rounded-xl border border-border-soft bg-background px-4 py-3 font-mono text-[11px] leading-relaxed text-foreground-2">
            Purchasing {STAGE_STATUS_META[result.stages.purchasing].label} ·
            Inventory {STAGE_STATUS_META[result.stages.inventory].label} · Total ₱
            {fmtDec(result.total, 2)}
          </div>
        </div>
      </Modal>
    )
  }

  return (
    <Modal
      open
      onClose={onClose}
      title={`PO ${data.po_number}`}
      subtitle={`${data.deal_number} · ${PO_SOURCE_LABELS[data.source_type] ?? data.source_type}`}
      maxWidth="max-w-2xl"
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={generate.isPending}
            onClick={onClose}
          >
            Close
          </PillButton>
          {isDraft ? (
            <PillButton
              type="button"
              size="sm"
              disabled={!generateEnabled}
              title={
                generateEnabled
                  ? undefined
                  : stageOpen
                    ? "You can't generate POs for this deal"
                    : "Purchasing must be in progress"
              }
              onClick={runGenerate}
            >
              {generate.isPending ? "Generating…" : "Generate PO"}
            </PillButton>
          ) : null}
        </>
      }
    >
      <div className="space-y-4">
        {failure ? (
          <Banner
            tone="danger"
            title={failure.title}
            description={failure.description}
          />
        ) : null}
        {preview.isError ? (
          <Banner
            tone="danger"
            title="Preview unavailable"
            description="The purchase order could not be loaded. Close and try again."
          />
        ) : null}

        <div className="flex flex-wrap items-center gap-2">
          <StatusChip dot tone={status.tone} label={status.label} />
          {data.supplier_name ? (
            <StatusChip label={data.supplier_name} />
          ) : null}
          {termName ? <StatusChip label={`Terms · ${termName}`} /> : null}
        </div>

        {preview.isPending ? (
          <div className="space-y-2" aria-busy="true" aria-label="Loading preview">
            <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
            <div className="h-4 w-1/2 animate-pulse rounded bg-muted" />
            <div className="h-4 w-3/4 animate-pulse rounded bg-muted" />
          </div>
        ) : (
          <div className="overflow-hidden rounded-xl border border-border-soft">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                  <th className="py-3 pr-3 pl-4 font-semibold">Product</th>
                  <th className="px-3 py-3 text-right font-semibold">Qty</th>
                  <th className="px-3 py-3 text-right font-semibold">
                    Unit cost
                  </th>
                  <th className="py-3 pr-4 pl-3 text-right font-semibold">
                    Line total
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border-soft">
                {data.items.map((item) => (
                  <tr key={item.po_item_id} className="hover:bg-background/40">
                    <td className="py-3 pr-3 pl-4 font-medium text-foreground">
                      {item.product_name}
                    </td>
                    <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                      {item.quantity}
                    </td>
                    <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                      ₱{fmtDec(item.unit_cost, 2)}
                    </td>
                    <td className="py-3 pr-4 pl-3 text-right font-mono text-foreground-2 tabular-nums">
                      ₱{fmtDec(item.line_total, 2)}
                    </td>
                  </tr>
                ))}
                <tr className="bg-background/60">
                  <td
                    colSpan={3}
                    className="py-3 pr-3 pl-4 font-semibold text-foreground"
                  >
                    Total
                  </td>
                  <td className="py-3 pr-4 pl-3 text-right font-mono text-sm font-semibold text-foreground tabular-nums">
                    ₱{fmtDec(data.total, 2)}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        )}

        <p className="text-[11px] text-muted-foreground">
          Costs are supplier buying prices — never the prices shown to the
          client.
        </p>
      </div>
    </Modal>
  )
}
