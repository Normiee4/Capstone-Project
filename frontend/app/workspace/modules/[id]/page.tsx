"use client"

import * as React from "react"
import Link from "next/link"
import { useParams } from "next/navigation"
import {
  AlertCircle,
  Archive,
  ArrowLeft,
  CheckCircle2,
  Loader2,
  Plus,
  Save,
  Trash2,
  Upload,
} from "lucide-react"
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
import { Label } from "@/components/ui/label"
import { Select } from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { ModuleDashboard } from "@/components/modules/module-dashboard"
import { RecordDetails } from "@/components/modules/record-details"
import { SyncHistory } from "@/components/modules/sync-history"
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import { useAuth } from "@/lib/auth"
import { useWorkspace } from "@/lib/workspace/store"
import type {
  ConnectionStatus,
  ModuleField,
  ModuleFieldType,
  ModuleItem,
  ModulePipelineRule,
  ModuleRecord,
  ModuleType,
  PipelineRuleType,
  PipelineValidationResult,
} from "@/lib/types"

type TabKey = "dashboard" | "schema" | "pipeline" | "records"

export default function ModuleDetailPage() {
  const params = useParams<{ id: string }>()
  const moduleId = params.id
  const { hasAction } = useAuth()
  const { pushToast } = useWorkspace()

  const canManage = hasAction("modules.manage")
  const canRunPipeline = hasAction("pipeline.run")
  const canViewRecords = hasAction("records.view")
  const canCreateRecords = hasAction("records.create")
  const canArchiveRecords = hasAction("records.archive")

  const [tab, setTab] = React.useState<TabKey>("dashboard")
  const [mod, setMod] = React.useState<ModuleItem | null>(null)
  const [loading, setLoading] = React.useState(true)
  const [error, setError] = React.useState<string | null>(null)
  const [notice, setNotice] = React.useState<string | null>(null)

  // Editable schema/metadata state
  const [name, setName] = React.useState("")
  const [aggregateRecord, setAggregateRecord] = React.useState("")
  const [description, setDescription] = React.useState("")
  const [type, setType] = React.useState<ModuleType>("native")
  const [connectionStatus, setConnectionStatus] =
    React.useState<ConnectionStatus>("n/a")
  const [endpoint, setEndpoint] = React.useState("")
  const [createsDeals, setCreatesDeals] = React.useState(false)
  const [protocol, setProtocol] = React.useState("REST")
  const [syncInterval, setSyncInterval] = React.useState("15m")
  const [fields, setFields] = React.useState<ModuleField[]>([])
  const [savingSchema, setSavingSchema] = React.useState(false)

  // Pipeline rules & validation state
  const [rules, setRules] = React.useState<ModulePipelineRule[]>([])
  const [savingRules, setSavingRules] = React.useState(false)
  const [batchJson, setBatchJson] = React.useState("[]")
  const [batchFile, setBatchFile] = React.useState<File | null>(null)
  const [validating, setValidating] = React.useState(false)
  const [validationResult, setValidationResult] =
    React.useState<PipelineValidationResult | null>(null)

  // Records state
  const [records, setRecords] = React.useState<ModuleRecord[]>([])
  const [recordsPage, setRecordsPage] = React.useState(1)
  const [recordsLastPage, setRecordsLastPage] = React.useState(1)
  const [loadingRecords, setLoadingRecords] = React.useState(false)
  const [importFile, setImportFile] = React.useState<File | null>(null)
  const [importing, setImporting] = React.useState(false)
  const [newRecordKey, setNewRecordKey] = React.useState("")
  const [newRecordPayload, setNewRecordPayload] = React.useState("{}")
  const [creatingRecord, setCreatingRecord] = React.useState(false)

  const syncFormState = React.useCallback((item: ModuleItem) => {
    setName(item.name)
    setAggregateRecord(item.aggregate_record)
    setDescription(item.description ?? "")
    setType(item.type)
    setConnectionStatus(item.connection_status)
    setEndpoint(String(item.connection_config?.endpoint ?? ""))
    setProtocol(String(item.connection_config?.protocol ?? "REST"))
    setSyncInterval(String(item.connection_config?.sync_interval ?? "15m"))
    setCreatesDeals(item.creates_deals)
    setFields(item.fields ?? [])
    setRules(item.pipeline_rules ?? [])
  }, [])

  React.useEffect(() => {
    let active = true
    modulesApi
      .get(moduleId)
      .then((item) => {
        if (!active) return
        setMod(item)
        syncFormState(item)
        setError(null)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError && err.status === 404
            ? "Module not found."
            : err instanceof ApiError
              ? err.message
              : "Unable to load module."
        )
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [moduleId, syncFormState])

  React.useEffect(() => {
    if (tab !== "records" || !canViewRecords) return
    let active = true
    modulesApi
      .listRecords(moduleId, recordsPage)
      .then((res) => {
        if (!active) return
        setRecords(res.data)
        setRecordsLastPage(res.meta?.last_page ?? 1)
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError ? err.message : "Unable to load records."
        )
      })
      .finally(() => {
        if (active) setLoadingRecords(false)
      })
    return () => {
      active = false
    }
  }, [tab, canViewRecords, moduleId, recordsPage])

  async function handleSaveSchema(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSavingSchema(true)
    setError(null)
    setNotice(null)

    try {
      const updated = await modulesApi.update(moduleId, {
        name: name.trim(),
        aggregate_record: aggregateRecord.trim(),
        description: description.trim() || null,
        type,
        connection_status: type === "external" ? connectionStatus : "n/a",
        connection_config:
          type === "external"
            ? {
                endpoint: endpoint.trim() || undefined,
                protocol: protocol.trim() || undefined,
                sync_interval: syncInterval.trim() || undefined,
              }
            : null,
        creates_deals: createsDeals,
        fields: fields
          .filter((f) => f.field_name.trim().length > 0)
          .map((f, index) => ({
            field_name: f.field_name.trim(),
            field_type: f.field_type,
            is_required: f.is_required,
            enum_options:
              f.field_type === "status" ? (f.enum_options ?? []) : undefined,
            sort_order: index,
          })),
      })
      setMod(updated)
      syncFormState(updated)
      setNotice("Module schema updated.")
      pushToast({
        tone: "ok",
        title: "Module schema saved",
        detail: updated.name,
      })
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Failed to save module."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't save module schema",
        detail: message,
      })
    } finally {
      setSavingSchema(false)
    }
  }

  async function handleSaveRules() {
    setSavingRules(true)
    setError(null)
    setNotice(null)
    try {
      const cleaned = rules
        .filter((r) => r.field_name.trim().length > 0)
        .map((r) => ({
          field_name: r.field_name.trim(),
          rule_type: r.rule_type,
          rule_value: r.rule_value || null,
          error_message: r.error_message || null,
          is_active: r.is_active,
        }))
      const updated = await modulesApi.updatePipelineRules(moduleId, cleaned)
      setMod(updated)
      syncFormState(updated)
      setNotice("Pipeline rules saved.")
      pushToast({ tone: "ok", title: "Pipeline rules saved" })
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Failed to save pipeline rules."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't save pipeline rules",
        detail: message,
      })
    } finally {
      setSavingRules(false)
    }
  }

  async function handleValidateBatch() {
    setValidating(true)
    setError(null)
    setValidationResult(null)
    try {
      if (batchFile) {
        const result = await modulesApi.validatePipeline(moduleId, {
          importFile: batchFile,
        })
        setValidationResult(result)
        pushToast({
          tone: (result.invalid_count ?? 0) > 0 ? "warn" : "ok",
          title: "Validation complete",
          detail: `${result.valid_count ?? 0} valid · ${result.invalid_count ?? 0} invalid`,
        })
      } else {
        const parsed = JSON.parse(batchJson) as Record<string, unknown>[]
        const result = await modulesApi.validatePipeline(moduleId, {
          records: parsed,
        })
        setValidationResult(result)
        pushToast({
          tone: (result.invalid_count ?? 0) > 0 ? "warn" : "ok",
          title: "Validation complete",
          detail: `${result.valid_count ?? 0} valid · ${result.invalid_count ?? 0} invalid`,
        })
      }
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Invalid JSON or validation request failed."
      setError(message)
      pushToast({ tone: "danger", title: "Validation failed", detail: message })
    } finally {
      setValidating(false)
    }
  }

  const loadRecords = React.useCallback(async () => {
    if (!canViewRecords) return
    setLoadingRecords(true)
    try {
      const res = await modulesApi.listRecords(moduleId, recordsPage)
      setRecords(res.data)
      setRecordsLastPage(res.meta?.last_page ?? 1)
    } catch (err) {
      setError(
        err instanceof ApiError ? err.message : "Unable to load records."
      )
    } finally {
      setLoadingRecords(false)
    }
  }, [canViewRecords, moduleId, recordsPage])

  async function handleImportRecords() {
    if (!importFile) return
    setImporting(true)
    setError(null)
    setNotice(null)
    try {
      const res = await modulesApi.importRecords(moduleId, {
        importFile,
      })
      setNotice(
        `Imported ${res.imported_count} record(s). Rejected ${res.rejected_count}, duplicates removed ${res.duplicate_count}.`
      )
      pushToast({
        tone: res.rejected_count > 0 ? "warn" : "ok",
        title: "Records imported",
        detail: `${res.imported_count} imported · ${res.rejected_count} rejected · ${res.duplicate_count} duplicates`,
      })
      if (res.rejected_count > 0) {
        setError(
          res.errors
            .map((e) => `Row ${e.row}: ${e.errors?.join(" ")}`)
            .slice(0, 5)
            .join(" ")
        )
      }
      setImportFile(null)
      await loadRecords()
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Failed to import records."
      setError(message)
      pushToast({ tone: "danger", title: "Import failed", detail: message })
    } finally {
      setImporting(false)
    }
  }

  async function handleCreateRecord(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setCreatingRecord(true)
    setError(null)
    setNotice(null)
    try {
      const parsedPayload = JSON.parse(newRecordPayload) as Record<
        string,
        unknown
      >
      await modulesApi.createRecord(moduleId, {
        aggregate_key: newRecordKey.trim() || null,
        payload: parsedPayload,
      })
      setNewRecordKey("")
      setNewRecordPayload("{}")
      setNotice("Record created.")
      pushToast({ tone: "ok", title: "Record created" })
      await loadRecords()
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Invalid JSON payload or create request failed."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't create record",
        detail: message,
      })
    } finally {
      setCreatingRecord(false)
    }
  }

  async function handleArchiveRecord(recordId: number) {
    setError(null)
    try {
      await modulesApi.archiveRecord(moduleId, recordId)
      setRecords((prev) =>
        prev.map((rec) =>
          rec.record_id === recordId ? { ...rec, status: "archived" } : rec
        )
      )
      pushToast({
        tone: "info",
        title: "Record archived",
        detail: `Record #${recordId}`,
      })
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Failed to archive record."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't archive record",
        detail: message,
      })
    }
  }

  if (loading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-muted" />
        <div className="h-64 animate-pulse rounded-2xl border border-border bg-muted/40" />
      </div>
    )
  }

  if (!mod) {
    return (
      <div className="space-y-4">
        <Link
          href="/workspace/modules"
          className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
        >
          <ArrowLeft className="size-4" />
          Back to module registry
        </Link>
        <div className="rounded-2xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
          {error ?? "Module not found."}
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div className="space-y-3">
        <Link
          href="/workspace/modules"
          className="inline-flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
        >
          <ArrowLeft className="size-3.5" />
          Back to module registry
        </Link>

        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <div className="flex flex-wrap items-center gap-2.5">
              <h2 className="text-xl font-semibold tracking-tight">
                {mod.name}
              </h2>
              <Badge variant="outline">{mod.type}</Badge>
              <Badge
                variant={mod.status === "active" ? "success" : "secondary"}
              >
                {mod.status}
              </Badge>
              {mod.type === "external" ? (
                <Badge
                  variant={
                    mod.connection_status === "connected"
                      ? "success"
                      : mod.connection_status === "pending"
                        ? "warning"
                        : "destructive"
                  }
                >
                  {mod.connection_status}
                </Badge>
              ) : null}
            </div>
            <p className="mt-1 font-mono text-xs text-muted-foreground">
              {mod.address_key} · {mod.aggregate_record} ·{" "}
              {mod.department ?? `Department #${mod.department_id}`}
            </p>
          </div>
        </div>
      </div>

      {error ? (
        <div
          role="alert"
          className="flex items-start gap-2.5 rounded-2xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger-text"
        >
          <AlertCircle className="mt-0.5 size-4 shrink-0" />
          <span>{error}</span>
        </div>
      ) : null}

      {notice ? (
        <div
          role="status"
          className="flex items-start gap-2.5 rounded-2xl border border-success/25 bg-success-soft px-4 py-3 text-sm text-success-text"
        >
          <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
          <span>{notice}</span>
        </div>
      ) : null}

      <div className="flex border-b border-border-soft">
        {(
          [
            { key: "dashboard", label: "Dashboard" },
            { key: "schema", label: "Schema and details" },
            { key: "pipeline", label: "Pipeline rules" },
            { key: "records", label: "Records and import" },
          ] as const
        ).map((item) => (
          <button
            key={item.key}
            type="button"
            onClick={() => setTab(item.key)}
            className={`border-b-2 px-4 py-2.5 text-sm font-medium transition-colors ${
              tab === item.key
                ? "border-signal text-foreground"
                : "border-transparent text-muted-foreground hover:text-foreground"
            }`}
          >
            {item.label}
          </button>
        ))}
      </div>

      {tab === "dashboard" ? (
        <ModuleDashboard
          module={mod}
          canViewRecords={canViewRecords}
          onViewRecords={() => setTab("records")}
        />
      ) : null}

      {tab === "schema" ? (
        <form onSubmit={handleSaveSchema} className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle>Module configuration</CardTitle>
              <CardDescription>
                Core metadata and external integration settings.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <Label htmlFor="edit-name">Module name</Label>
                  <Input
                    id="edit-name"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    disabled={!canManage}
                  />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="edit-agg">Aggregate record</Label>
                  <Input
                    id="edit-agg"
                    value={aggregateRecord}
                    onChange={(e) => setAggregateRecord(e.target.value)}
                    disabled={!canManage}
                    className="font-mono"
                  />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="edit-type">Type</Label>
                  <Select
                    id="edit-type"
                    value={type}
                    onChange={(e) => setType(e.target.value as ModuleType)}
                    disabled={!canManage}
                  >
                    <option value="native">Native</option>
                    <option value="external">External</option>
                  </Select>
                </div>
                {type === "external" ? (
                  <div className="space-y-1.5">
                    <Label htmlFor="edit-conn">Connection status</Label>
                    <Select
                      id="edit-conn"
                      value={connectionStatus}
                      onChange={(e) =>
                        setConnectionStatus(e.target.value as ConnectionStatus)
                      }
                      disabled={!canManage}
                    >
                      <option value="connected">Connected</option>
                      <option value="pending">Pending</option>
                      <option value="disconnected">Disconnected</option>
                    </Select>
                  </div>
                ) : null}
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="edit-desc">Description</Label>
                <Textarea
                  id="edit-desc"
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  disabled={!canManage}
                />
              </div>

              <label className="flex items-start gap-2.5 text-sm">
                <input
                  type="checkbox"
                  checked={createsDeals}
                  onChange={(e) => setCreatesDeals(e.target.checked)}
                  disabled={!canManage}
                  className="mt-0.5 size-4 rounded border-input"
                />
                <span>
                  <span className="font-medium">
                    Create Order Tracking deals from these records
                  </span>
                  <span className="block text-xs text-muted-foreground">
                    A record with the stage Deal won becomes a deal. Saving adds
                    the fields a deal needs.
                  </span>
                </span>
              </label>

              {type === "external" ? (
                <div className="grid gap-4 rounded-xl border border-border bg-muted/30 p-4 sm:grid-cols-3">
                  <div className="space-y-1.5 sm:col-span-2">
                    <Label htmlFor="edit-endpoint">Endpoint URL</Label>
                    <Input
                      id="edit-endpoint"
                      value={endpoint}
                      onChange={(e) => setEndpoint(e.target.value)}
                      disabled={!canManage}
                      aria-describedby="edit-endpoint-hint"
                    />
                    <p
                      id="edit-endpoint-hint"
                      className="text-xs text-muted-foreground"
                    >
                      Hidden parts show as ********. Leave them to keep the
                      saved URL, or enter a full new one.
                    </p>
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="edit-protocol">Protocol</Label>
                    <Input
                      id="edit-protocol"
                      value={protocol}
                      onChange={(e) => setProtocol(e.target.value)}
                      disabled={!canManage}
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="edit-sync">Sync interval</Label>
                    <Input
                      id="edit-sync"
                      value={syncInterval}
                      onChange={(e) => setSyncInterval(e.target.value)}
                      disabled={!canManage}
                    />
                  </div>
                </div>
              ) : null}
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex-row items-center justify-between space-y-0">
              <div>
                <CardTitle>Schema fields</CardTitle>
                <CardDescription>
                  Typed fields enforced on record creation and import.
                </CardDescription>
              </div>
              {canManage ? (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() =>
                    setFields((prev) => [
                      ...prev,
                      {
                        field_name: "",
                        field_type: "text",
                        is_required: false,
                        enum_options: [],
                      },
                    ])
                  }
                >
                  <Plus className="size-3.5" />
                  Add field
                </Button>
              ) : null}
            </CardHeader>
            <CardContent className="space-y-2.5">
              {fields.length === 0 ? (
                <p className="py-4 text-sm text-muted-foreground">
                  No fields defined for this module.
                </p>
              ) : (
                fields.map((field, index) => (
                  <div
                    key={index}
                    className="grid gap-2 rounded-xl border border-border p-3 sm:grid-cols-[1fr_130px_auto_auto]"
                  >
                    <Input
                      value={field.field_name}
                      disabled={!canManage}
                      placeholder="field_name"
                      className="font-mono text-xs"
                      onChange={(e) =>
                        setFields((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? { ...item, field_name: e.target.value }
                              : item
                          )
                        )
                      }
                    />
                    <Select
                      value={field.field_type}
                      disabled={!canManage}
                      onChange={(e) =>
                        setFields((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? {
                                  ...item,
                                  field_type: e.target.value as ModuleFieldType,
                                }
                              : item
                          )
                        )
                      }
                    >
                      <option value="text">text</option>
                      <option value="int">int</option>
                      <option value="amount">amount</option>
                      <option value="date">date</option>
                      <option value="status">status</option>
                      <option value="items">items</option>
                    </Select>
                    <label className="flex items-center gap-1.5 px-2 text-xs text-muted-foreground">
                      <input
                        type="checkbox"
                        checked={field.is_required}
                        disabled={!canManage}
                        onChange={(e) =>
                          setFields((prev) =>
                            prev.map((item, idx) =>
                              idx === index
                                ? { ...item, is_required: e.target.checked }
                                : item
                            )
                          )
                        }
                      />
                      Required
                    </label>
                    {canManage ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={() =>
                          setFields((prev) =>
                            prev.filter((_, idx) => idx !== index)
                          )
                        }
                        aria-label="Remove field"
                      >
                        <Trash2 className="size-3.5 text-muted-foreground" />
                      </Button>
                    ) : (
                      <span />
                    )}
                    {field.field_type === "status" ? (
                      <div className="sm:col-span-4">
                        <Input
                          disabled={!canManage}
                          placeholder="Enum options (comma-separated)"
                          value={(field.enum_options ?? []).join(", ")}
                          onChange={(e) =>
                            setFields((prev) =>
                              prev.map((item, idx) =>
                                idx === index
                                  ? {
                                      ...item,
                                      enum_options: e.target.value
                                        .split(",")
                                        .map((s) => s.trim())
                                        .filter(Boolean),
                                    }
                                  : item
                              )
                            )
                          }
                          className="text-xs"
                        />
                      </div>
                    ) : null}
                  </div>
                ))
              )}

              {canManage ? (
                <div className="flex justify-end pt-3">
                  <Button type="submit" disabled={savingSchema}>
                    {savingSchema ? (
                      <Loader2 className="size-4 animate-spin" />
                    ) : (
                      <Save className="size-4" />
                    )}
                    Save schema
                  </Button>
                </div>
              ) : null}
            </CardContent>
          </Card>
        </form>
      ) : null}

      {tab === "schema" && canManage && mod.type === "external" ? (
        <SyncHistory moduleId={mod.module_id} />
      ) : null}

      {tab === "pipeline" ? (
        <div className="space-y-6">
          <Card>
            <CardHeader className="flex-row items-center justify-between space-y-0">
              <div>
                <CardTitle>Validation rules</CardTitle>
                <CardDescription>
                  Rules checked during pipeline validation and record import.
                </CardDescription>
              </div>
              {canManage ? (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() =>
                    setRules((prev) => [
                      ...prev,
                      {
                        field_name: fields[0]?.field_name ?? "",
                        rule_type: "required",
                        rule_value: "",
                        error_message: "",
                        is_active: true,
                      },
                    ])
                  }
                >
                  <Plus className="size-3.5" />
                  Add rule
                </Button>
              ) : null}
            </CardHeader>
            <CardContent className="space-y-3">
              {rules.length === 0 ? (
                <p className="py-4 text-sm text-muted-foreground">
                  No pipeline rules configured.
                </p>
              ) : (
                rules.map((rule, index) => (
                  <div
                    key={index}
                    className="grid gap-2 rounded-xl border border-border p-3 sm:grid-cols-[1fr_110px_1fr_1fr_auto]"
                  >
                    <Input
                      placeholder="field_name"
                      disabled={!canManage}
                      value={rule.field_name}
                      onChange={(e) =>
                        setRules((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? { ...item, field_name: e.target.value }
                              : item
                          )
                        )
                      }
                      className="font-mono text-xs"
                    />
                    <Select
                      disabled={!canManage}
                      value={rule.rule_type}
                      onChange={(e) =>
                        setRules((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? {
                                  ...item,
                                  rule_type: e.target.value as PipelineRuleType,
                                }
                              : item
                          )
                        )
                      }
                    >
                      <option value="required">required</option>
                      <option value="min">min</option>
                      <option value="max">max</option>
                      <option value="regex">regex</option>
                      <option value="in">in</option>
                    </Select>
                    <Input
                      placeholder="Rule value"
                      disabled={!canManage}
                      value={rule.rule_value ?? ""}
                      onChange={(e) =>
                        setRules((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? { ...item, rule_value: e.target.value }
                              : item
                          )
                        )
                      }
                      className="text-xs"
                    />
                    <Input
                      placeholder="Error message"
                      disabled={!canManage}
                      value={rule.error_message ?? ""}
                      onChange={(e) =>
                        setRules((prev) =>
                          prev.map((item, idx) =>
                            idx === index
                              ? { ...item, error_message: e.target.value }
                              : item
                          )
                        )
                      }
                      className="text-xs"
                    />
                    {canManage ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={() =>
                          setRules((prev) =>
                            prev.filter((_, idx) => idx !== index)
                          )
                        }
                        aria-label="Remove rule"
                      >
                        <Trash2 className="size-3.5 text-muted-foreground" />
                      </Button>
                    ) : (
                      <span />
                    )}
                  </div>
                ))
              )}

              {canManage ? (
                <div className="flex justify-end pt-2">
                  <Button
                    type="button"
                    onClick={() => void handleSaveRules()}
                    disabled={savingRules}
                  >
                    {savingRules ? (
                      <Loader2 className="size-4 animate-spin" />
                    ) : (
                      <Save className="size-4" />
                    )}
                    Save rules
                  </Button>
                </div>
              ) : null}
            </CardContent>
          </Card>

          {canRunPipeline ? (
            <Card>
              <CardHeader>
                <CardTitle>Validate batch</CardTitle>
                <CardDescription>
                  Test a JSON array or CSV file against active rules without
                  persisting records.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-1.5">
                  <Label htmlFor="batch-csv">CSV file (optional)</Label>
                  <Input
                    id="batch-csv"
                    type="file"
                    accept=".csv,.txt"
                    onChange={(e) => setBatchFile(e.target.files?.[0] ?? null)}
                  />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="batch-json">Or JSON records array</Label>
                  <Textarea
                    id="batch-json"
                    value={batchJson}
                    onChange={(e) => setBatchJson(e.target.value)}
                    className="font-mono text-xs"
                    rows={5}
                  />
                </div>
                <Button
                  type="button"
                  onClick={() => void handleValidateBatch()}
                  disabled={validating}
                >
                  {validating ? (
                    <Loader2 className="size-4 animate-spin" />
                  ) : null}
                  Validate batch
                </Button>

                {validationResult ? (
                  <pre className="overflow-x-auto rounded-xl border border-border bg-muted/40 p-3 font-mono text-xs">
                    {JSON.stringify(validationResult, null, 2)}
                  </pre>
                ) : null}
              </CardContent>
            </Card>
          ) : null}
        </div>
      ) : null}

      {tab === "records" ? (
        <div className="space-y-6">
          {canManage || canCreateRecords ? (
            <div className="grid gap-4 md:grid-cols-2">
              <Card>
                <CardHeader>
                  <CardTitle>Import CSV</CardTitle>
                  <CardDescription>
                    Upload a CSV file to import validated records into this
                    module.
                  </CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                  <Input
                    type="file"
                    accept=".csv,.txt"
                    onChange={(e) => setImportFile(e.target.files?.[0] ?? null)}
                  />
                  <Button
                    type="button"
                    disabled={!importFile || importing}
                    onClick={() => void handleImportRecords()}
                  >
                    {importing ? (
                      <Loader2 className="size-4 animate-spin" />
                    ) : (
                      <Upload className="size-4" />
                    )}
                    Import records
                  </Button>
                </CardContent>
              </Card>

              <Card>
                <CardHeader>
                  <CardTitle>Create record</CardTitle>
                  <CardDescription>
                    Insert a single record payload directly.
                  </CardDescription>
                </CardHeader>
                <CardContent>
                  <form onSubmit={handleCreateRecord} className="space-y-3">
                    <Input
                      placeholder="Aggregate key (optional)"
                      value={newRecordKey}
                      onChange={(e) => setNewRecordKey(e.target.value)}
                      className="font-mono text-xs"
                    />
                    <Textarea
                      value={newRecordPayload}
                      onChange={(e) => setNewRecordPayload(e.target.value)}
                      placeholder='{"title": "Sample"}'
                      className="font-mono text-xs"
                      rows={3}
                    />
                    <Button type="submit" disabled={creatingRecord}>
                      {creatingRecord ? (
                        <Loader2 className="size-4 animate-spin" />
                      ) : (
                        <Plus className="size-4" />
                      )}
                      Add record
                    </Button>
                  </form>
                </CardContent>
              </Card>
            </div>
          ) : null}

          <Card>
            <CardHeader>
              <CardTitle>Module records</CardTitle>
              <CardDescription>
                Records stored under {mod.name}.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              {!canViewRecords ? (
                <p className="text-sm text-muted-foreground">
                  Your role does not include records.view permission.
                </p>
              ) : loadingRecords ? (
                <p className="py-6 text-center text-sm text-muted-foreground">
                  Loading records...
                </p>
              ) : records.length === 0 ? (
                <p className="py-6 text-center text-sm text-muted-foreground">
                  No records found.
                </p>
              ) : (
                <div className="overflow-x-auto rounded-xl border border-border">
                  <table className="w-full border-collapse text-left text-sm">
                    <thead>
                      <tr className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                        <th className="px-4 py-2.5">ID</th>
                        <th className="px-4 py-2.5">Aggregate key</th>
                        <th className="px-4 py-2.5">Status</th>
                        <th className="px-4 py-2.5">Source</th>
                        <th className="px-4 py-2.5">Details</th>
                        <th className="px-4 py-2.5 text-right">Actions</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {records.map((rec) => (
                        <tr key={rec.record_id}>
                          <td className="px-4 py-2.5 font-mono text-xs tabular-nums">
                            #{rec.record_id}
                          </td>
                          <td className="px-4 py-2.5 font-mono text-xs">
                            {rec.aggregate_key ?? "None"}
                          </td>
                          <td className="px-4 py-2.5">
                            <Badge variant="outline">{rec.status}</Badge>
                          </td>
                          <td className="px-4 py-2.5 text-xs text-muted-foreground">
                            {rec.source ?? "manual"}
                          </td>
                          <td className="max-w-sm min-w-72 px-4 py-2.5">
                            <RecordDetails
                              record={rec}
                              fields={mod.fields ?? []}
                            />
                          </td>
                          <td className="px-4 py-2.5 text-right">
                            {canArchiveRecords && rec.status !== "archived" ? (
                              <Button
                                type="button"
                                variant="ghost"
                                size="xs"
                                onClick={() =>
                                  void handleArchiveRecord(rec.record_id)
                                }
                              >
                                <Archive className="size-3" />
                                Archive
                              </Button>
                            ) : null}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}

              {recordsLastPage > 1 ? (
                <div className="flex items-center justify-end gap-2 text-xs text-muted-foreground">
                  <Button
                    type="button"
                    variant="outline"
                    size="xs"
                    disabled={recordsPage <= 1}
                    onClick={() => setRecordsPage((p) => Math.max(1, p - 1))}
                  >
                    Previous
                  </Button>
                  <span className="tabular-nums">
                    Page {recordsPage} of {recordsLastPage}
                  </span>
                  <Button
                    type="button"
                    variant="outline"
                    size="xs"
                    disabled={recordsPage >= recordsLastPage}
                    onClick={() => setRecordsPage((p) => p + 1)}
                  >
                    Next
                  </Button>
                </div>
              ) : null}
            </CardContent>
          </Card>
        </div>
      ) : null}
    </div>
  )
}
