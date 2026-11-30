"use client"

import * as React from "react"
import Link from "next/link"
import { usePathname, useRouter } from "next/navigation"
import { Menu } from "lucide-react"
import { ThemeToggle } from "@/components/theme-toggle"
import { WorkspaceSidebar } from "@/components/workspace/sidebar"
import { useAuth } from "@/lib/auth"

const SEGMENT_LABELS: Record<string, string> = {
  workspace: "Workspace",
  modules: "Module registry",
  integrations: "Integration hub",
}

export function WorkspaceShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname()
  const router = useRouter()
  const { user, isLoading } = useAuth()

  const [collapsed, setCollapsed] = React.useState(false)
  const [mobileOpen, setMobileOpen] = React.useState(false)

  React.useEffect(() => {
    if (!isLoading && !user) {
      router.replace(`/login?next=${encodeURIComponent(pathname)}`)
    }
  }, [isLoading, user, router, pathname])

  const segments = pathname.split("/").filter(Boolean)

  if (isLoading || !user) {
    return (
      <div className="flex min-h-svh bg-background">
        <div className="hidden w-64 shrink-0 border-r border-border bg-sidebar md:block" />
        <div className="flex-1 p-8">
          <div className="h-7 w-48 animate-pulse rounded bg-muted" />
          <div className="mt-6 grid gap-4 sm:grid-cols-3">
            <div className="h-28 animate-pulse rounded-lg border border-border bg-muted/40" />
            <div className="h-28 animate-pulse rounded-lg border border-border bg-muted/40" />
            <div className="h-28 animate-pulse rounded-lg border border-border bg-muted/40" />
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="flex min-h-svh bg-background text-foreground">
      <WorkspaceSidebar
        collapsed={collapsed}
        onToggleCollapse={() => setCollapsed((prev) => !prev)}
        mobileOpen={mobileOpen}
        onCloseMobile={() => setMobileOpen(false)}
      />

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-4 border-b border-border bg-background/95 px-4 backdrop-blur-xs sm:px-6">
          <div className="flex min-w-0 items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="inline-flex size-8 items-center justify-center rounded-md border border-border text-muted-foreground transition-colors hover:bg-muted hover:text-foreground md:hidden"
              aria-label="Open navigation"
            >
              <Menu className="size-4" />
            </button>

            <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-sm">
              {segments.map((segment, index) => {
                const href = `/${segments.slice(0, index + 1).join("/")}`
                const isLast = index === segments.length - 1
                const label = SEGMENT_LABELS[segment] ?? `#${segment}`

                return (
                  <React.Fragment key={href}>
                    {index > 0 ? (
                      <span className="text-muted-foreground">/</span>
                    ) : null}
                    {isLast ? (
                      <span className="truncate font-medium text-foreground">
                        {label}
                      </span>
                    ) : (
                      <Link
                        href={href}
                        className="truncate text-muted-foreground transition-colors hover:text-foreground"
                      >
                        {label}
                      </Link>
                    )}
                  </React.Fragment>
                )
              })}
            </nav>
          </div>

          <div className="flex items-center gap-2.5">
            <span className="hidden rounded-md border border-border bg-muted/40 px-2.5 py-1 font-mono text-xs text-muted-foreground sm:inline-flex">
              {user.email}
            </span>
            <ThemeToggle />
          </div>
        </header>

        <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 sm:py-8">
          {children}
        </main>
      </div>
    </div>
  )
}
