"use client"

import * as React from "react"
import Link from "next/link"
import { AtSign, Lock, Truck, Users, Wallet } from "lucide-react"
import { useAuth } from "@/lib/auth"
import { useDealsList } from "@/lib/order-tracking/hooks/use-deals-list"
import {
  Banner,
  EmptyState,
  Panel,
  PillButton,
} from "@/components/ui/workspace-ui"
import { DealFilters } from "@/components/order-tracking/deal-filters"
import { DealsTable } from "@/components/order-tracking/deals-table"
import { ImportFailures } from "@/components/order-tracking/import-failures"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"

function ListSkeleton() {
  return (
    <Panel>
      <DealsTable
        isLoading
        page={1}
        onPage={() => undefined}
        filtered={false}
      />
    </Panel>
  )
}

// useDealsList reads the address (?stage=&handled_by=), which needs a Suspense boundary.
export default function OrderTrackingListPage() {
  return (
    <React.Suspense fallback={<ListSkeleton />}>
      <OrderTrackingList />
    </React.Suspense>
  )
}

function OrderTrackingList() {
  const list = useDealsList()
  const { hasAction } = useAuth()

  if (list.authLoading) return <ListSkeleton />

  if (list.errorView === "401") {
    return (
      <Panel>
        <EmptyState
          icon={<Lock className="size-5" />}
          title={
            list.isAuthenticated
              ? "Your session expired"
              : "Sign in to view orders"
          }
          description="Order tracking lists deals from your workspace, so it needs an active session."
          action={
            <Link href="/login">
              <PillButton size="sm">Go to sign in</PillButton>
            </Link>
          }
        />
      </Panel>
    )
  }

  if (list.errorView === "403") {
    return (
      <Banner
        tone="danger"
        title="No access"
        description="You don't have permission to view order tracking."
      />
    )
  }

  if (list.errorView === "server") {
    return (
      <Banner
        tone="danger"
        title="Couldn't load deals"
        description={list.errorMessage ?? "Unable to reach the server."}
        action={
          <PillButton variant="secondary" size="sm" onClick={list.retry}>
            Retry
          </PillButton>
        }
      />
    )
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap justify-end gap-2">
        <Link
          href="/order-tracking/deliveries"
          className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
        >
          <Truck aria-hidden="true" className="size-3.5" />
          Delivery board
        </Link>
        <Link
          href="/order-tracking/unpaid"
          className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
        >
          <Wallet aria-hidden="true" className="size-3.5" />
          Unpaid report
        </Link>
        <Link
          href="/order-tracking/mentions"
          className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
        >
          <AtSign aria-hidden="true" className="size-3.5" />
          My mentions
        </Link>
        {hasAction("tracking.assign") ? (
          <Link
            href="/order-tracking/team"
            className="inline-flex h-10 items-center gap-2 rounded-full border border-transparent bg-muted px-4 text-xs font-medium text-foreground transition-[background-color,transform] duration-200 ease-fluid hover:bg-accent active:scale-[0.97]"
          >
            <Users aria-hidden="true" className="size-3.5" />
            Stage team
          </Link>
        ) : null}
      </div>
      {hasAction("tracking.import.retry") ? <ImportFailures /> : null}
      <Panel>
        {list.handlerFilter ? (
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border-soft px-6 py-3 text-sm text-foreground-2">
            <p>
              {list.handlerFilter.handledBy === "me"
                ? `Open ${STAGE_LABELS[list.handlerFilter.stage]} deals you handle`
                : `Open ${STAGE_LABELS[list.handlerFilter.stage]} deals nobody has claimed`}
            </p>
            <PillButton
              variant="outline"
              size="sm"
              onClick={list.clearHandlerFilter}
            >
              Show all deals
            </PillButton>
          </div>
        ) : null}
        <DealFilters
          status={list.status}
          search={list.search}
          onStatus={list.onStatus}
          onSearch={list.onSearch}
        />
        <DealsTable
          data={list.deals.data}
          isLoading={list.deals.isPending}
          page={list.page}
          onPage={list.setPage}
          filtered={list.filtered}
          onClear={list.onClear}
        />
      </Panel>
    </div>
  )
}
