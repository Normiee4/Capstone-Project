"use client"

import Link from "next/link"
import { usePathname } from "next/navigation"
import {
  Boxes,
  Layers,
  LayoutDashboard,
  LogOut,
  Network,
  PanelLeftClose,
  PanelLeftOpen,
  X,
} from "lucide-react"
import { cn } from "@/lib/utils"
import { useAuth } from "@/lib/auth"

interface NavItem {
  label: string
  href: string
  icon: React.ComponentType<{ className?: string }>
  exact?: boolean
}

const OVERVIEW_ITEMS: NavItem[] = [
  {
    label: "Overview",
    href: "/workspace",
    icon: LayoutDashboard,
    exact: true,
  },
]

const TOOL_ITEMS: NavItem[] = [
  {
    label: "Module registry",
    href: "/workspace/modules",
    icon: Boxes,
  },
  {
    label: "Integration hub",
    href: "/workspace/integrations",
    icon: Network,
  },
]

function formatRole(role: string | null) {
  if (!role) return "Member"
  return role
    .split("_")
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(" ")
}

interface WorkspaceSidebarProps {
  collapsed: boolean
  onToggleCollapse: () => void
  mobileOpen: boolean
  onCloseMobile: () => void
}

export function WorkspaceSidebar({
  collapsed,
  onToggleCollapse,
  mobileOpen,
  onCloseMobile,
}: WorkspaceSidebarProps) {
  const pathname = usePathname()
  const { user, logout } = useAuth()

  function isActive(item: NavItem) {
    if (item.exact) return pathname === item.href
    return pathname === item.href || pathname.startsWith(`${item.href}/`)
  }

  function renderNavList(items: NavItem[]) {
    return (
      <ul className="space-y-1">
        {items.map((item) => {
          const Icon = item.icon
          const active = isActive(item)
          return (
            <li key={item.href}>
              <Link
                href={item.href}
                onClick={onCloseMobile}
                title={collapsed ? item.label : undefined}
                className={cn(
                  "flex items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-colors",
                  active
                    ? "bg-sidebar-accent text-sidebar-accent-foreground"
                    : "text-sidebar-foreground/75 hover:bg-sidebar-accent/60 hover:text-sidebar-foreground",
                  collapsed && "justify-center px-2"
                )}
              >
                <Icon className="size-4 shrink-0" />
                {!collapsed ? <span className="truncate">{item.label}</span> : null}
              </Link>
            </li>
          )
        })}
      </ul>
    )
  }

  const sidebarContent = (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div
        className={cn(
          "flex h-14 items-center border-b border-sidebar-border px-3",
          collapsed ? "justify-center" : "justify-between"
        )}
      >
        <Link
          href="/workspace"
          onClick={onCloseMobile}
          className="flex min-w-0 items-center gap-2.5"
        >
          <span className="flex size-8 shrink-0 items-center justify-center rounded-md border border-sidebar-border bg-background text-foreground shadow-xs">
            <Layers className="size-4" />
          </span>
          {!collapsed ? (
            <span className="truncate text-sm font-semibold tracking-tight">
              Operations Registry
            </span>
          ) : null}
        </Link>

        {!collapsed ? (
          <button
            type="button"
            onClick={onToggleCollapse}
            className="hidden size-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-foreground md:inline-flex"
            aria-label="Collapse sidebar"
          >
            <PanelLeftClose className="size-4" />
          </button>
        ) : null}

        <button
          type="button"
          onClick={onCloseMobile}
          className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-foreground md:hidden"
          aria-label="Close navigation"
        >
          <X className="size-4" />
        </button>
      </div>

      {collapsed ? (
        <div className="hidden justify-center border-b border-sidebar-border py-2 md:flex">
          <button
            type="button"
            onClick={onToggleCollapse}
            className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-foreground"
            aria-label="Expand sidebar"
          >
            <PanelLeftOpen className="size-4" />
          </button>
        </div>
      ) : null}

      <nav className="flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label="Workspace navigation">
        <div className="space-y-1.5">
          {!collapsed ? (
            <div className="px-2.5 text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
              Workspace
            </div>
          ) : null}
          {renderNavList(OVERVIEW_ITEMS)}
        </div>

        <div className="space-y-1.5">
          {!collapsed ? (
            <div className="px-2.5 text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
              Tools
            </div>
          ) : null}
          {renderNavList(TOOL_ITEMS)}
        </div>
      </nav>

      <div className="border-t border-sidebar-border p-3">
        {user ? (
          <div
            className={cn(
              "flex items-center gap-2.5 rounded-md border border-sidebar-border bg-background/70 p-2",
              collapsed && "flex-col justify-center p-1.5"
            )}
          >
            <div className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted font-mono text-xs font-semibold text-foreground uppercase">
              {user.name.slice(0, 2)}
            </div>
            {!collapsed ? (
              <div className="min-w-0 flex-1">
                <div className="truncate text-xs font-medium text-foreground">
                  {user.name}
                </div>
                <div className="truncate text-[11px] text-muted-foreground">
                  {formatRole(user.role)}
                  {user.department ? `, ${user.department}` : ""}
                </div>
              </div>
            ) : null}
            <button
              type="button"
              onClick={() => void logout()}
              title="Sign out"
              aria-label="Sign out"
              className="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
            >
              <LogOut className="size-3.5" />
            </button>
          </div>
        ) : null}
      </div>
    </div>
  )

  return (
    <>
      <aside
        className={cn(
          "hidden shrink-0 border-r border-sidebar-border transition-[width] duration-150 md:block",
          collapsed ? "w-16" : "w-64"
        )}
      >
        <div className="sticky top-0 h-svh">{sidebarContent}</div>
      </aside>

      {mobileOpen ? (
        <div className="fixed inset-0 z-50 flex md:hidden">
          <div
            className="fixed inset-0 bg-background/80 backdrop-blur-xs"
            onClick={onCloseMobile}
          />
          <aside className="relative z-10 h-full w-72 border-r border-sidebar-border shadow-lg">
            {sidebarContent}
          </aside>
        </div>
      ) : null}
    </>
  )
}
