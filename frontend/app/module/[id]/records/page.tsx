"use client"

import * as React from "react"
import Link from "next/link"
import { useParams } from "next/navigation"
import { ArrowLeft, Download, Inbox, Plus, Search } from "lucide-react"
import { useWorkspace } from "@/lib/workspace/store"
import { dateShort, downloadCsv, fmtInt, toCsv } from "@/lib/workspace/format"
import { stockStatus } from "@/lib/workspace/validation"
import {
  EmptyState,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"

const PAGE_SIZE = 20

export default function ModuleRecordsPage() {
  const params = useParams<{ id: string }>()
  const moduleId = params?.id ?? ""
  const { state, can, addRecord } = useWorkspace()

  const mod = state.modules.find((m) => m.id === moduleId)
  const [query, setQuery] = React.useState("")
  const [page, setPage] = React.useState(1)
  const [addOpen, setAddOpen] = React.useState(false)
  const [formValues, setFormValues] = React.useState<Record<string, string>>({})
  const [formErrors, setFormErrors] = React.useState<string[]>([])

  if (!mod) {
    return (
      <Panel>
        <div className="p-6">
          <EmptyState
            icon={<Inbox className="size-5" />}
            title="Module not found"
            description="Return to the registry to choose an active module."
            action={
              <Link href="/registry">
                <PillButton size="sm">Open module registry</PillButton>
              </Link>
            }
          />
        </div>
      </Panel>
    )
  }

  const isIms = mod.id === "ims"
  const canInput = mod.kind === "native" && can("inputRecords")

  const q = query.trim().toLowerCase()
  const filtered = q
    ? mod.records.filter((r) =>
        mod.schema.some((f) =>
          String(r[f.key] ?? "")
            .toLowerCase()
            .includes(q)
        )
      )
    : mod.records

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice(
    (safePage - 1) * PAGE_SIZE,
    safePage * PAGE_SIZE
  )

  function handleExportCsv() {
    if (!mod) return
    const headers = mod.schema.map((f) => f.label)
    const rows = filtered.map((r) =>
      mod.schema.map((f) => {
        const v = r[f.key]
        return typeof v === "boolean" ? String(v) : v
      })
    )
    downloadCsv(`${mod.key}-records.csv`, toCsv(headers, rows))
  }

  function openAddModal() {
    if (!mod) return
    const defaults: Record<string, string> = {}
    for (const f of mod.schema) {
      if (f.type === "date") defaults[f.key] = new Date().toISOString().slice(0, 10)
      else if (f.type === "enum" && f.options?.length) defaults[f.key] = f.options[0]
      else defaults[f.key] = ""
    }
    setFormValues(defaults)
    setFormErrors([])
    setAddOpen(true)
  }

  function handleAddSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!mod) return
    const payload: Record<string, string | number> = {}
    for (const f of mod.schema) {
      const raw = formValues[f.key] ?? ""
      payload[f.key] = f.type === "number" && raw !== "" ? Number(raw) : raw
    }
    const res = addRecord(mod.id, payload)
    if (!res.ok) {
      setFormErrors(
        res.reasons?.map((r) => r.message) ?? ["Record failed validation."]
      )
      return
    }
    setAddOpen(false)
  }

  return (
    <div className="space-y-8">
      <Panel>
        <PanelHeader
          title={`${mod.name} records`}
          subtitle={`${fmtInt(filtered.length)} matching row${filtered.length === 1 ? "" : "s"}`}
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Link href={`/module/${mod.id}`}>
                <PillButton variant="ghost" size="sm">
                  <ArrowLeft className="size-3.5" /> Dashboard
                </PillButton>
              </Link>
              <PillButton
                variant="secondary"
                size="sm"
                disabled={filtered.length === 0}
                onClick={handleExportCsv}
              >
                <Download className="size-3.5" /> Export CSV
              </PillButton>
              {canInput && (
                <PillButton size="sm" onClick={openAddModal}>
                  <Plus className="size-3.5" /> Add record
                </PillButton>
              )}
            </div>
          }
        />

        <div className="border-b border-border-soft px-6 py-3.5">
          <div className="relative max-w-sm">
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <input
              type="search"
              aria-label={`Search ${mod.name} records`}
              placeholder={`Search ${mod.name}...`}
              value={query}
              onChange={(e) => {
                setQuery(e.target.value)
                setPage(1)
              }}
              className="h-9 w-full rounded-lg border border-border bg-background pl-9 pr-4 text-xs text-foreground"
            />
          </div>
        </div>

        {pageRows.length === 0 ? (
          <div className="p-6">
            <EmptyState
              icon={<Inbox className="size-5" />}
              title={
                mod.records.length === 0
                  ? "No records in this module yet"
                  : "No matching records"
              }
              description={
                mod.records.length === 0
                  ? "Add a validated record or run the pipeline to populate this table."
                  : "Try clearing or adjusting your search query."
              }
              action={
                mod.records.length === 0 && canInput ? (
                  <PillButton size="sm" onClick={openAddModal}>
                    <Plus className="size-3.5" /> Add record
                  </PillButton>
                ) : undefined
              }
            />
          </div>
        ) : (
          <div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead>
                  <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                    {mod.schema.map((f) => (
                      <th
                        key={f.key}
                        className={`px-3 py-3 font-semibold first:pl-6 last:pr-6 ${
                          f.type === "number" ? "text-right" : ""
                        }`}
                      >
                        {f.label}
                      </th>
                    ))}
                    {isIms && <th className="py-3 pl-3 pr-6 font-semibold">Stock status</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border-soft">
                  {pageRows.map((row) => {
                    const status = isIms ? stockStatus(row) : null
                    return (
                      <tr key={row.id} className="hover:bg-background/40">
                        {mod.schema.map((f) => {
                          const val = row[f.key]
                          return (
                            <td
                              key={f.key}
                              className={`px-3 py-3 first:pl-6 last:pr-6 ${
                                f.type === "number"
                                  ? "text-right font-mono tabular-nums"
                                  : "text-foreground-2"
                              }`}
                            >
                              {f.type === "date"
                                ? dateShort(val)
                                : f.type === "number"
                                  ? fmtInt(val as number)
                                  : String(val ?? "—")}
                            </td>
                          )
                        })}
                        {isIms && status && (
                          <td className="py-3 pl-3 pr-6">
                            <StatusChip
                              label={
                                status === "out"
                                  ? "Out of stock"
                                  : status === "low"
                                    ? "Low stock"
                                    : "In stock"
                              }
                              tone={
                                status === "out"
                                  ? "danger"
                                  : status === "low"
                                    ? "warn"
                                    : "ok"
                              }
                            />
                          </td>
                        )}
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {totalPages > 1 && (
              <div className="flex items-center justify-between border-t border-border-soft px-6 py-3.5 text-xs text-muted-foreground">
                <span>
                  Page {safePage} of {totalPages}
                </span>
                <div className="flex gap-2">
                  <PillButton
                    variant="secondary"
                    size="sm"
                    disabled={safePage <= 1}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                  >
                    Previous
                  </PillButton>
                  <PillButton
                    variant="secondary"
                    size="sm"
                    disabled={safePage >= totalPages}
                    onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                  >
                    Next
                  </PillButton>
                </div>
              </div>
            )}
          </div>
        )}
      </Panel>

      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title={`Add record · ${mod.name}`}
        subtitle="Validated against active module rules before saving."
      >
        <form onSubmit={handleAddSubmit} className="space-y-4">
          {formErrors.length > 0 && (
            <div className="rounded-xl border border-danger/40 bg-danger-soft p-3 text-xs text-danger-text">
              <ul className="list-disc space-y-1 pl-4">
                {formErrors.map((err, i) => (
                  <li key={i}>{err}</li>
                ))}
              </ul>
            </div>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {mod.schema.map((f) => (
              <label key={f.key} className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  {f.label}
                  {f.required ? " *" : ""}
                </span>
                {f.type === "enum" && f.options ? (
                  <select
                    value={formValues[f.key] ?? ""}
                    onChange={(e) =>
                      setFormValues((prev) => ({
                        ...prev,
                        [f.key]: e.target.value,
                      }))
                    }
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  >
                    {f.options.map((opt) => (
                      <option key={opt} value={opt}>
                        {opt}
                      </option>
                    ))}
                  </select>
                ) : (
                  <input
                    type={
                      f.type === "number"
                        ? "number"
                        : f.type === "date"
                          ? "date"
                          : f.type === "email"
                            ? "email"
                            : "text"
                    }
                    value={formValues[f.key] ?? ""}
                    onChange={(e) =>
                      setFormValues((prev) => ({
                        ...prev,
                        [f.key]: e.target.value,
                      }))
                    }
                    className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground"
                  />
                )}
              </label>
            ))}
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <PillButton
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => setAddOpen(false)}
            >
              Cancel
            </PillButton>
            <PillButton type="submit" size="sm">
              Save record
            </PillButton>
          </div>
        </form>
      </Modal>
    </div>
  )
}
