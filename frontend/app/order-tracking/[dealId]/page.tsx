"use client"

import Link from "next/link"
import { FileSearch, Lock } from "lucide-react"
import { useDealDetail } from "@/lib/order-tracking/hooks/use-deal-detail"
import {
  Banner,
  EmptyState,
  Panel,
  PillButton,
} from "@/components/ui/workspace-ui"
import { DealWorkspace } from "@/components/order-tracking/deal-workspace"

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
      <div className="h-64 animate-pulse rounded-2xl border border-border-soft bg-muted" />
      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_1fr]">
        <div className="h-72 animate-pulse rounded-2xl border border-border-soft bg-muted" />
        <div className="h-72 animate-pulse rounded-2xl border border-border-soft bg-muted" />
      </div>
    </div>
  )
}

export default function DealDetailPage() {
  const detail = useDealDetail()
  const { deal, overall } = detail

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
  if (!deal || !overall) return <DetailSkeleton />

  return (
    <DealWorkspace
      key={deal.id}
      deal={deal}
      overall={overall}
      detail={detail}
    />
  )
}
