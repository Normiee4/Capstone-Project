"use client"

import Link from "next/link"
import { FileSearch, Lock } from "lucide-react"
import { useDealDetail } from "@/lib/order-tracking/hooks/use-deal-detail"
import { dateFull } from "@/lib/workspace/format"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { AccountingPanel } from "@/components/order-tracking/accounting-panel"
import { DealItemsTable } from "@/components/order-tracking/deal-items-table"
import { InventoryPanel } from "@/components/order-tracking/inventory-panel"
import { OrderTimeline } from "@/components/order-tracking/order-timeline"
import { PurchasingPanel } from "@/components/order-tracking/purchasing-panel"
import { StageTrack } from "@/components/order-tracking/stage-track"

function backLink(label: string) {
  return (
    <Link href="/order-tracking">
      <PillButton variant="secondary" size="sm">
        {label}
      </PillButton>
    </Link>
  )
}

function DetailSkeleton() {
  return (
    <div
      className="space-y-6"
      aria-busy="true"
      aria-label="Loading deal details"
    >
      <div className="h-24 animate-pulse rounded-xl border border-border-soft bg-muted" />
      <div className="h-20 animate-pulse rounded-xl border border-border-soft bg-muted" />
      <div className="h-44 animate-pulse rounded-xl border border-border-soft bg-muted" />
      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_1fr]">
        <div className="h-72 animate-pulse rounded-xl border border-border-soft bg-muted" />
        <div className="h-72 animate-pulse rounded-xl border border-border-soft bg-muted" />
      </div>
    </div>
  )
}

export default function DealDetailPage() {
  const detail = useDealDetail()
  const { deal, banner, overall } = detail

  if (detail.authLoading || detail.dealLoading) return <DetailSkeleton />

  if (detail.errorView === "401") {
    return (
      <Panel>
        <EmptyState
          icon={<Lock className="size-5" />}
          title="Your session expired"
          description="Sign in again to view this deal."
          action={
            <Link href="/login">
              <PillButton size="sm">Go to sign in</PillButton>
            </Link>
          }
        />
      </Panel>
    )
  }
  if (detail.errorView === "403") {
    return (
      <Banner
        tone="danger"
        title="No access"
        description="You don't have permission to view this deal."
        action={backLink("Back to deals")}
      />
    )
  }
  if (detail.errorView === "404") {
    return (
      <Panel>
        <EmptyState
          icon={<FileSearch className="size-5" />}
          title="Deal not found"
          description="This deal does not exist, or it is no longer available."
          action={backLink("Back to deals")}
        />
      </Panel>
    )
  }
  if (detail.errorView === "server") {
    return (
      <Banner
        tone="danger"
        title="Couldn't load this deal"
        description={detail.errorMessage ?? "Unable to reach the server."}
        action={
          <PillButton variant="secondary" size="sm" onClick={detail.retry}>
            Retry
          </PillButton>
        }
      />
    )
  }
  if (!deal || !banner || !overall) return <DetailSkeleton />

  return (
    <div className="space-y-6">
      <Panel>
        <PanelHeader
          title={deal.deal_number}
          subtitle={`Bitrix deal ${deal.bitrix_deal_id ?? "—"} · Client ${deal.bitrix_client_ref} · Imported ${dateFull(deal.imported_at ?? undefined)}`}
          actions={
            <>
              <StatusChip dot tone={overall.tone} label={overall.label} />
              {backLink("← Deals")}
            </>
          }
        />
      </Panel>

      <Banner
        tone={banner.tone}
        title={banner.title}
        description={banner.description}
      />

      <StageTrack stages={deal.stages} />

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_1fr]">
        <div className="space-y-6">
          <AccountingPanel
            dealId={detail.dealId}
            review={deal.accounting_review}
            accountingStage={detail.accountingStage}
            canValidate={detail.canValidate}
            canApprove={detail.canApprove}
            stagePending={detail.stagePending}
          />
          <DealItemsTable items={deal.items} />
        </div>
        <OrderTimeline
          events={detail.timelineEvents}
          isLoading={detail.timelineLoading}
        />
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_1fr]">
        <PurchasingPanel
          dealId={detail.dealId}
          deal={deal}
          purchasingStage={detail.purchasingStage}
          canPurchase={detail.canPurchase}
          stagePending={detail.stagePending}
        />
        <InventoryPanel
          dealId={detail.dealId}
          inventoryStage={detail.inventoryStage}
          canReceive={detail.canReceive}
          stagePending={detail.stagePending}
        />
      </div>
    </div>
  )
}
