"use client"

import * as React from "react"
import Link from "next/link"
import { usePathname } from "next/navigation"
import { useTheme } from "next-themes"
import {
  LayoutDashboard,
  GitBranch,
  Boxes,
  DatabaseBackup,
  Network,
  Box,
  Menu,
  X,
  AlertTriangle,
  ChevronRight,
  PanelLeft,
  ShieldCheck,
  LogOut,
  Route,
  Sun,
  Moon,
  Monitor,
  Users,
  ScrollText,
  Activity,
  Building2,
} from "lucide-react"
import { ToastStack } from "@/components/shell/toast-stack"
import { ZentraLogo, ZentraMark } from "@/components/shell/zentra-logo"
import { cn } from "@/lib/utils"
import { useAuth } from "@/lib/auth"
import { modulesApi } from "@/lib/api/modules"
import type { ModuleItem } from "@/lib/types"
import { ROLES } from "@/lib/workspace/seed"
import { useWorkspace } from "@/lib/workspace/store"
import type { LucideIcon } from "lucide-react"
import type { RoleId } from "@/lib/workspace/types"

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

interface NavSection {
  title?: string
  items: NavItem[]
}

const OVERVIEW_NAV: NavItem[] = [
  { href: "/", label: "Overview", icon: LayoutDashboard },
]

const MONITORING_NAV: NavItem[] = [
  { href: "/order-tracking", label: "Order tracking", icon: Route },
  {
    href: "/pipeline",
    label: "Data pipeline",
    icon: GitBranch,
    roles: MANAGEMENT_ROLES,
  },
]

const ADMIN_NAV: NavItem[] = [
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
const RESTRICTED_ROUTES: {
  matches: (pathname: string) => boolean
  roles: Set<string>
}[] = [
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
      subtitle: "The numbers that matter for your role",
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
      subtitle: "The numbers that matter for your role",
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
  if (pathname.startsWith("/workspace/integrations")) {
    return {
      title: "Integration hub",
      subtitle: "Track external connected systems, endpoints, and sync health",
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
  if (pathname.startsWith("/order-tracking/cheques/")) {
    return {
      title: "Supplier cheque",
      subtitle: "Print the cheque on the bank's cheque form",
    }
  }
  if (pathname === "/order-tracking/team") {
    return {
      title: "Stage team",
      subtitle: "Who in the department works on its stage",
    }
  }
  if (pathname === "/order-tracking/mentions") {
    return {
      title: "My mentions",
      subtitle: "Stage comments that mention you",
    }
  }
  if (pathname === "/order-tracking/unpaid") {
    return {
      title: "Unpaid report",
      subtitle: "Open invoices, oldest due date first, with a CSV download",
    }
  }
  if (pathname === "/order-tracking/deliveries") {
    return {
      title: "Delivery board",
      subtitle: "Deliveries scheduled for a day, with a CSV download",
    }
  }
  if (pathname.startsWith("/order-tracking/")) {
    return {
      title: "Deal details",
      subtitle: "Stage progress, order activity, and the work for each stage",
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

const emptySubscribe = () => () => {}

function useMediaQuery(query: string) {
  return React.useSyncExternalStore(
    (onChange) => {
      const mq = window.matchMedia(query)
      mq.addEventListener("change", onChange)
      return () => mq.removeEventListener("change", onChange)
    },
    () => window.matchMedia(query).matches,
    () => false
  )
}

function isActivePath(pathname: string, href: string) {
  return href === "/" ? pathname === "/" : pathname.startsWith(href)
}

/** The most specific matching link wins, so a module page does not also
 *  light up the registry link it sits under. */
function findActiveHref(sections: NavSection[], pathname: string) {
  let best: string | undefined
  for (const section of sections) {
    for (const item of section.items) {
      if (
        isActivePath(pathname, item.href) &&
        (!best || item.href.length > best.length)
      )
        best = item.href
    }
  }
  return best
}

/**
 * Nav links with a highlight that slides to the active link. The first
 * placement does not animate, so the page never opens mid-slide.
 */
function NavList({
  sections,
  pathname,
  collapsed,
  onNavigate,
}: {
  sections: NavSection[]
  pathname: string
  collapsed: boolean
  onNavigate?: () => void
}) {
  const navRef = React.useRef<HTMLElement>(null)
  const activeHref = findActiveHref(sections, pathname)
  const [pill, setPill] = React.useState<{
    top: number
    height: number
    ready: boolean
  } | null>(null)

  React.useLayoutEffect(() => {
    const nav = navRef.current
    if (!nav) return
    const measure = () => {
      const active = nav.querySelector<HTMLElement>("a[aria-current=page]")
      setPill((prev) =>
        active
          ? {
              top: active.offsetTop,
              height: active.offsetHeight,
              ready: prev !== null,
            }
          : null
      )
    }
    measure()
    const ro = new ResizeObserver(measure)
    ro.observe(nav)
    return () => ro.disconnect()
  }, [pathname, collapsed, sections])

  return (
    <nav
      ref={navRef}
      aria-label="Primary"
      className="relative flex flex-col gap-5 px-3"
    >
      {pill && (
        <span
          aria-hidden="true"
          className={cn(
            "absolute inset-x-3 top-0 rounded-xl bg-muted",
            pill.ready &&
              "transition-[transform,height] duration-300 ease-fluid motion-reduce:transition-none"
          )}
          style={{
            height: pill.height,
            transform: `translateY(${pill.top}px)`,
          }}
        />
      )}
      {sections.map((section, i) => (
        <div key={section.title ?? i} className="flex flex-col gap-0.5">
          {section.title && !collapsed && (
            <p className="px-3 pb-1 text-[11px] font-medium tracking-wider text-muted-foreground/80 uppercase">
              {section.title}
            </p>
          )}
          {section.title && collapsed && (
            <div className="mx-2 mb-1 h-px bg-sidebar-border" />
          )}
          {section.items.length === 0 && !collapsed && (
            <p className="px-3 py-2 text-xs text-muted-foreground">
              No active modules.
            </p>
          )}
          {section.items.map((item) => {
            const active = item.href === activeHref
            const Icon = item.icon
            return (
              <Link
                key={item.href}
                href={item.href}
                title={collapsed ? item.label : undefined}
                onClick={onNavigate}
                aria-current={active ? "page" : undefined}
                className={cn(
                  "relative z-10 flex h-11 items-center gap-3 rounded-xl px-3 text-sm text-muted-foreground transition-colors duration-200 hover:text-foreground",
                  !active && "hover:bg-muted/50",
                  active && "font-medium text-foreground",
                  collapsed && "justify-center px-0"
                )}
              >
                <Icon
                  className={cn(
                    "size-[18px] shrink-0 transition-colors duration-200",
                    active && "text-primary"
                  )}
                />
                {!collapsed && <span className="truncate">{item.label}</span>}
              </Link>
            )
          })}
        </div>
      ))}
    </nav>
  )
}

function RoleCard({
  name,
  roleLabel,
  collapsed,
}: {
  name: string
  roleLabel: string
  collapsed: boolean
}) {
  return (
    <div
      className={cn(
        "m-3 flex shrink-0 items-center gap-2.5 rounded-2xl bg-muted px-3 py-2.5 text-xs text-muted-foreground",
        collapsed && "justify-center px-0"
      )}
    >
      <span className="grid size-7 shrink-0 place-items-center rounded-full bg-card text-primary shadow-soft">
        <ShieldCheck className="size-3.5" />
      </span>
      {!collapsed && (
        <span className="min-w-0 leading-tight">
          <span className="block truncate font-medium text-foreground">
            {roleLabel}
          </span>
          <span className="block truncate">{name}</span>
        </span>
      )}
    </div>
  )
}

const THEMES = [
  { value: "light", label: "Light", icon: Sun },
  { value: "dark", label: "Dark", icon: Moon },
  { value: "system", label: "System", icon: Monitor },
] as const

function UserMenu({
  name,
  detail,
  roleLabel,
  initials,
  onLogout,
}: {
  name: string
  detail: string
  roleLabel: string
  initials: string
  onLogout: () => void
}) {
  const [open, setOpen] = React.useState(false)
  const ref = React.useRef<HTMLDivElement>(null)
  const { theme, setTheme } = useTheme()
  const mounted = React.useSyncExternalStore(
    emptySubscribe,
    () => true,
    () => false
  )

  React.useEffect(() => {
    if (!open) return
    function onOutside(e: MouseEvent) {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false)
    }
    function onKey(e: KeyboardEvent) {
      if (e.key === "Escape") setOpen(false)
    }
    window.addEventListener("mousedown", onOutside)
    window.addEventListener("keydown", onKey)
    return () => {
      window.removeEventListener("mousedown", onOutside)
      window.removeEventListener("keydown", onKey)
    }
  }, [open])

  return (
    <div className="relative" ref={ref}>
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-label="Account menu"
        aria-haspopup="menu"
        aria-expanded={open}
        className={cn(
          "grid size-11 place-items-center rounded-full transition-shadow duration-200",
          open ? "ring-4 ring-primary/15" : "hover:ring-4 hover:ring-primary/10"
        )}
      >
        <span className="grid size-9 place-items-center rounded-full bg-primary/12 text-xs font-semibold text-primary uppercase">
          {initials}
        </span>
      </button>

      {open && (
        <div
          role="menu"
          className="absolute right-0 z-50 mt-2 w-72 animate-in overflow-hidden rounded-2xl border border-border bg-popover text-popover-foreground shadow-float duration-200 fade-in-0 zoom-in-95 slide-in-from-top-1"
        >
          <div className="border-b border-border-soft px-4 py-3">
            <p className="text-sm font-medium text-foreground">{name}</p>
            <p className="mt-0.5 text-xs text-muted-foreground">{roleLabel}</p>
            <p className="truncate text-xs text-muted-foreground">{detail}</p>
          </div>
          <div className="px-4 pt-3 pb-1.5 text-xs text-muted-foreground">
            Theme
          </div>
          <div className="mx-3 mb-3 grid grid-cols-3 gap-1 rounded-xl bg-muted p-1">
            {THEMES.map((t) => {
              const Icon = t.icon
              const selected = mounted && theme === t.value
              return (
                <button
                  key={t.value}
                  type="button"
                  role="menuitemradio"
                  aria-checked={selected}
                  onClick={() => setTheme(t.value)}
                  className={cn(
                    "flex min-h-9 items-center justify-center gap-1.5 rounded-lg px-1.5 text-xs transition-colors duration-200",
                    selected
                      ? "bg-card font-medium text-foreground shadow-soft"
                      : "text-muted-foreground hover:text-foreground"
                  )}
                >
                  <Icon className="size-3.5" />
                  {t.label}
                </button>
              )
            })}
          </div>
          <div className="border-t border-border-soft p-1.5">
            {/* Always a real logout: it revokes the session and clears
                the tokens even if the user profile has not loaded. */}
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setOpen(false)
                onLogout()
              }}
              className="flex min-h-11 w-full items-center gap-2.5 rounded-xl px-2.5 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted"
            >
              <LogOut className="size-4 text-muted-foreground" />
              Log out
            </button>
          </div>
        </div>
      )}
    </div>
  )
}

export function AppShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname()
  const { user, logout } = useAuth()
  const { role, toasts, pushToast, dismissToast } = useWorkspace()

  const isAuthRoute = AUTH_ROUTES.has(pathname)

  // Signed out, the shell shows no one: never the demo persona.
  const displayName = user ? user.name : "Not signed in"
  const displayRoleLabel =
    user?.role && user.role in ROLES
      ? ROLES[user.role as RoleId].label
      : user
        ? role.label
        : "Sign in to continue"
  const initials = user
    ? user.name
        .split(" ")
        .map((part) => part[0])
        .join("")
        .slice(0, 2)
    : "?"

  // Phones get a slide-out drawer; tablets and up get the icon rail.
  const [navOpen, setNavOpen] = React.useState(false)
  // Desktop: the rail opens over the page while the pointer or keyboard
  // focus is on it. Tablet: a button opens it, since there is no hover.
  const desktop = useMediaQuery("(min-width: 1024px)")
  const [railOpen, setRailOpen] = React.useState(false)
  const hoverTimer = React.useRef<number | undefined>(undefined)
  const [navModules, setNavModules] = React.useState<ModuleItem[]>([])

  // Close the rail when the layout switches between tablet and desktop.
  const [lastDesktop, setLastDesktop] = React.useState(desktop)
  if (lastDesktop !== desktop) {
    setLastDesktop(desktop)
    setRailOpen(false)
  }

  React.useEffect(() => () => window.clearTimeout(hoverTimer.current), [])

  // A short delay keeps the rail from flaring open when the pointer only
  // passes over it.
  const hoverTo = (next: boolean) => {
    window.clearTimeout(hoverTimer.current)
    hoverTimer.current = window.setTimeout(
      () => setRailOpen(next),
      next ? 120 : 80
    )
  }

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

  const userRole = user?.role
  const sections = React.useMemo<NavSection[]>(() => {
    const allowed = (item: NavItem) =>
      !item.roles || (userRole ? item.roles.has(userRole) : false)
    const moduleItems: NavItem[] = navModules.map((mod) => ({
      href: `/workspace/modules/${mod.module_id}`,
      label: mod.name,
      icon: Box,
    }))
    return [
      { items: OVERVIEW_NAV.filter(allowed) },
      { title: "Modules", items: moduleItems },
      { title: "Monitoring", items: MONITORING_NAV.filter(allowed) },
      { title: "Administration", items: ADMIN_NAV.filter(allowed) },
    ].filter((s) => s.items.length > 0 || s.title === "Modules")
  }, [navModules, userRole])

  const currentModuleId = pathname.startsWith("/module/")
    ? pathname.split("/")[2]
    : undefined
  const currentModule = currentModuleId
    ? navModules.find((m) => String(m.module_id) === currentModuleId)
    : undefined
  const meta = getPageMeta(pathname, currentModule?.name)
  const activeHref = findActiveHref(sections, pathname)
  const section =
    sections.find((s) => s.items.some((i) => i.href === activeHref))?.title ??
    "Workspace"
  const accessDenied = !canAccessPath(pathname, user?.role)

  const handleLogout = () =>
    void logout().then(() => pushToast({ tone: "info", title: "Logged out" }))

  const toastStack = <ToastStack toasts={toasts} onDismiss={dismissToast} />

  if (isAuthRoute) {
    return (
      <>
        {children}
        {toastStack}
      </>
    )
  }

  const railCollapsed = !railOpen

  return (
    <div className="flex h-dvh w-full overflow-hidden bg-background text-foreground">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-xs focus:font-semibold focus:text-primary-foreground"
      >
        Skip to main content
      </a>

      {/* Phone drawer */}
      {navOpen && (
        <div
          className="fixed inset-0 z-40 animate-in bg-black/40 duration-200 fade-in-0 md:hidden"
          onClick={() => setNavOpen(false)}
          aria-hidden="true"
        />
      )}
      <aside
        aria-label="Workspace navigation"
        className={cn(
          "fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-sidebar shadow-float transition-transform duration-300 ease-fluid md:hidden",
          navOpen ? "translate-x-0" : "-translate-x-full"
        )}
      >
        <div className="flex h-16 shrink-0 items-center justify-between px-6">
          <ZentraLogo />
          <button
            type="button"
            onClick={() => setNavOpen(false)}
            aria-label="Close navigation"
            className="-mr-2 grid size-11 place-items-center rounded-xl text-muted-foreground hover:bg-muted hover:text-foreground"
          >
            <X className="size-4" />
          </button>
        </div>
        <div className="flex-1 scrollbar-slim overflow-y-auto py-3">
          <NavList
            sections={sections}
            pathname={pathname}
            collapsed={false}
            onNavigate={() => setNavOpen(false)}
          />
        </div>
        <RoleCard
          name={displayName}
          roleLabel={displayRoleLabel}
          collapsed={false}
        />
      </aside>

      {/* Tablet and desktop rail. The wrapper holds the rail's width in the
          layout; the panel inside widens over the page. */}
      <div className="relative z-40 my-3 ml-3 hidden h-[calc(100dvh-1.5rem)] w-[72px] shrink-0 md:block">
        {!desktop && railOpen && (
          <button
            type="button"
            aria-label="Close sidebar"
            tabIndex={-1}
            onClick={() => setRailOpen(false)}
            className="fixed inset-0 -z-10 animate-in cursor-default bg-black/20 duration-200 fade-in-0"
          />
        )}
        <aside
          aria-label="Workspace navigation"
          onMouseEnter={desktop ? () => hoverTo(true) : undefined}
          onMouseLeave={desktop ? () => hoverTo(false) : undefined}
          onFocus={
            desktop
              ? () => {
                  window.clearTimeout(hoverTimer.current)
                  setRailOpen(true)
                }
              : undefined
          }
          onBlur={
            desktop
              ? (e) => {
                  if (!e.currentTarget.contains(e.relatedTarget as Node | null))
                    setRailOpen(false)
                }
              : undefined
          }
          className={cn(
            "absolute inset-y-0 left-0 flex flex-col overflow-hidden rounded-3xl border border-sidebar-border bg-sidebar transition-[width,box-shadow] duration-300 ease-fluid motion-reduce:transition-none",
            railCollapsed ? "w-[72px] shadow-soft" : "w-64 shadow-float"
          )}
        >
          <div
            className={cn(
              "flex h-16 shrink-0 items-center px-6",
              railCollapsed && "justify-center px-0"
            )}
          >
            {railCollapsed ? <ZentraMark /> : <ZentraLogo />}
          </div>
          <div className="flex-1 scrollbar-slim overflow-x-hidden overflow-y-auto py-3">
            <NavList
              sections={sections}
              pathname={pathname}
              collapsed={railCollapsed}
              onNavigate={desktop ? undefined : () => setRailOpen(false)}
            />
          </div>
          {!desktop && (
            <div className={cn("px-3", railCollapsed && "flex justify-center")}>
              <button
                type="button"
                onClick={() => setRailOpen((o) => !o)}
                aria-label={
                  railCollapsed ? "Expand sidebar" : "Collapse sidebar"
                }
                aria-expanded={!railCollapsed}
                className={cn(
                  "flex h-11 w-full items-center gap-3 rounded-xl px-3 text-sm text-muted-foreground transition-colors duration-200 hover:bg-muted/50 hover:text-foreground",
                  railCollapsed && "w-11 justify-center px-0"
                )}
              >
                <PanelLeft
                  className={cn(
                    "size-[18px] shrink-0 transition-transform duration-300 ease-fluid",
                    railCollapsed && "rotate-180"
                  )}
                />
                {!railCollapsed && "Collapse"}
              </button>
            </div>
          )}
          <RoleCard
            name={displayName}
            roleLabel={displayRoleLabel}
            collapsed={railCollapsed}
          />
        </aside>
      </div>

      {/* Main Content */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center justify-between gap-4 bg-background/80 px-4 backdrop-blur-md sm:px-6 md:mt-3">
          <div className="flex min-w-0 items-center gap-1.5">
            <button
              type="button"
              onClick={() => setNavOpen(true)}
              aria-label="Open navigation"
              aria-expanded={navOpen}
              className="-ml-2 grid size-11 place-items-center rounded-xl text-foreground hover:bg-muted md:hidden"
            >
              <Menu className="size-5" />
            </button>
            <nav
              aria-label="Breadcrumb"
              className="flex min-w-0 items-center gap-1.5 text-sm"
            >
              <span className="hidden truncate text-muted-foreground sm:inline">
                {section}
              </span>
              <ChevronRight className="hidden size-3.5 shrink-0 text-muted-foreground/60 sm:block" />
              <span className="truncate font-medium text-foreground">
                {meta.title}
              </span>
            </nav>
          </div>

          <UserMenu
            name={displayName}
            roleLabel={displayRoleLabel}
            detail={
              user
                ? `${user.email}${user.department ? ` · ${user.department}` : ""}`
                : ""
            }
            initials={initials}
            onLogout={handleLogout}
          />
        </header>

        <main
          id="main-content"
          tabIndex={-1}
          className="flex-1 scrollbar-slim overflow-y-auto px-4 pt-4 pb-8 sm:px-6 lg:pt-6"
        >
          {/* Each page fades in on navigation. */}
          <div
            key={pathname}
            className="mx-auto max-w-7xl animate-in space-y-6 duration-500 ease-fluid fade-in-0 slide-in-from-bottom-2 motion-reduce:animate-none"
          >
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
                className="flex items-start gap-2.5 rounded-2xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text"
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
