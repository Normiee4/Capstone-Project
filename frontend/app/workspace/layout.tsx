"use client"

import * as React from "react"
import { usePathname, useRouter } from "next/navigation"
import { useAuth } from "@/lib/auth"

export default function WorkspaceLayout({
  children,
}: {
  children: React.ReactNode
}) {
  const pathname = usePathname()
  const router = useRouter()
  const { user, isLoading } = useAuth()

  React.useEffect(() => {
    if (!isLoading && !user) {
      router.replace(`/login?next=${encodeURIComponent(pathname)}`)
    }
  }, [isLoading, user, router, pathname])

  if (isLoading || !user) {
    return (
      <div className="space-y-4">
        <div className="h-9 w-64 animate-pulse rounded-2xl bg-muted" />
        <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
          <div className="h-24 animate-pulse rounded-2xl border border-border-soft bg-card" />
          <div className="h-24 animate-pulse rounded-2xl border border-border-soft bg-card" />
          <div className="h-24 animate-pulse rounded-2xl border border-border-soft bg-card" />
          <div className="h-24 animate-pulse rounded-2xl border border-border-soft bg-card" />
        </div>
      </div>
    )
  }

  return <>{children}</>
}
