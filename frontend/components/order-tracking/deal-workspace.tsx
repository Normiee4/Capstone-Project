"use client"

import * as React from "react"
import Link from "next/link"
import { ChevronLeft, Clock } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
  type Tone,
} from "@/components/ui/workspace-ui"
import type { useDealDetail } from "@/lib/order-tracking/hooks/use-deal-detail"
import {
  STAGE_LABELS,
  STAGE_ORDER,
  STAGE_STATUS_META,
  focusStage,
  isMovable,
  stageOf,
} from "@/lib/order-tracking/stages"
import type { DealDetail, StageKey } from "@/lib/order-tracking/types"
import { dateFull } from "@/lib/workspace/format"
import { AccountingPanel } from "./accounting-panel"
import { ClientDetails } from "./client-details"
import { CollectionPanel } from "./collection-panel"
import { CollectionProvider } from "./CollectionProvider"
import { CommentsProvider } from "./CommentsProvider"
import { DealItemsTable } from "./deal-items-table"
import { DeliveryPanel } from "./delivery-panel"
import { DeliveryProvider } from "./DeliveryProvider"
import { InventoryPanel } from "./inventory-panel"
import { InvoicePanel } from "./invoice-panel"
import { MoveStageBar } from "./move-stage-bar"
import { OrderTimeline } from "./order-timeline"
import { PurchasingPanel } from "./purchasing-panel"
import { StageComments } from "./stage-comments"
import { StageHandlerBar } from "./stage-handler-bar"
import { StageTrack } from "./stage-track"
import { TechnicalPanel } from "./technical-panel"
import { TechnicalProvider } from "./TechnicalProvider"

// Stages with their own content below the timeline.
const STAGES_WITH_CONTENT: StageKey[] = [
  "lead_crm",
  "accounting",
  "purchasing",
  "inventory",
  "technical",
  "invoice",
  "delivery",
  "collection",
]

export function DealWorkspace({
  deal,
  overall,
  detail,
}: {
  deal: DealDetail
  overall: { tone: Tone; label: string }
  detail: ReturnType<typeof useDealDetail>
}) {
  const current = focusStage(deal.stages)
  const currentStatus = stageOf(deal.stages, current)?.status ?? "not_started"
  const isOpen = deal.status === "active"

  // Starts on the current step and then changes only when the user picks one.
  // Finishing a step must not swap the panel while its modal or result is open.
  const [selected, setSelected] = React.useState<StageKey>(current)

  const selectedStatus = stageOf(deal.stages, selected)?.status ?? "not_started"

  const returnReason = detail.timelineEvents.findLast(
    (event) => event.type === "review.returned"
  )?.reason

  return (
    // relative keeps the sr-only elements inside the shell's scroll area.
    <div className="relative space-y-6">
      <Link
        href="/order-tracking"
        className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
      >
        <ChevronLeft aria-hidden="true" className="size-4" />
        All deals
      </Link>

      <Panel>
        <PanelHeader
          title={deal.deal_number}
          subtitle={`${deal.client.name ?? `Client ${deal.bitrix_client_ref}`}, imported ${dateFull(deal.imported_at ?? undefined)}${deal.bitrix_deal_id ? `, Bitrix deal ${deal.bitrix_deal_id}` : ""}`}
          actions={<StatusChip dot tone={overall.tone} label={overall.label} />}
        />
        <StageTrack
          stages={deal.stages}
          current={isOpen ? current : null}
          selected={selected}
          onSelect={setSelected}
        />
        {isOpen ? (
          <div className="flex min-h-14 flex-wrap items-center justify-between gap-2 border-t border-border-soft px-6 py-2.5 text-sm">
            <p className="text-foreground-2">
              Step {STAGE_ORDER.indexOf(current) + 1} of {STAGE_ORDER.length}:{" "}
              <span className="font-semibold text-foreground">
                {STAGE_LABELS[current]}
              </span>
              , {STAGE_STATUS_META[currentStatus].label.toLowerCase()}
            </p>
            {selected !== current ? (
              <PillButton
                variant="outline"
                size="sm"
                onClick={() => setSelected(current)}
              >
                Go to {STAGE_LABELS[current]}
              </PillButton>
            ) : null}
          </div>
        ) : null}
      </Panel>

      {isOpen && currentStatus === "returned" ? (
        <Banner
          tone="warn"
          title={`${STAGE_LABELS[current]} returned this deal`}
          description={
            returnReason
              ? `Reason: ${returnReason}`
              : "Validate the deal again to continue."
          }
        />
      ) : null}

      {isOpen && deal.accounting_review?.held_at ? (
        <Banner
          tone="warn"
          title="This deal is on hold"
          description={`Reason: ${deal.accounting_review.hold_reason}`}
        />
      ) : null}

      <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        {/* Panels stay mounted so typed receiving quantities survive a step change. */}
        <div className="flex min-w-0 flex-col gap-6">
          {isMovable(selected) ? (
            <StageHandlerBar
              key={`handler-${selected}`}
              dealId={detail.dealId}
              stage={selected}
              status={selectedStatus}
              dealOpen={isOpen}
              handler={detail.handlerOf(selected)}
              userId={detail.userId}
              canHandle={detail.canHandle(selected)}
              isHead={detail.isHead(selected)}
              stagePending={detail.stagePending}
            />
          ) : null}
          {isOpen && isMovable(selected) ? (
            <MoveStageBar
              key={`move-${selected}`}
              dealId={detail.dealId}
              stage={selected}
              status={selectedStatus}
              canMove={detail.canMove(selected)}
              stagePending={detail.stagePending}
              onMoved={setSelected}
            />
          ) : null}
          <div hidden={selected !== "accounting"}>
            <AccountingPanel
              dealId={detail.dealId}
              review={deal.accounting_review}
              accountingStage={detail.accountingStage}
              canValidate={detail.canValidate}
              canApprove={detail.canApprove}
              stagePending={detail.stagePending}
            />
          </div>
          <div hidden={selected !== "purchasing"}>
            <PurchasingPanel
              dealId={detail.dealId}
              deal={deal}
              purchasingStage={detail.purchasingStage}
              canPurchase={detail.canPurchase}
              stagePending={detail.stagePending}
            />
          </div>
          <div hidden={selected !== "inventory"}>
            <InventoryPanel
              dealId={detail.dealId}
              inventoryStage={detail.inventoryStage}
              canReceive={detail.canReceive}
              stagePending={detail.stagePending}
            />
          </div>
          <div hidden={selected !== "technical"}>
            <TechnicalProvider
              dealId={detail.dealId}
              canApprove={detail.canApproveTechnical}
              stagePending={detail.stagePending}
              enabled={
                (detail.technicalStage?.status ?? "not_started") !==
                "not_required"
              }
            >
              <TechnicalPanel
                status={detail.technicalStage?.status ?? "not_started"}
              />
            </TechnicalProvider>
          </div>
          <div hidden={selected !== "invoice"}>
            <InvoicePanel
              dealId={detail.dealId}
              deal={deal}
              invoiceStage={detail.invoiceStage}
              canInvoice={detail.canInvoice}
              stagePending={detail.stagePending}
            />
          </div>
          <div hidden={selected !== "delivery"}>
            <DeliveryProvider
              dealId={detail.dealId}
              deal={deal}
              status={detail.deliveryStage?.status ?? "not_started"}
              canAct={detail.canDeliver}
              stagePending={detail.stagePending}
            >
              <DeliveryPanel />
            </DeliveryProvider>
          </div>
          <div hidden={selected !== "collection"}>
            <CollectionProvider
              dealId={detail.dealId}
              dealNumber={deal.deal_number}
              status={detail.collectionStage?.status ?? "not_started"}
              canAct={detail.canCollect}
              stagePending={detail.stagePending}
            >
              <CollectionPanel />
            </CollectionProvider>
          </div>
          {selected === "lead_crm" ? <ClientDetails deal={deal} /> : null}
          {selected === "lead_crm" || selected === "accounting" ? (
            <DealItemsTable items={deal.items} />
          ) : null}
          {!STAGES_WITH_CONTENT.includes(selected) ? (
            <Panel>
              <PanelHeader title={STAGE_LABELS[selected]} />
              <EmptyState
                compact
                icon={<Clock className="size-5" />}
                title="No actions here yet"
                description={`This page does not have ${STAGE_LABELS[selected].toLowerCase()} actions yet. The timeline above still shows the step's status.`}
              />
            </Panel>
          ) : null}
          {/* key: a new stage starts a new comment draft. */}
          <CommentsProvider
            key={`comments-${selected}`}
            dealId={detail.dealId}
            stage={selected}
          >
            <StageComments />
          </CommentsProvider>
        </div>

        <OrderTimeline
          events={detail.timelineEvents}
          isLoading={detail.timelineLoading}
        />
      </div>
    </div>
  )
}
