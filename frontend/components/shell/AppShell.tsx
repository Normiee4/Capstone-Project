"use client"

import * as React from "react"
import Link from "next/link"
import { usePathname } from "next/navigation"
import {
  LayoutDashboard,
  GitBranch,
  Boxes,
  DatabaseBackup,
  Network,
  Box,
  Menu,
  X,
  ChevronDown,
  Check,
  RotateCcw,
  AlertTriangle,
  ChevronRight,
  PanelLeft,
  ShieldCheck,
  LogOut,
  Route,
  Users,
  ScrollText,
  Activity,
  Building2,
} from "lucide-react"
import { ThemeToggle } from "@/components/theme-toggle"
import { cn } from "@/lib/utils"
import { useAuth } from "@/lib/auth"
import { modulesApi } from "@/lib/api/modules"
import type { ModuleItem } from "@/lib/types"
import { useUiStore } from "@/lib/stores/ui-store"
import { ROLES } from "@/lib/workspace/seed"
import { fmtInt } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import type { LucideIcon } from "lucide-react"
import type { RoleId } from "@/lib/workspace/types"
import { StatusChip } from "@/components/ui/workspace-ui"

// Department heads and the super admin may manage modules and pipelines.
const MANAGEMENT_ROLES = new Set(["super_admin", "dept_head"])
// Backups are restricted to the top admin role.
const ADMIN_ROLES = new Set(["super_admin"])

interface NavItem {
  href: string
  label: string
  icon: LucideIcon
  roles?: Set<string>
}

const PRIMARY_NAV: NavItem[] = [
  { href: "/", label: "Overview", icon: LayoutDashboard },
  { href: "/order-tracking", label: "Order tracking", icon: Route },
  {
    href: "/pipeline",
    label: "Data pipeline",
    icon: GitBranch,
    roles: MANAGEMENT_ROLES,
  },
  {
    href: "/workspace/modules",
    label: "Module registry",
    icon: Boxes,
    roles: MANAGEMENT_ROLES,
  },
  {
    href: "/workspace/integrations",
    label: "Integration hub",
    icon: Network,
    roles: MANAGEMENT_ROLES,
  },
  {
    href: "/backups",
    label: "Backups & restore",
    icon: DatabaseBackup,
    roles: ADMIN_ROLES,
  },
  {
    href: "/workspace/users",
    label: "User management",
    icon: Users,
    roles: ADMIN_ROLES,
  },
  {
    href: "/workspace/departments",
    label: "Departments",
    icon: Building2,
    roles: ADMIN_ROLES,
  },
  {
    href: "/workspace/activity",
    label: "Activity monitoring",
    icon: Activity,
    roles: ADMIN_ROLES,
  },
  {
    href: "/workspace/audit",
    label: "User actions audit",
    icon: ScrollText,
    roles: ADMIN_ROLES,
  },
]

// Guards direct URL access to the same tabs the sidebar hides.
const RESTRICTED_ROUTES: { matches: (pathname: string) => boolean; roles: Set<string> }[]
  = [
    { matches: (p) => p.startsWith("/pipeline"), roles: MANAGEMENT_ROLES },
    { matches: (p) => p === "/workspace/modules", roles: MANAGEMENT_ROLES },
    {
      matches: (p) => p.startsWith("/workspace/integrations"),
      roles: MANAGEMENT_ROLES,
    },
    { matches: (p) => p.startsWith("/backups"), roles: ADMIN_ROLES },
    {
      matches: (p) =>
        /^\/workspace\/(users|departments|activity|audit)(\/|$)/.test(p),
      roles: ADMIN_ROLES,
    },
  ]

function canAccessPath(pathname: string, role: string | null | undefined) {
  const rule = RESTRICTED_ROUTES.find((item) => item.matches(pathname))
  if (!rule) return true
  return Boolean(role && rule.roles.has(role))
}

function getPageMeta(pathname: string, moduleName?: string) {
  if (pathname === "/") {
    return {
      title: "Overview",
      subtitle: "Shared metrics across every registered module",
    }
  }
  if (pathname.startsWith("/pipeline")) {
    return {
      title: "Data pipeline",
      subtitle:
        "Validation rules, staged ingestion runs, and rejected-record triage",
    }
  }
  if (pathname === "/workspace") {
    return {
      title: "Workspace overview",
      subtitle:
        "Registered modules, department KPIs, and connected external systems",
    }
  }
  if (
    pathname.startsWith("/registry") ||
    pathname.startsWith("/workspace/modules")
  ) {
    return {
      title: "Module registry",
      subtitle: "Connect native or external systems and toggle active modules",
    }
  }
  if (pathname.startsWith("/workspace/users")) {
    return {
      title: "User management",
      subtitle: "Invite people and manage roles and access",
    }
  }
  if (pathname.startsWith("/workspace/departments")) {
    return {
      title: "Departments",
      subtitle: "Heads, people, and modules in each department",
    }
  }
  if (pathname.startsWith("/workspace/activity")) {
    return {
      title: "Activity monitoring",
      subtitle: "Read-only view of deals moving through each stage",
    }
  }
  if (pathname.startsWith("/workspace/audit")) {
    return {
      title: "User actions audit",
      subtitle: "Sign-ins and changes made across the workspace",
    }
  }
  if (pathname.startsWith("/workspace/integrations")) {
    return {
      title: "Integration hub",
      subtitle: "Track external connected systems, endpoints, and sync health",
    }
  }
  if (pathname.startsWith("/backups")) {
    return {
      title: "Backups & restore",
      subtitle:
        "Snapshot schedule, retention policy, and verified restore points",
    }
  }
  if (pathname === "/order-tracking") {
    return {
      title: "Order tracking",
      subtitle: "Deals, stage progress, and Accounting review actions",
    }
  }
  if (pathname.startsWith("/order-tracking/")) {
    return {
      title: "Deal details",
      subtitle: "Stage progress, order activity, and Accounting actions",
    }
  }
  if (pathname.startsWith("/module/")) {
    const isRecords = pathname.endsWith("/records")
    return {
      title: moduleName
        ? `${moduleName}${isRecords ? " · Records" : ""}`
        : "Module",
      subtitle: isRecords
        ? "Searchable central database table, CSV export, and validated entry"
        : "Schema-driven metrics, trend telemetry, and domain operations",
    }
  }
  return {
    title: "Zentra Integration",
    subtitle: "Integration Platform as a Service",
  }
}

const AUTH_ROUTES = new Set([
  "/login",
  "/forgot-password",
  "/reset-password",
  "/accept-invite",
])

export function AppShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname()
  const { user, logout } = useAuth()
  const {
    state,
    role,
    staleModules,
    totalRecordCount,
    setRole,
    resetDemoData,
    toasts,
    dismissToast,
  } = useWorkspace()

  const isAuthRoute = AUTH_ROUTES.has(pathname)
  const collapsed = useUiStore((s) => s.sidebarCollapsed)
  const toggleSidebar = useUiStore((s) => s.toggleSidebar)

  const displayName = user ? user.name : role.person.name
  const displayRoleLabel =
    user?.role && user.role in ROLES
      ? ROLES[user.role as RoleId].label
      : role.label

  const [navOpen, setNavOpen] = React.useState(false)
  const [menuOpen, setMenuOpen] = React.useState(false)
  const menuRef = React.useRef<HTMLDivElement>(null)
  const [navModules, setNavModules] = React.useState<ModuleItem[]>([])

  // The sidebar must mirror the backend registry, not the local prototype store.
  React.useEffect(() => {
    let active = true

    async function loadActiveModules() {
      try {
        const first = await modulesApi.list({ page: 1, status: "active" })
        let items = first.data
        const lastPage = first.meta?.last_page ?? 1
        for (let nextPage = 2; nextPage <= lastPage; nextPage++) {
          const next = await modulesApi.list({
            page: nextPage,
            status: "active",
          })
          items = items.concat(next.data)
        }
        if (active) setNavModules(items)
      } catch {
        if (active) setNavModules([])
      }
    }

    void loadActiveModules()
    const onChanged = () => void loadActiveModules()
    window.addEventListener("modules:changed", onChanged)
    return () => {
      active = false
      window.removeEventListener("modules:changed", onChanged)
    }
  }, [pathname, user?.id])

  React.useEffect(() => {
    if (!menuOpen) return
    function onOutside(e: MouseEvent) {
      if (menuRef.current && !menuRef.current.contains(e.target as Node)) {
        setMenuOpen(false)
      }
    }
    window.addEventListener("mousedown", onOutside)
    return () => window.removeEventListener("mousedown", onOutside)
  }, [menuOpen])

  const currentModuleId = pathname.startsWith("/module/")
    ? pathname.split("/")[2]
    : undefined
  const currentModule = currentModuleId
    ? navModules.find((m) => String(m.module_id) === currentModuleId)
    : undefined
  const meta = getPageMeta(pathname, currentModule?.name)
  const visibleNav = PRIMARY_NAV.filter(
    (item) => !item.roles || (user?.role ? item.roles.has(user.role) : false)
  )
  const accessDenied = !canAccessPath(pathname, user?.role)

  const toastStack = (
    <div
      role="status"
      aria-live="polite"
      className="pointer-events-none fixed right-4 bottom-4 z-50 flex w-full max-w-sm flex-col gap-2"
    >
      {toasts.map((t) => (
        <div
          key={t.id}
          className="pointer-events-auto flex items-start gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-xl"
        >
          <AlertTriangle
            className={cn(
              "mt-0.5 size-4 shrink-0",
              t.tone === "ok" && "text-success-text",
              t.tone === "warn" && "text-warn-text",
              t.tone === "danger" && "text-danger-text",
              t.tone === "info" && "text-signal"
            )}
          />
          <div className="min-w-0 flex-1">
            <p className="text-xs font-semibold text-foreground">{t.title}</p>
            {t.detail ? (
              <p className="mt-0.5 text-[11px] text-muted-foreground">
                {t.detail}
              </p>
            ) : null}
          </div>
          <button
            type="button"
            onClick={() => dismissToast(t.id)}
            aria-label="Dismiss notification"
            className="text-muted-foreground hover:text-foreground"
          >
            <X className="size-3.5" />
          </button>
        </div>
      ))}
    </div>
  )

  if (isAuthRoute) {
    return (
      <>
        {children}
        {toastStack}
      </>
    )
  }

  return (
    <div className="flex h-dvh w-full overflow-hidden bg-background text-foreground">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-full focus:bg-signal focus:px-4 focus:py-2 focus:text-xs focus:font-semibold focus:text-sidebar-primary-foreground"
      >
        Skip to main content
      </a>

      {/* Mobile backdrop */}
      {navOpen && (
        <div
          className="fixed inset-0 z-40 bg-black/60 lg:hidden"
          onClick={() => setNavOpen(false)}
          aria-hidden="true"
        />
      )}

      {/* Left Floating Sidebar (adapted from Zentra prototype) */}
      <aside
        aria-label="Workspace navigation"
        className={cn(
          "fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col border-r border-sidebar-border bg-sidebar transition-[width,transform] duration-200 lg:static lg:my-3 lg:ml-3 lg:h-[calc(100dvh-1.5rem)] lg:translate-x-0 lg:rounded-2xl lg:border lg:shadow-soft",
          collapsed ? "lg:w-[72px]" : "lg:w-64",
          navOpen ? "translate-x-0" : "-translate-x-full"
        )}
      >
        <div
          className={cn(
            "flex h-16 shrink-0 items-center gap-3 px-5",
            collapsed && "lg:justify-center lg:px-0"
          )}
        >
          <div
            aria-hidden="true"
            className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-signal text-xs font-bold text-sidebar-primary-foreground"
          >
            Z
          </div>
          {!collapsed && (
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold tracking-tight text-foreground">
                Zentra Integration
              </p>
              <p className="truncate text-[11px] text-muted-foreground">
                Integration Platform as a Service
              </p>
            </div>
          )}
          <button
            type="button"
            onClick={() => setNavOpen(false)}
            aria-label="Close navigation"
            className="flex size-8 items-center justify-center rounded-lg text-muted-foreground hover:bg-surface-warm hover:text-foreground lg:hidden"
          >
            <X className="size-4" />
          </button>
        </div>

        <nav
          className="flex-1 space-y-6 overflow-y-auto px-3 py-3"
          aria-label="Primary"
        >
          <div>
            {!collapsed ? (
              <p className="px-3 pb-1.5 text-[11px] font-medium tracking-wider text-muted-foreground/80 uppercase">
                Workspace
              </p>
            ) : (
              <div className="mx-2 mb-2 hidden h-px bg-sidebar-border lg:block" />
            )}
            <div className="space-y-0.5">
              {visibleNav.map((item) => {
                const active =
                  item.href === "/"
                    ? pathname === "/"
                    : pathname.startsWith(item.href)
                const Icon = item.icon
                return (
                  <Link
                    key={item.href}
                    href={item.href}
                    title={collapsed ? item.label : undefined}
                    onClick={() => setNavOpen(false)}
                    aria-current={active ? "page" : undefined}
                    className={cn(
                      "flex h-10 items-center gap-3 rounded-xl px-3 text-sm transition-colors",
                      active
                        ? "bg-muted font-medium text-foreground"
                        : "text-muted-foreground hover:bg-muted/60 hover:text-foreground",
                      collapsed && "lg:justify-center lg:px-0"
                    )}
                  >
                    <Icon
                      className={cn(
                        "size-4 shrink-0",
                        active ? "text-signal" : "text-muted-foreground"
                      )}
                    />
                    {!collapsed && (
                      <span className="truncate">{item.label}</span>
                    )}
                  </Link>
                )
              })}
            </div>
          </div>

          <div>
            {!collapsed ? (
              <p className="px-3 pb-1.5 text-[11px] font-medium tracking-wider text-muted-foreground/80 uppercase">
                Modules
              </p>
            ) : (
              <div className="mx-2 mb-2 hidden h-px bg-sidebar-border lg:block" />
            )}
            <div className="space-y-0.5">
              {navModules.length === 0
                ? !collapsed && (
                    <p className="px-3 py-2 text-xs text-muted-foreground">
                      No active modules.
                    </p>
                  )
                : navModules.map((mod) => {
                    const active = pathname.startsWith(
                      `/workspace/modules/${mod.module_id}`
                    )
                    return (
                      <Link
                        key={mod.module_id}
                        href={`/workspace/modules/${mod.module_id}`}
                        title={collapsed ? mod.name : undefined}
                        onClick={() => setNavOpen(false)}
                        aria-current={active ? "page" : undefined}
                        className={cn(
                          "flex h-10 items-center gap-3 rounded-xl px-3 text-sm transition-colors",
                          active
                            ? "bg-muted font-medium text-foreground"
                            : "text-muted-foreground hover:bg-muted/60 hover:text-foreground",
                          collapsed && "lg:justify-center lg:px-0"
                        )}
                      >
                        <Box
                          className={cn(
                            "size-4 shrink-0",
                            active ? "text-signal" : "text-muted-foreground"
                          )}
                        />
                        {!collapsed && (
                          <span className="truncate">{mod.name}</span>
                        )}
                      </Link>
                    )
                  })}
            </div>
          </div>
        </nav>

        <div className="hidden px-3 lg:block">
          <button
            type="button"
            onClick={toggleSidebar}
            aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"}
            aria-expanded={!collapsed}
            className={cn(
              "flex h-10 w-full items-center gap-3 rounded-xl px-3 text-sm text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground",
              collapsed && "justify-center px-0"
            )}
          >
            <PanelLeft
              className={cn(
                "size-4 shrink-0 transition-transform duration-200",
                collapsed && "rotate-180"
              )}
            />
            {!collapsed && <span>Collapse</span>}
          </button>
        </div>

        <div
          className={cn(
            "m-3 flex shrink-0 items-center gap-2.5 rounded-xl bg-muted px-3 py-2.5 text-xs text-muted-foreground",
            collapsed && "lg:justify-center lg:px-0"
          )}
        >
          <span className="grid size-7 shrink-0 place-items-center rounded-full bg-card text-signal shadow-soft">
            <ShieldCheck className="size-3.5" />
          </span>
          {!collapsed && (
            <div className="min-w-0 leading-tight">
              <p className="truncate font-medium text-foreground">
                {displayName}
              </p>
              <p className="truncate text-[11px]">{displayRoleLabel}</p>
            </div>
          )}
        </div>
      </aside>

      {/* Main Content */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center justify-between gap-4 bg-background/80 px-5 backdrop-blur-md sm:px-8 lg:mt-3 lg:px-10">
          <div className="flex min-w-0 items-center gap-2.5">
            <button
              type="button"
              onClick={() => setNavOpen(true)}
              aria-label="Open navigation"
              aria-expanded={navOpen}
              className="flex size-9 items-center justify-center rounded-lg border border-border-soft bg-card text-foreground-2 hover:bg-surface-warm lg:hidden"
            >
              <Menu className="size-4" />
            </button>
            <nav
              aria-label="Breadcrumb"
              className="flex min-w-0 items-center gap-1.5 text-sm"
            >
              <span className="hidden truncate text-muted-foreground sm:inline">
                Workspace
              </span>
              <ChevronRight className="hidden size-3.5 shrink-0 text-muted-foreground/60 sm:block" />
              <span className="truncate font-medium text-foreground">
                {meta.title}
              </span>
            </nav>
          </div>

          <div className="flex shrink-0 items-center gap-2.5">
            <StatusChip
              dot
              mono
              tone={staleModules.length > 0 ? "warn" : "ok"}
              label={`Central DB · ${fmtInt(totalRecordCount)} records`}
              title={
                staleModules.length > 0
                  ? `${staleModules.length} module(s) serving last synced data`
                  : "All active modules operational"
              }
              className="hidden md:inline-flex"
            />

            <ThemeToggle className="bg-background shadow-none" />

            <div className="relative" ref={menuRef}>
              <button
                type="button"
                onClick={() => setMenuOpen((v) => !v)}
                aria-haspopup="menu"
                aria-expanded={menuOpen}
                className="flex h-9 items-center gap-2.5 rounded-lg border border-border-soft bg-background pr-2.5 pl-1.5 text-left transition-colors hover:border-border"
              >
                <span className="flex size-6 items-center justify-center rounded-md bg-primary text-[11px] font-bold text-primary-foreground uppercase">
                  {user ? user.name.slice(0, 2) : role.person.initials}
                </span>
                <span className="hidden sm:block">
                  <span className="block text-xs leading-tight font-semibold text-foreground">
                    {displayName}
                  </span>
                  <span className="block text-[10px] leading-tight text-muted-foreground">
                    {displayRoleLabel}
                  </span>
                </span>
                <ChevronDown className="size-3.5 text-muted-foreground" />
              </button>

              {menuOpen && (
                <div
                  role="menu"
                  className="absolute right-0 z-50 mt-2 w-72 overflow-hidden rounded-xl border border-border bg-card shadow-2xl"
                >
                  <div className="border-b border-border-soft px-4 py-3">
                    <p className="text-sm font-semibold text-foreground">
                      {user ? user.name : role.person.name}
                    </p>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                      {user
                        ? `${user.email}${user.department ? ` · ${user.department}` : ""}`
                        : role.blurb}
                    </p>
                  </div>
                  <div className="p-1.5">
                    <p className="px-2.5 py-1.5 font-mono text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                      Switch role perspective
                    </p>
                    {(Object.keys(ROLES) as RoleId[]).map((id) => {
                      const item = ROLES[id]
                      const active = id === role.id
                      return (
                        <button
                          key={id}
                          type="button"
                          role="menuitemradio"
                          aria-checked={active}
                          onClick={() => {
                            setRole(id)
                            setMenuOpen(false)
                          }}
                          className={cn(
                            "flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left transition-colors",
                            active
                              ? "bg-signal-soft text-signal"
                              : "text-foreground-2 hover:bg-surface-warm"
                          )}
                        >
                          <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center">
                            {active ? <Check className="size-3.5" /> : null}
                          </span>
                          <span className="min-w-0 flex-1">
                            <span className="block text-xs font-semibold">
                              {item.label}
                            </span>
                            <span className="block text-[11px] text-muted-foreground">
                              {item.blurb}
                            </span>
                          </span>
                        </button>
                      )
                    })}
                  </div>
                  <div className="border-t border-border-soft p-1.5">
                    <button
                      type="button"
                      onClick={() => {
                        resetDemoData()
                        setMenuOpen(false)
                      }}
                      className="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs font-medium text-foreground-2 transition-colors hover:bg-surface-warm"
                    >
                      <RotateCcw className="size-3.5 text-muted-foreground" />
                      <span>Reset workspace to empty</span>
                    </button>
                    {user ? (
                      <button
                        type="button"
                        onClick={() => {
                          setMenuOpen(false)
                          void logout()
                        }}
                        className="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs font-medium text-foreground-2 transition-colors hover:bg-surface-warm"
                      >
                        <LogOut className="size-3.5 text-muted-foreground" />
                        <span>Sign out</span>
                      </button>
                    ) : (
                      <Link
                        href="/login"
                        onClick={() => setMenuOpen(false)}
                        className="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs font-medium text-foreground-2 transition-colors hover:bg-surface-warm"
                      >
                        <LogOut className="size-3.5 text-muted-foreground" />
                        <span>Sign in page</span>
                      </Link>
                    )}
                  </div>
                </div>
              )}
            </div>
          </div>
        </header>

        <main
          id="main-content"
          tabIndex={-1}
          className="flex-1 overflow-y-auto px-5 pt-4 pb-8 sm:px-8 lg:px-10 lg:pt-6"
        >
          <div className="mx-auto max-w-[1280px] space-y-6">
            <div className="space-y-1">
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                {meta.title}
              </h1>
              <p className="max-w-2xl text-sm text-muted-foreground">
                {meta.subtitle}
              </p>
            </div>
            {accessDenied ? (
              <div
                role="alert"
                className="flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text"
              >
                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                <span>
                  Access restricted. Your role cannot open this page. Ask your
                  department head or the system administrator.
                </span>
              </div>
            ) : (
              children
            )}
          </div>
        </main>
      </div>

      {toastStack}
    </div>
  )
}
