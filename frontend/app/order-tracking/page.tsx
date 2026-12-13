"use client"

import Link from "next/link"
import { Lock } from "lucide-react"
import { useDealsList } from "@/lib/order-tracking/hooks/use-deals-list"
import {
  Banner,
  EmptyState,
  Panel,
  PillButton,
} from "@/components/ui/workspace-ui"
import { DealFilters } from "@/components/order-tracking/deal-filters"
import { DealsTable } from "@/components/order-tracking/deals-table"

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

export default function OrderTrackingListPage() {
  const list = useDealsList()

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
          <PillButton
            variant="secondary"
            size="sm"
            onClick={list.retry}
          >
            Retry
          </PillButton>
        }
      />
    )
  }

  return (
    <Panel>
      <DealFilters
        stage={list.stage}
        status={list.status}
        search={list.search}
        onStage={list.onStage}
        onStatus={list.onStatus}
        onSearch={list.onSearch}
      />
      <DealsTable
        data={list.deals.data}
        isLoading={list.deals.isPending}
        page={list.page}
        onPage={list.setPage}
        filtered={list.filtered}
      />
    </Panel>
  )
}
