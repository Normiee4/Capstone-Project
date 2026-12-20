"use client"

import * as React from "react"
import { Button } from "@/components/ui/button"
import { Dialog } from "@/components/ui/dialog"
import { itemLines } from "@/lib/module-items"
import type { ModuleField, ModuleFieldType, ModuleRecord } from "@/lib/types"
import { dateFull } from "@/lib/workspace/format"

const ACRONYMS = new Set(["id", "po", "si", "dr", "vat", "tin", "url"])

/** "supplier_po_number" becomes "Supplier PO number". Names typed with capitals stay as typed. */
function fieldLabel(name: string): string {
  if (/[A-Z]/.test(name)) return name.replaceAll("_", " ")
  const words = name
    .split(/[_\s]+/)
    .filter(Boolean)
    .map((word) => (ACRONYMS.has(word) ? word.toUpperCase() : word))
    .join(" ")
  return words.charAt(0).toUpperCase() + words.slice(1)
}

function isEmpty(value: unknown): boolean {
  return (
    value === null ||
    value === undefined ||
    (typeof value === "string" && value.trim() === "") ||
    (Array.isArray(value) && value.length === 0)
  )
}

function fieldText(value: unknown, type?: ModuleFieldType): string {
  if (typeof value === "boolean") return value ? "Yes" : "No"
  const lines = itemLines(value)
  if (lines) return lines.join("; ")
  if (Array.isArray(value)) return value.map((v) => fieldText(v)).join(", ")
  if (typeof value === "object") return JSON.stringify(value)
  if (type === "amount" && Number.isFinite(Number(value))) {
    return Number(value).toLocaleString("en-PH", {
      style: "currency",
      currency: "PHP",
    })
  }
  if (type === "date") return dateFull(String(value))
  return String(value)
}

function FieldValue({
  name,
  value,
  type,
}: {
  name: string
  value: unknown
  type?: ModuleFieldType
}) {
  const text = fieldText(value, type)
  // A field of type text holds the same list joined with "; ".
  const lines =
    itemLines(value) ??
    (name === "items" && text.includes("; ") ? text.split("; ") : null)

  if (/^https?:\/\/\S+$/.test(text)) {
    return (
      <a
        href={text}
        target="_blank"
        rel="noreferrer"
        className="underline underline-offset-4 hover:no-underline"
      >
        {text}
      </a>
    )
  }
  if (lines) {
    return (
      <ul className="space-y-1">
        {lines.map((item, index) => (
          <li key={index}>{item}</li>
        ))}
      </ul>
    )
  }
  return <span className="whitespace-pre-line">{text}</span>
}

export function RecordDetails({
  record,
  fields,
}: {
  record: ModuleRecord
  fields: ModuleField[]
}) {
  const [open, setOpen] = React.useState(false)
  const types = new Map(fields.map((f) => [f.field_name, f.field_type]))
  const entries = Object.entries(record.payload)
  const filled = entries.filter(([, value]) => !isEmpty(value))
  const empty = entries.filter(([, value]) => isEmpty(value))
  const title = record.aggregate_key ?? `Record #${record.record_id}`
  const preview = filled
    .filter(([name, value]) => name !== "id" && value !== record.aggregate_key)
    .slice(0, 2)

  return (
    <div className="flex items-center justify-between gap-4">
      <dl className="min-w-0 space-y-0.5 text-xs">
        {preview.map(([name, value]) => (
          <div key={name} className="flex gap-1.5">
            <dt className="shrink-0 text-muted-foreground">
              {fieldLabel(name)}:
            </dt>
            <dd className="truncate text-foreground">
              {fieldText(value, types.get(name))}
            </dd>
          </div>
        ))}
      </dl>
      <Button
        type="button"
        variant="outline"
        size="xs"
        className="shrink-0"
        aria-haspopup="dialog"
        aria-label={`View details of ${title}`}
        onClick={() => setOpen(true)}
      >
        View details
      </Button>

      <Dialog
        open={open}
        onOpenChange={setOpen}
        title={title}
        description={
          record.updated_at
            ? `Last updated ${dateFull(record.updated_at)}`
            : undefined
        }
      >
        {filled.length > 0 ? (
          <dl className="divide-y divide-border text-sm">
            {filled.map(([name, value]) => (
              <div
                key={name}
                className="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[12rem_1fr] sm:gap-4"
              >
                <dt className="text-muted-foreground">{fieldLabel(name)}</dt>
                <dd className="min-w-0 wrap-anywhere text-foreground">
                  <FieldValue
                    name={name}
                    value={value}
                    type={types.get(name)}
                  />
                </dd>
              </div>
            ))}
          </dl>
        ) : (
          <p className="text-sm text-muted-foreground">
            This record has no details yet.
          </p>
        )}
        {empty.length > 0 ? (
          <div className="mt-5 rounded-md bg-muted/50 px-4 py-3 text-sm">
            <p className="font-medium">Not filled in ({empty.length})</p>
            <p className="mt-1 leading-relaxed text-muted-foreground">
              {empty.map(([name]) => fieldLabel(name)).join(", ")}
            </p>
          </div>
        ) : null}
      </Dialog>
    </div>
  )
}
