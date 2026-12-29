"use client"

import * as React from "react"
import Link from "next/link"
import {
  AlertCircle,
  CheckCircle2,
  GitBranch,
  Loader2,
  Play,
  Plus,
  RefreshCw,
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
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import { useAuth } from "@/lib/auth"
import { itemLines } from "@/lib/module-items"
import { useWorkspace } from "@/lib/workspace/store"
import type {
  ModuleItem,
  ModulePipelineRule,
  PipelineRuleType,
  PipelineValidationResult,
} from "@/lib/types"

const RULE_TYPES: PipelineRuleType[] = ["required", "min", "max", "regex", "in"]

const PREVIEW_LIMIT = 50

function CleanedRows({
  rows,
  fields,
}: {
  rows: Record<string, unknown>[]
  fields: string[]
}) {
  return (
    <div className="space-y-1">
      <div
        className="max-h-72 overflow-auto rounded-xl border"
        role="region"
        aria-label="Cleaned rows"
        tabIndex={0}
      >
        <table className="w-full text-left text-xs">
          <thead className="bg-muted">
            <tr>
              {fields.map((field) => (
                <th key={field} scope="col" className="px-2 py-1.5 font-medium">
                  {field}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y">
            {rows.slice(0, PREVIEW_LIMIT).map((row, index) => {
              const values = (row.payload ?? row) as Record<string, unknown>
              return (
                <tr key={index}>
                  {fields.map((field) => (
                    <td key={field} className="px-2 py-1.5 whitespace-nowrap">
                      {itemLines(values[field])?.join("; ") ??
                        String(values[field] ?? "—")}
                    </td>
                  ))}
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      {rows.length > PREVIEW_LIMIT && (
        <p className="text-xs text-muted-foreground">
          Showing the first {PREVIEW_LIMIT} of {rows.length} rows.
        </p>
      )}
    </div>
  )
}

export default function PipelinePage() {
  const { hasAction } = useAuth()
  const { pushToast } = useWorkspace()
  const canManage = hasAction("modules.manage")
  const canRunPipeline = hasAction("pipeline.run")
  const canImport = canManage || hasAction("records.create")

  const [modules, setModules] = React.useState<ModuleItem[]>([])
  const [selectedId, setSelectedId] = React.useState<string>("")
  const [selectedMod, setSelectedMod] = React.useState<ModuleItem | null>(null)
  const [rules, setRules] = React.useState<ModulePipelineRule[]>([])
  const [loadingList, setLoadingList] = React.useState(true)
  const [loadingMod, setLoadingMod] = React.useState(false)
  const [savingRules, setSavingRules] = React.useState(false)
  const [running, setRunning] = React.useState(false)
  const [importing, setImporting] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)
  const [notice, setNotice] = React.useState<string | null>(null)

  // New rule form
  const [newField, setNewField] = React.useState("")
  const [newType, setNewType] = React.useState<PipelineRuleType>("required")
  const [newValue, setNewValue] = React.useState("")
  const [newMessage, setNewMessage] = React.useState("")

  // File / JSON import & validation state
  const [importFile, setImportFile] = React.useState<File | null>(null)
  const [jsonInput, setJsonInput] = React.useState("")
  const [validationResult, setValidationResult] =
    React.useState<PipelineValidationResult | null>(null)

  const loadModules = React.useCallback(async () => {
    setLoadingList(true)
    setError(null)
    try {
      const res = await modulesApi.list({ page: 1 })
      setModules(res.data)
      if (res.data.length > 0) {
        setSelectedId((prev) =>
          prev && res.data.some((m) => String(m.module_id) === prev)
            ? prev
            : String(res.data[0].module_id)
        )
      }
    } catch (err) {
      setError(
        err instanceof ApiError ? err.message : "Unable to load modules."
      )
    } finally {
      setLoadingList(false)
    }
  }, [])

  React.useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- existing load pattern
    void loadModules()
  }, [loadModules])

  React.useEffect(() => {
    if (!selectedId) {
      // eslint-disable-next-line react-hooks/set-state-in-effect -- existing load pattern
      setSelectedMod(null)
      setRules([])
      return
    }
    let active = true
    setLoadingMod(true)
    setError(null)
    setNotice(null)
    setValidationResult(null)
    modulesApi
      .get(selectedId)
      .then((mod) => {
        if (!active) return
        setSelectedMod(mod)
        setRules(mod.pipeline_rules ?? [])
        setNewField(mod.fields?.[0]?.field_name ?? "")
      })
      .catch((err) => {
        if (!active) return
        setError(
          err instanceof ApiError
            ? err.message
            : "Unable to load module details."
        )
      })
      .finally(() => {
        if (active) setLoadingMod(false)
      })
    return () => {
      active = false
    }
  }, [selectedId])

  function handleAddRule(e: React.FormEvent) {
    e.preventDefault()
    const fieldName = newField || selectedMod?.fields?.[0]?.field_name || ""
    if (!fieldName) return
    setRules((prev) => [
      ...prev,
      {
        field_name: fieldName,
        rule_type: newType,
        rule_value: newType === "required" ? null : newValue.trim() || null,
        error_message: newMessage.trim() || null,
        is_active: true,
      },
    ])
    setNewValue("")
    setNewMessage("")
    setNotice(null)
    pushToast({
      tone: "info",
      title: "Rule added",
      detail: "Save rules to apply changes.",
    })
  }

  function handleToggleRule(index: number) {
    const nextActive = !rules[index]?.is_active
    setRules((prev) =>
      prev.map((r, i) => (i === index ? { ...r, is_active: !r.is_active } : r))
    )
    setNotice(null)
    pushToast({
      tone: "info",
      title: nextActive ? "Rule enabled" : "Rule disabled",
      detail: "Save rules to apply changes.",
    })
  }

  function handleRemoveRule(index: number) {
    setRules((prev) => prev.filter((_, i) => i !== index))
    setNotice(null)
    pushToast({
      tone: "info",
      title: "Rule removed",
      detail: "Save rules to apply changes.",
    })
  }

  async function handleSaveRules() {
    if (!selectedMod) return
    setSavingRules(true)
    setError(null)
    setNotice(null)
    try {
      const updated = await modulesApi.updatePipelineRules(
        selectedMod.module_id,
        rules
      )
      setSelectedMod(updated)
      setRules(updated.pipeline_rules ?? [])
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

  function buildPayload(): {
    records?: Record<string, unknown>[]
    importFile?: File
  } {
    if (importFile) {
      return { importFile }
    }
    const trimmed = jsonInput.trim()
    if (!trimmed) {
      throw new Error("Select a CSV file or enter a JSON array of records.")
    }
    const parsed = JSON.parse(trimmed)
    if (!Array.isArray(parsed)) {
      throw new Error("JSON payload must be an array of record objects.")
    }
    return { records: parsed as Record<string, unknown>[] }
  }

  async function handleValidate() {
    if (!selectedMod) return
    setError(null)
    setNotice(null)
    setValidationResult(null)
    let payload: { records?: Record<string, unknown>[]; importFile?: File }
    try {
      payload = buildPayload()
    } catch (err) {
      const message = err instanceof Error ? err.message : "Invalid input."
      setError(message)
      pushToast({ tone: "danger", title: "Validation failed", detail: message })
      return
    }

    setRunning(true)
    try {
      const result = await modulesApi.validatePipeline(
        selectedMod.module_id,
        payload
      )
      setValidationResult(result)
      pushToast({
        tone: (result.invalid_count ?? 0) > 0 ? "warn" : "ok",
        title: "Validation complete",
        detail: `${result.valid_count ?? 0} valid · ${result.invalid_count ?? 0} invalid`,
      })
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Pipeline validation failed."
      setError(message)
      pushToast({ tone: "danger", title: "Validation failed", detail: message })
    } finally {
      setRunning(false)
    }
  }

  async function handleImport() {
    if (!selectedMod) return
    setError(null)
    setNotice(null)
    let payload: { records?: Record<string, unknown>[]; importFile?: File }
    try {
      payload = buildPayload()
    } catch (err) {
      const message = err instanceof Error ? err.message : "Invalid input."
      setError(message)
      pushToast({ tone: "danger", title: "Import failed", detail: message })
      return
    }

    setImporting(true)
    try {
      const result = await modulesApi.importRecords(
        selectedMod.module_id,
        payload
      )
      setNotice(
        `Imported ${result.imported_count} record(s) into ${selectedMod.name}. Rejected ${result.rejected_count}, duplicates removed ${result.duplicate_count}.`
      )
      pushToast({
        tone: result.rejected_count > 0 ? "warn" : "ok",
        title: "Records imported",
        detail: `${result.imported_count} imported · ${result.rejected_count} rejected · ${result.duplicate_count} duplicates`,
      })
      setValidationResult({
        valid_count: result.imported_count,
        invalid_count: result.rejected_count,
        duplicate_count: result.duplicate_count,
        errors: result.errors,
      })
      setImportFile(null)
      setJsonInput("")
    } catch (err) {
      if (err instanceof ApiError && err.errors) {
        const flatErrors = Object.entries(err.errors).map(
          ([field, messages]) => ({
            field,
            message: messages.join(", "),
          })
        )
        if (flatErrors.length > 0) {
          setValidationResult({
            valid_count: 0,
            invalid_count: flatErrors.length,
            errors: flatErrors,
          })
        }
      }
      const message = err instanceof ApiError ? err.message : "Import failed."
      setError(message)
      pushToast({ tone: "danger", title: "Import failed", detail: message })
    } finally {
      setImporting(false)
    }
  }

  if (loadingList) {
    return (
      <div className="flex items-center gap-2 py-12 text-sm text-muted-foreground">
        <Loader2 className="size-4 animate-spin" />
        Loading modules…
      </div>
    )
  }

  if (modules.length === 0) {
    return (
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <GitBranch className="size-4" />
            No registered modules
          </CardTitle>
          <CardDescription>
            Register a module in the Module Registry before configuring pipeline
            rules or importing files.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Link href="/workspace/modules">
            <Button size="sm">Open module registry</Button>
          </Link>
        </CardContent>
      </Card>
    )
  }

  const fields = selectedMod?.fields ?? []

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-[260px] space-y-1.5">
          <Label htmlFor="pipeline-module">Target module</Label>
          <Select
            id="pipeline-module"
            value={selectedId}
            onChange={(e) => setSelectedId(e.target.value)}
          >
            {modules.map((m) => (
              <option key={m.module_id} value={String(m.module_id)}>
                {m.name} ({m.address_key}) — {m.status}
              </option>
            ))}
          </Select>
        </div>

        <div className="flex items-center gap-2">
          <Button
            variant="outline"
            size="sm"
            onClick={() => void loadModules()}
            disabled={loadingList || loadingMod}
          >
            <RefreshCw className="mr-1.5 size-3.5" />
            Refresh
          </Button>
          {selectedMod && (
            <Link href={`/workspace/modules/${selectedMod.module_id}`}>
              <Button variant="outline" size="sm">
                Open module workspace
              </Button>
            </Link>
          )}
        </div>
      </div>

      {error && (
        <div className="flex items-start gap-2 rounded-2xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
          <AlertCircle className="mt-0.5 size-4 shrink-0" />
          <span>{error}</span>
        </div>
      )}

      {notice && (
        <div className="flex items-start gap-2 rounded-2xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
          <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
          <span>{notice}</span>
        </div>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Validation & File Import */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <Upload className="size-4" />
              Validate &amp; import records
            </CardTitle>
            <CardDescription>
              Upload a CSV file or paste JSON records. The preview cleans and
              checks them without saving. Import saves the valid rows to{" "}
              {selectedMod?.name ?? "the selected module"} and lists the
              rejected ones. Dates like 05/03/2026 are read day first.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="import-csv">CSV file</Label>
              <Input
                id="import-csv"
                type="file"
                accept=".csv,text/csv"
                onChange={(e) => {
                  const file = e.target.files?.[0] ?? null
                  setImportFile(file)
                  setValidationResult(null)
                }}
              />
              {importFile && (
                <p className="text-xs text-muted-foreground">
                  Selected: {importFile.name} ({importFile.size} bytes)
                </p>
              )}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="import-json">Or JSON records array</Label>
              <Textarea
                id="import-json"
                rows={6}
                placeholder='[{"field_name": "value"}]'
                value={jsonInput}
                onChange={(e) => {
                  setJsonInput(e.target.value)
                  if (e.target.value.trim()) setImportFile(null)
                }}
              />
            </div>

            <div className="flex flex-wrap gap-2">
              <Button
                variant="outline"
                onClick={() => void handleValidate()}
                disabled={
                  !canRunPipeline || running || loadingMod || !selectedMod
                }
              >
                {running ? (
                  <Loader2 className="mr-1.5 size-4 animate-spin" />
                ) : (
                  <Play className="mr-1.5 size-4" />
                )}
                Preview cleaned data
              </Button>
              <Button
                onClick={() => void handleImport()}
                disabled={!canImport || importing || loadingMod || !selectedMod}
              >
                {importing ? (
                  <Loader2 className="mr-1.5 size-4 animate-spin" />
                ) : (
                  <Upload className="mr-1.5 size-4" />
                )}
                Import records
              </Button>
            </div>

            {validationResult && (
              <div className="space-y-2 rounded-xl border p-3 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant="success">
                    Valid: {validationResult.valid_count ?? 0}
                  </Badge>
                  <Badge
                    variant={
                      (validationResult.invalid_count ?? 0) > 0
                        ? "destructive"
                        : "secondary"
                    }
                  >
                    Rejected: {validationResult.invalid_count ?? 0}
                  </Badge>
                  <Badge variant="secondary">
                    Duplicates removed: {validationResult.duplicate_count ?? 0}
                  </Badge>
                </div>
                {validationResult.valid_rows &&
                  validationResult.valid_rows.length > 0 && (
                    <CleanedRows
                      rows={validationResult.valid_rows}
                      fields={fields.map((f) => f.field_name)}
                    />
                  )}
                {Array.isArray(validationResult.errors) &&
                  validationResult.errors.length > 0 && (
                    <ul className="max-h-48 space-y-1 overflow-y-auto text-xs text-destructive">
                      {validationResult.errors.map((errItem, idx) => (
                        <li key={idx}>
                          {errItem.row !== undefined
                            ? `Row ${errItem.row}: `
                            : ""}
                          {errItem.field ? `${errItem.field} — ` : ""}
                          {errItem.message ??
                            (errItem.errors
                              ? errItem.errors.join(" ")
                              : "Validation error")}
                        </li>
                      ))}
                    </ul>
                  )}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Pipeline Rules */}
        <Card>
          <CardHeader className="flex flex-row items-start justify-between gap-2">
            <div>
              <CardTitle>Pipeline validation rules</CardTitle>
              <CardDescription>
                Rules enforced on {selectedMod?.name ?? "module"} during dry-run
                validation and file/JSON imports.
              </CardDescription>
            </div>
            {canManage && (
              <Button
                size="sm"
                onClick={() => void handleSaveRules()}
                disabled={savingRules || loadingMod || !selectedMod}
              >
                {savingRules ? (
                  <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                ) : (
                  <Save className="mr-1.5 size-3.5" />
                )}
                Save rules
              </Button>
            )}
          </CardHeader>
          <CardContent className="space-y-4">
            {rules.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                No pipeline rules configured for this module yet.
              </p>
            ) : (
              <ul className="divide-y rounded-xl border">
                {rules.map((rule, idx) => (
                  <li
                    key={`${rule.field_name}-${rule.rule_type}-${idx}`}
                    className="flex items-center justify-between gap-3 px-3 py-2.5 text-sm"
                  >
                    <div className="min-w-0">
                      <div className="flex items-center gap-2 font-medium">
                        <span>{rule.field_name}</span>
                        <Badge variant="secondary">{rule.rule_type}</Badge>
                        {rule.rule_value && (
                          <span className="truncate text-xs text-muted-foreground">
                            = {rule.rule_value}
                          </span>
                        )}
                      </div>
                      {rule.error_message && (
                        <p className="text-xs text-muted-foreground">
                          {rule.error_message}
                        </p>
                      )}
                    </div>
                    {canManage && (
                      <div className="flex shrink-0 items-center gap-1.5">
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => handleToggleRule(idx)}
                        >
                          {rule.is_active ? "Active" : "Paused"}
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => handleRemoveRule(idx)}
                          aria-label="Remove rule"
                        >
                          <Trash2 className="size-4 text-destructive" />
                        </Button>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            )}

            {canManage && fields.length > 0 && (
              <form
                onSubmit={handleAddRule}
                className="space-y-3 rounded-xl border bg-muted/30 p-3"
              >
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                  Add rule
                </p>
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <Select
                    value={newField || fields[0].field_name}
                    onChange={(e) => setNewField(e.target.value)}
                  >
                    {fields.map((f) => (
                      <option key={f.field_name} value={f.field_name}>
                        {f.field_name} ({f.field_type})
                      </option>
                    ))}
                  </Select>
                  <Select
                    value={newType}
                    onChange={(e) =>
                      setNewType(e.target.value as PipelineRuleType)
                    }
                  >
                    {RULE_TYPES.map((t) => (
                      <option key={t} value={t}>
                        {t}
                      </option>
                    ))}
                  </Select>
                </div>
                {newType !== "required" && (
                  <Input
                    placeholder={
                      newType === "in"
                        ? "Comma-separated values (e.g. open,closed)"
                        : "Threshold or regex pattern"
                    }
                    value={newValue}
                    onChange={(e) => setNewValue(e.target.value)}
                  />
                )}
                <Input
                  placeholder="Optional custom error message"
                  value={newMessage}
                  onChange={(e) => setNewMessage(e.target.value)}
                />
                <Button type="submit" variant="outline" size="sm">
                  <Plus className="mr-1.5 size-3.5" />
                  Add rule to draft
                </Button>
              </form>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
