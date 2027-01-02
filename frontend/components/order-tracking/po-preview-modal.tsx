"use client"

import * as React from "react"
import { useQuery } from "@tanstack/react-query"
import {
  Banner,
  Modal,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { orderTrackingApi } from "@/lib/api/order-tracking"
import { checkFailure } from "@/lib/order-tracking/failures"
import {
  useGeneratePurchaseOrder,
  useLookup,
  useUpdatePoTerms,
  otKeys,
} from "@/lib/order-tracking/queries"
import {
  PO_SOURCE_LABELS,
  PO_STATUS_META,
  STAGE_STATUS_META,
} from "@/lib/order-tracking/stages"
import type {
  GeneratePoResponse,
  PurchaseOrderPreview,
} from "@/lib/order-tracking/types"
import { dateFull, fmtDec } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { FIELD_CLASS } from "./search-picker"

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
  const { pushToast } = useWorkspace()
  const terms = useLookup("payment-terms", { kind: "supplier" })

  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)
  const [result, setResult] = React.useState<GeneratePoResponse | null>(null)
  const [editing, setEditing] = React.useState(false)

  const data = preview.data ?? po
  const termName = data.payment_term_id
    ? (terms.data?.find((term) => term.id === data.payment_term_id)?.name ??
      (terms.isPending ? "Loading…" : "Not in the current list"))
    : "None"
  const status = PO_STATUS_META[data.status]
  const isDraft = data.status === "draft"
  const canEditTerms = isDraft && canGenerate && stageOpen
  const generateEnabled =
    canGenerate && stageOpen && !editing && !generate.isPending

  function runGenerate() {
    setFailure(null)
    generate.mutate(data.po_id, {
      onSuccess: (response) => {
        setResult(response)
        pushToast({
          tone: "ok",
          title: "Purchase order generated",
          detail: `PO ${response.po_number}`,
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
              Purchasing is now{" "}
              {STAGE_STATUS_META[result.stages.purchasing].label.toLowerCase()}.
            </p>
          </div>
          <div className="rounded-xl border border-border-soft bg-background px-4 py-3 font-mono text-[11px] leading-relaxed text-foreground-2">
            Purchasing {STAGE_STATUS_META[result.stages.purchasing].label} ·
            Inventory {STAGE_STATUS_META[result.stages.inventory].label} · Total
            ₱{fmtDec(result.total, 2)}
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
      subtitle={[data.deal_number, PO_SOURCE_LABELS[data.source_type]]
        .filter(Boolean)
        .join(" · ")}
      maxWidth="max-w-3xl"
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
                  : editing
                    ? "Save or cancel the terms first"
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
          {data.po_paid ? <StatusChip tone="ok" label="Paid" /> : null}
        </div>

        <dl className="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-3">
          <Detail label="Supplier" value={data.supplier_name} />
          <Detail label="Request date" value={formatDate(data.request_date)} />
          <Detail
            label="Delivery days"
            value={data.delivery_days?.toString() ?? null}
          />
          <Detail label="Salesperson" value={data.salesperson_name} />
          <Detail
            label="Ship to"
            value={data.ship_to}
            className="sm:col-span-2"
          />
          {data.deal_remark ? (
            <Detail
              label="Deal remark"
              value={data.deal_remark}
              className="sm:col-span-3"
            />
          ) : null}
        </dl>

        {editing && canEditTerms ? (
          <TermsForm
            po={data}
            dealId={dealId}
            onClose={() => setEditing(false)}
          />
        ) : (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border-soft px-4 py-3">
            <dl className="flex flex-wrap gap-x-8 gap-y-3">
              <Detail label="Payment term" value={termName} />
              <Detail label="EWT" value={data.ewt ? "Yes" : "No"} />
            </dl>
            {canEditTerms ? (
              <PillButton
                type="button"
                variant="secondary"
                size="sm"
                className="print:hidden"
                disabled={generate.isPending || preview.isPending}
                onClick={() => setEditing(true)}
              >
                Edit terms
              </PillButton>
            ) : null}
          </div>
        )}

        {preview.isPending ? (
          <div
            className="space-y-2"
            aria-busy="true"
            aria-label="Loading preview"
          >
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
                      {item.description}
                      {item.item_code ? (
                        <span className="block font-mono text-[11px] font-normal text-muted-foreground">
                          {item.item_code}
                        </span>
                      ) : null}
                    </td>
                    <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                      {item.quantity_ordered}
                    </td>
                    <td className="px-3 py-3 text-right font-mono text-foreground-2 tabular-nums">
                      ₱{fmtDec(item.unit_cost, 2)}
                    </td>
                    <td className="py-3 pr-4 pl-3 text-right font-mono text-foreground-2 tabular-nums">
                      ₱{fmtDec(item.total, 2)}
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
          Costs are what iFixz pays the supplier. The client does not see them.
        </p>
      </div>
    </Modal>
  )
}

function Detail({
  label,
  value,
  className,
}: {
  label: string
  value: string | null
  className?: string
}) {
  return (
    <div className={className}>
      <dt className="text-[11px] text-muted-foreground">{label}</dt>
      <dd className="text-sm break-words whitespace-pre-line text-foreground">
        {value ?? "Not set"}
      </dd>
    </div>
  )
}

// The API sends a plain date. Adding a time keeps it on the same day locally.
function formatDate(date: string | null): string | null {
  return date ? dateFull(`${date}T00:00:00`) : null
}

function TermsForm({
  po,
  dealId,
  onClose,
}: {
  po: PurchaseOrderPreview
  dealId: string
  onClose: () => void
}) {
  const update = useUpdatePoTerms(dealId, po.po_id)
  const { pushToast } = useWorkspace()
  const terms = useLookup("payment-terms", { kind: "supplier" })
  const original = String(po.payment_term_id ?? "")
  const [termId, setTermId] = React.useState(original)
  const [ewt, setEwt] = React.useState(po.ewt)
  const changed = termId !== original || ewt !== po.ewt
  const failure = update.error ? checkFailure(update.error) : null
  const listed = terms.data?.some((term) => String(term.id) === original)

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!changed || update.isPending) return
    update.mutate(
      {
        ...(termId !== original && {
          payment_term_id: termId ? Number(termId) : null,
        }),
        ...(ewt !== po.ewt && { ewt }),
      },
      {
        onSuccess: () => {
          pushToast({
            tone: "ok",
            title: "PO terms updated",
            detail: `PO ${po.po_number}`,
          })
          onClose()
        },
        onError: (error) => {
          const nextFailure = checkFailure(error)
          pushToast({
            tone: "danger",
            title: nextFailure.title,
            detail: nextFailure.description,
          })
        },
      }
    )
  }

  return (
    <form
      onSubmit={submit}
      className="space-y-4 rounded-xl border border-border-soft bg-background/40 p-4"
    >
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
            Payment term
          </span>
          <select
            autoFocus
            value={termId}
            disabled={update.isPending || !terms.data}
            onChange={(event) => setTermId(event.target.value)}
            className={FIELD_CLASS}
          >
            <option value="">None</option>
            {original && !listed ? (
              <option value={original}>Current term</option>
            ) : null}
            {terms.data?.map((term) => (
              <option key={term.id} value={term.id}>
                {term.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex cursor-pointer items-center gap-2 self-end py-2 text-xs font-medium text-foreground-2">
          <input
            type="checkbox"
            checked={ewt}
            disabled={update.isPending}
            onChange={(event) => setEwt(event.target.checked)}
            className="size-4 rounded border-border"
          />
          Has EWT (expanded withholding tax)
        </label>
      </div>
      <div className="flex justify-end gap-2">
        <PillButton
          type="button"
          variant="ghost"
          size="sm"
          disabled={update.isPending}
          onClick={onClose}
        >
          Cancel
        </PillButton>
        <PillButton
          type="submit"
          variant="secondary"
          size="sm"
          disabled={!changed || update.isPending}
        >
          {update.isPending ? "Saving…" : "Save terms"}
        </PillButton>
      </div>
    </form>
  )
}
