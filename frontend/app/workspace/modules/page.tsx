"use client"

import * as React from "react"
import Link from "next/link"
import { ArrowUpRight, Plus, RefreshCw, Search, Trash2 } from "lucide-react"
import { RegisterModuleDialog } from "@/components/modules/register-module-dialog"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Select } from "@/components/ui/select"
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import { useAuth } from "@/lib/auth"
import { useWorkspace } from "@/lib/workspace/store"
import type { ModuleItem, ModuleStatus, ModuleType } from "@/lib/types"

function notifyModulesChanged() {
  window.dispatchEvent(new Event("modules:changed"))
}

export default function ModuleRegistryPage() {
  const { hasAction } = useAuth()
  const { pushToast } = useWorkspace()
  const canManage = hasAction("modules.manage")

  const [modules, setModules] = React.useState<ModuleItem[]>([])
  const [page, setPage] = React.useState(1)
  const [lastPage, setLastPage] = React.useState(1)
  const [total, setTotal] = React.useState(0)
  const [statusFilter, setStatusFilter] = React.useState<"all" | ModuleStatus>(
    "all"
  )
  const [typeFilter, setTypeFilter] = React.useState<"all" | ModuleType>("all")
  const [search, setSearch] = React.useState("")
  const [loading, setLoading] = React.useState(true)
  const [error, setError] = React.useState<string | null>(null)
  const [dialogOpen, setDialogOpen] = React.useState(false)

  const loadModules = React.useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const response = await modulesApi.list({
        page,
        status: statusFilter === "all" ? undefined : statusFilter,
      })
      setModules(response.data)
      setLastPage(response.meta?.last_page ?? 1)
      setTotal(response.meta?.total ?? response.data.length)
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : "Unable to load module registry."
      )
    } finally {
      setLoading(false)
    }
  }, [page, statusFilter])

  React.useEffect(() => {
    let active = true
    modulesApi
      .list({
        page,
        status: statusFilter === "all" ? undefined : statusFilter,
      })
      .then((response) => {
        if (!active) return
        setModules(response.data)
        setLastPage(response.meta?.last_page ?? 1)
        setTotal(response.meta?.total ?? response.data.length)
        setError(null)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError
            ? err.message
            : "Unable to load module registry."
        )
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [page, statusFilter])

  async function handleToggleStatus(mod: ModuleItem) {
    const nextStatus: ModuleStatus =
      mod.status === "active" ? "inactive" : "active"
    try {
      const updated = await modulesApi.updateStatus(mod.module_id, nextStatus)
      setModules((prev) =>
        prev.map((item) => (item.module_id === mod.module_id ? updated : item))
      )
      notifyModulesChanged()
      pushToast({
        tone: "ok",
        title:
          nextStatus === "active" ? "Module activated" : "Module deactivated",
        detail: mod.name,
      })
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Unable to update module status."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't update module status",
        detail: message,
      })
    }
  }

  async function handleDelete(mod: ModuleItem) {
    if (!window.confirm(`Delete module "${mod.name}"?`)) return
    try {
      await modulesApi.remove(mod.module_id)
      setModules((prev) =>
        prev.filter((item) => item.module_id !== mod.module_id)
      )
      setTotal((prev) => Math.max(0, prev - 1))
      notifyModulesChanged()
      pushToast({ tone: "info", title: "Module deleted", detail: mod.name })
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Unable to delete module."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't delete module",
        detail: message,
      })
    }
  }

  const filteredModules = React.useMemo(() => {
    const q = search.trim().toLowerCase()
    return modules.filter((mod) => {
      if (typeFilter !== "all" && mod.type !== typeFilter) return false
      if (!q) return true
      return (
        mod.name.toLowerCase().includes(q) ||
        mod.address_key.toLowerCase().includes(q) ||
        mod.aggregate_record.toLowerCase().includes(q) ||
        (mod.department ?? "").toLowerCase().includes(q)
      )
    })
  }, [modules, search, typeFilter])

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5">
          <div className="relative min-w-56 sm:w-64">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              placeholder="Filter by name, key, or department"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="border-border-soft bg-card pl-9 shadow-none"
            />
          </div>

          <Select
            aria-label="Filter by status"
            value={statusFilter}
            onChange={(e) => {
              setPage(1)
              setStatusFilter(e.target.value as "all" | ModuleStatus)
            }}
            className="w-36 border-border-soft bg-card shadow-none"
          >
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </Select>

          <Select
            aria-label="Filter by type"
            value={typeFilter}
            onChange={(e) =>
              setTypeFilter(e.target.value as "all" | ModuleType)
            }
            className="w-32 border-border-soft bg-card shadow-none"
          >
            <option value="all">All types</option>
            <option value="native">Native</option>
            <option value="external">External</option>
          </Select>
        </div>

        <div className="flex items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void loadModules()}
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
              Register module
            </Button>
          ) : null}
        </div>
      </div>

      {error ? (
        <div className="rounded-2xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text">
          {error}
        </div>
      ) : null}

      <div className="overflow-hidden rounded-2xl border border-border/60 bg-card shadow-soft dark:border-border">
        <div className="overflow-x-auto">
          <table className="w-full border-collapse text-left text-sm">
            <thead>
              <tr className="border-b border-border-soft bg-surface-warm/70 text-xs font-medium text-muted-foreground">
                <th className="px-4 py-3">Module</th>
                <th className="px-4 py-3">Address key</th>
                <th className="px-4 py-3">Department</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3 text-right">Fields</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border-soft">
              {loading ? (
                <tr>
                  <td
                    colSpan={7}
                    className="px-4 py-10 text-center text-muted-foreground"
                  >
                    Loading modules...
                  </td>
                </tr>
              ) : filteredModules.length === 0 ? (
                <tr>
                  <td
                    colSpan={7}
                    className="px-4 py-10 text-center text-muted-foreground"
                  >
                    No modules match your filters.
                  </td>
                </tr>
              ) : (
                filteredModules.map((mod) => (
                  <tr
                    key={mod.module_id}
                    className="transition-colors hover:bg-muted/30"
                  >
                    <td className="px-4 py-3">
                      <Link
                        href={`/workspace/modules/${mod.module_id}`}
                        className="font-medium text-foreground underline-offset-4 hover:underline"
                      >
                        {mod.name}
                      </Link>
                      {mod.description ? (
                        <p className="mt-0.5 max-w-xs truncate text-xs text-muted-foreground">
                          {mod.description}
                        </p>
                      ) : null}
                    </td>
                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                      {mod.address_key}
                    </td>
                    <td className="px-4 py-3 text-muted-foreground">
                      {mod.department ?? `#${mod.department_id}`}
                    </td>
                    <td className="px-4 py-3">
                      <Badge variant="outline">{mod.type}</Badge>
                    </td>
                    <td className="px-4 py-3 text-right font-mono text-xs tabular-nums">
                      {mod.fields?.length ?? 0}
                    </td>
                    <td className="px-4 py-3">
                      <Badge
                        variant={
                          mod.status === "active" ? "success" : "secondary"
                        }
                      >
                        {mod.status}
                      </Badge>
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex items-center justify-end gap-1.5">
                        <Link href={`/workspace/modules/${mod.module_id}`}>
                          <Button variant="outline" size="xs">
                            Open
                            <ArrowUpRight className="size-3" />
                          </Button>
                        </Link>
                        {canManage ? (
                          <>
                            <Button
                              type="button"
                              variant="ghost"
                              size="xs"
                              onClick={() => void handleToggleStatus(mod)}
                            >
                              {mod.status === "active"
                                ? "Deactivate"
                                : "Activate"}
                            </Button>
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon-xs"
                              onClick={() => void handleDelete(mod)}
                              aria-label={`Delete ${mod.name}`}
                            >
                              <Trash2 className="size-3.5 text-muted-foreground" />
                            </Button>
                          </>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        <div className="flex items-center justify-between border-t border-border px-4 py-3 text-xs text-muted-foreground">
          <span className="tabular-nums">
            {total} module{total === 1 ? "" : "s"} total
          </span>
          <div className="flex items-center gap-2">
            <Button
              type="button"
              variant="outline"
              size="xs"
              disabled={page <= 1 || loading}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
            >
              Previous
            </Button>
            <span className="tabular-nums">
              Page {page} of {lastPage}
            </span>
            <Button
              type="button"
              variant="outline"
              size="xs"
              disabled={page >= lastPage || loading}
              onClick={() => setPage((p) => p + 1)}
            >
              Next
            </Button>
          </div>
        </div>
      </div>

      <RegisterModuleDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        onCreated={(created) => {
          setModules((prev) => [created, ...prev])
          setTotal((prev) => prev + 1)
          notifyModulesChanged()
        }}
      />
    </div>
  )
}
