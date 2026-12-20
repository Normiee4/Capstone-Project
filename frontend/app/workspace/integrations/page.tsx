"use client"

import * as React from "react"
import Link from "next/link"
import {
  AlertCircle,
  ArrowUpRight,
  CheckCircle2,
  Clock,
  Globe,
  Plus,
  RefreshCw,
  Search,
  Unplug,
} from "lucide-react"
import { RegisterModuleDialog } from "@/components/modules/register-module-dialog"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Select } from "@/components/ui/select"
import { ApiError } from "@/lib/api/client"
import { integrationsApi } from "@/lib/api/integrations"
import { useAuth } from "@/lib/auth"
import { useWorkspace } from "@/lib/workspace/store"
import type { ConnectionStatus, ModuleItem } from "@/lib/types"

type ConnectionFilter = "all" | "connected" | "pending" | "disconnected"

function connectionBadgeVariant(status: ConnectionStatus) {
  if (status === "connected") return "success"
  if (status === "pending") return "warning"
  if (status === "disconnected") return "destructive"
  return "secondary"
}

function formatTimestamp(iso: string | null) {
  if (!iso) return "Never"
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleString(undefined, {
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  })
}

export default function IntegrationHubPage() {
  const { hasAction } = useAuth()
  const { pushToast } = useWorkspace()
  const canManage = hasAction("modules.manage")

  const [systems, setSystems] = React.useState<ModuleItem[]>([])
  const [filter, setFilter] = React.useState<ConnectionFilter>("all")
  const [search, setSearch] = React.useState("")
  const [loading, setLoading] = React.useState(true)
  const [updatingId, setUpdatingId] = React.useState<number | null>(null)
  const [error, setError] = React.useState<string | null>(null)
  const [dialogOpen, setDialogOpen] = React.useState(false)

  const loadSystems = React.useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const external = await integrationsApi.listExternalSystems()
      setSystems(external)
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : "Unable to load external systems."
      )
    } finally {
      setLoading(false)
    }
  }, [])

  React.useEffect(() => {
    let active = true
    integrationsApi
      .listExternalSystems()
      .then((external) => {
        if (!active) return
        setSystems(external)
        setError(null)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError
            ? err.message
            : "Unable to load external systems."
        )
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [])

  async function handleConnectionChange(
    mod: ModuleItem,
    nextStatus: ConnectionStatus
  ) {
    setUpdatingId(mod.module_id)
    setError(null)
    try {
      const updated = await integrationsApi.updateConnectionStatus(
        mod.module_id,
        nextStatus
      )
      setSystems((prev) =>
        prev.map((item) => (item.module_id === mod.module_id ? updated : item))
      )
      pushToast({
        tone: "ok",
        title: "Connection status updated",
        detail: `${mod.name} is now ${nextStatus}`,
      })
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Unable to update connection status."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't update connection status",
        detail: message,
      })
    } finally {
      setUpdatingId(null)
    }
  }

  const counts = React.useMemo(() => {
    return {
      total: systems.length,
      connected: systems.filter((s) => s.connection_status === "connected")
        .length,
      pending: systems.filter((s) => s.connection_status === "pending").length,
      disconnected: systems.filter(
        (s) => s.connection_status === "disconnected"
      ).length,
    }
  }, [systems])

  const filteredSystems = React.useMemo(() => {
    const q = search.trim().toLowerCase()
    return systems.filter((sys) => {
      if (filter !== "all" && sys.connection_status !== filter) return false
      if (!q) return true
      const endpoint = String(
        sys.connection_config?.endpoint ?? ""
      ).toLowerCase()
      return (
        sys.name.toLowerCase().includes(q) ||
        sys.address_key.toLowerCase().includes(q) ||
        (sys.department ?? "").toLowerCase().includes(q) ||
        endpoint.includes(q)
      )
    })
  }, [systems, filter, search])

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5">
          <div className="relative min-w-56 sm:w-64">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              placeholder="Filter by system name, key, or endpoint"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="border-border-soft bg-card pl-9 shadow-none"
            />
          </div>

          <Select
            aria-label="Filter by connection status"
            value={filter}
            onChange={(e) => setFilter(e.target.value as ConnectionFilter)}
            className="w-40 border-border-soft bg-card shadow-none"
          >
            <option value="all">All connections</option>
            <option value="connected">Connected</option>
            <option value="pending">Pending</option>
            <option value="disconnected">Disconnected</option>
          </Select>
        </div>

        <div className="flex items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void loadSystems()}
            disabled={loading}
          >
            <RefreshCw
              className={`size-3.5 ${loading ? "animate-spin" : ""}`}
            />
            Refresh
          </Button>
          {canManage ? (
            <Button size="sm" onClick={() => setDialogOpen(true)}>
              <Plus className="size-3.5" />
              Connect system
            </Button>
          ) : null}
        </div>
      </div>

      <section className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
        <SummaryCard
          label="External systems"
          value={counts.total}
          icon={<Globe className="size-4 text-muted-foreground" />}
        />
        <SummaryCard
          label="Connected"
          value={counts.connected}
          icon={<CheckCircle2 className="size-4 text-success-text" />}
        />
        <SummaryCard
          label="Pending"
          value={counts.pending}
          icon={<Clock className="size-4 text-warn-text" />}
        />
        <SummaryCard
          label="Disconnected"
          value={counts.disconnected}
          icon={<Unplug className="size-4 text-danger-text" />}
        />
      </section>

      {error ? (
        <div
          role="alert"
          className="flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text"
        >
          <AlertCircle className="mt-0.5 size-4 shrink-0" />
          <span>{error}</span>
        </div>
      ) : null}

      {loading ? (
        <div className="grid gap-4 md:grid-cols-2">
          <div className="h-44 animate-pulse rounded-lg border border-border bg-muted/40" />
          <div className="h-44 animate-pulse rounded-lg border border-border bg-muted/40" />
        </div>
      ) : filteredSystems.length === 0 ? (
        <Card>
          <CardContent className="py-12 text-center">
            <p className="text-sm text-muted-foreground">
              No external systems match the current filter.
            </p>
            {canManage ? (
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="mt-4"
                onClick={() => setDialogOpen(true)}
              >
                <Plus className="size-3.5" />
                Connect external system
              </Button>
            ) : null}
          </CardContent>
        </Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {filteredSystems.map((sys) => {
            const endpoint =
              typeof sys.connection_config?.endpoint === "string"
                ? sys.connection_config.endpoint
                : "Not configured"
            const protocol =
              typeof sys.connection_config?.protocol === "string"
                ? sys.connection_config.protocol
                : "REST"
            const syncInterval =
              typeof sys.connection_config?.sync_interval === "string"
                ? sys.connection_config.sync_interval
                : "Manual"

            return (
              <Card
                key={sys.module_id}
                className="flex flex-col justify-between rounded-xl border-border-soft shadow-none"
              >
                <CardHeader className="space-y-2 pb-3">
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <CardTitle className="truncate text-base">
                        {sys.name}
                      </CardTitle>
                      <CardDescription className="mt-1 font-mono text-xs">
                        {sys.address_key} ·{" "}
                        {sys.department ?? `Department #${sys.department_id}`}
                      </CardDescription>
                    </div>
                    <div className="flex shrink-0 items-center gap-1.5">
                      <Badge
                        variant={connectionBadgeVariant(sys.connection_status)}
                      >
                        {sys.connection_status}
                      </Badge>
                      <Badge
                        variant={
                          sys.status === "active" ? "outline" : "secondary"
                        }
                      >
                        {sys.status}
                      </Badge>
                    </div>
                  </div>
                </CardHeader>

                <CardContent className="space-y-4">
                  <dl className="grid grid-cols-1 gap-x-4 gap-y-2.5 border-t border-border-soft pt-3 text-xs sm:grid-cols-2">
                    <div className="col-span-2">
                      <dt className="text-muted-foreground">Endpoint</dt>
                      <dd className="mt-0.5 truncate font-mono text-foreground">
                        {endpoint}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-muted-foreground">Protocol</dt>
                      <dd className="mt-0.5 font-medium text-foreground">
                        {protocol}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-muted-foreground">Sync interval</dt>
                      <dd className="mt-0.5 font-medium text-foreground">
                        {syncInterval}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-muted-foreground">Schema fields</dt>
                      <dd className="mt-0.5 font-mono text-foreground tabular-nums">
                        {sys.fields?.length ?? 0}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-muted-foreground">Last updated</dt>
                      <dd className="mt-0.5 text-foreground tabular-nums">
                        {formatTimestamp(sys.updated_at)}
                      </dd>
                    </div>
                  </dl>

                  <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                    {canManage ? (
                      <Select
                        aria-label={`Connection status for ${sys.name}`}
                        value={sys.connection_status}
                        disabled={updatingId === sys.module_id}
                        onChange={(e) =>
                          void handleConnectionChange(
                            sys,
                            e.target.value as ConnectionStatus
                          )
                        }
                        className="h-8 w-40 text-xs"
                      >
                        <option value="connected">Connected</option>
                        <option value="pending">Pending</option>
                        <option value="disconnected">Disconnected</option>
                      </Select>
                    ) : (
                      <span className="text-xs text-muted-foreground">
                        Read-only access
                      </span>
                    )}

                    <Link href={`/workspace/modules/${sys.module_id}`}>
                      <Button variant="outline" size="xs">
                        Inspect module
                        <ArrowUpRight className="size-3" />
                      </Button>
                    </Link>
                  </div>
                </CardContent>
              </Card>
            )
          })}
        </div>
      )}

      <RegisterModuleDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        defaultType="external"
        onCreated={(created) => {
          if (created.type === "external") {
            setSystems((prev) => [created, ...prev])
          }
        }}
      />
    </div>
  )
}

function SummaryCard({
  label,
  value,
  icon,
}: {
  label: string
  value: number
  icon: React.ReactNode
}) {
  return (
    <Card className="rounded-xl border-border-soft shadow-none">
      <CardHeader className="flex-row items-center justify-between space-y-0 pb-1.5">
        <CardDescription className="text-xs font-medium text-muted-foreground">
          {label}
        </CardDescription>
        {icon}
      </CardHeader>
      <CardContent>
        <div className="text-2xl font-semibold tracking-tight tabular-nums">
          {value}
        </div>
      </CardContent>
    </Card>
  )
}
