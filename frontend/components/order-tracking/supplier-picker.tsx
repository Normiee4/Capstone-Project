"use client"

import * as React from "react"
import { Banner, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useDebouncedValue } from "@/lib/order-tracking/hooks/use-debounced-value"
import {
  useCreateSupplier,
  useLookup,
  useSupplierSearch,
} from "@/lib/order-tracking/queries"
import type { Supplier } from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"
import { FIELD_CLASS, SearchPicker } from "./search-picker"

export function SupplierPicker({
  supplier,
  onChange,
  disabled,
}: {
  supplier: Supplier | null
  onChange: (supplier: Supplier | null) => void
  disabled: boolean
}) {
  const [query, setQuery] = React.useState("")
  const [open, setOpen] = React.useState(false)
  const [creating, setCreating] = React.useState(false)
  const search = useSupplierSearch(useDebouncedValue(query.trim(), 250), open)

  if (creating) {
    return (
      <NewSupplier
        initialName={query.trim()}
        onCancel={() => setCreating(false)}
        onCreated={(created) => {
          setCreating(false)
          onChange(created)
        }}
      />
    )
  }

  return (
    <SearchPicker
      label="Supplier"
      placeholder="Search by name or code"
      selected={
        supplier && {
          id: supplier.supplier_id,
          code: supplier.supplier_code,
          name: supplier.name,
        }
      }
      options={(search.data ?? []).map((item) => ({
        id: item.supplier_id,
        code: item.supplier_code,
        name: item.name,
      }))}
      isLoading={search.isFetching}
      isError={search.isError}
      query={query}
      onQueryChange={setQuery}
      open={open}
      onOpenChange={setOpen}
      onSelect={(id) => {
        setOpen(false)
        onChange(search.data?.find((item) => item.supplier_id === id) ?? null)
      }}
      onClear={() => onChange(null)}
      createLabel="Add a new supplier"
      onCreate={() => setCreating(true)}
      disabled={disabled}
    />
  )
}

const TEXT_FIELDS = [
  { key: "contact_person_1", label: "Contact person", maxLength: 255 },
  { key: "mobile", label: "Mobile", maxLength: 50 },
  { key: "email", label: "Email", maxLength: 255 },
  { key: "tin", label: "TIN", maxLength: 50 },
  { key: "address_1", label: "Address", maxLength: 255 },
] as const

type TextKey = (typeof TEXT_FIELDS)[number]["key"]

// Not a <form>: it sits inside the PO form, and HTML does not allow nesting.
function NewSupplier({
  initialName,
  onCancel,
  onCreated,
}: {
  initialName: string
  onCancel: () => void
  onCreated: (supplier: Supplier) => void
}) {
  const create = useCreateSupplier()
  const { pushToast } = useWorkspace()
  const terms = useLookup("payment-terms", { kind: "supplier" })
  const [name, setName] = React.useState(initialName)
  const [text, setText] = React.useState<Record<TextKey, string>>({
    contact_person_1: "",
    mobile: "",
    email: "",
    tin: "",
    address_1: "",
  })
  const [termId, setTermId] = React.useState("")
  const [ewt, setEwt] = React.useState(false)
  const failure = create.error ? checkFailure(create.error) : null

  function save() {
    if (!name.trim() || create.isPending) return
    create.mutate(
      {
        name: name.trim(),
        contact_person_1: text.contact_person_1.trim() || null,
        mobile: text.mobile.trim() || null,
        email: text.email.trim() || null,
        tin: text.tin.trim() || null,
        address_1: text.address_1.trim() || null,
        default_payment_term_id: termId ? Number(termId) : null,
        default_ewt: ewt,
      },
      {
        onSuccess: (created) => {
          pushToast({
            tone: "ok",
            title: "Supplier added",
            detail: created.name,
          })
          onCreated(created)
        },
        onError: (error) => {
          const nextFailure = checkFailure(error)
          pushToast({
            tone: "danger",
            title: nextFailure.title,
            detail: nextFailure.description,
          })
        },
      }
    )
  }

  return (
    <div
      role="group"
      aria-label="New supplier"
      className="space-y-4 rounded-xl border border-border-soft bg-background/40 p-4"
      onKeyDown={(event) => {
        if (event.key === "Enter" && event.target instanceof HTMLInputElement) {
          event.preventDefault()
          save()
        }
      }}
    >
      <p className="text-sm font-semibold text-foreground">New supplier</p>
      {failure ? (
        <Banner
          tone="danger"
          title={failure.title}
          description={failure.description}
        />
      ) : null}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">Name *</span>
          <input
            autoFocus
            value={name}
            maxLength={255}
            disabled={create.isPending}
            onChange={(event) => setName(event.target.value)}
            className={FIELD_CLASS}
          />
        </label>
        {TEXT_FIELDS.map((field) => (
          <label key={field.key} className="block space-y-1.5">
            <span className="text-xs font-medium text-foreground-2">
              {field.label}
            </span>
            <input
              value={text[field.key]}
              maxLength={field.maxLength}
              disabled={create.isPending}
              onChange={(event) =>
                setText((current) => ({
                  ...current,
                  [field.key]: event.target.value,
                }))
              }
              className={FIELD_CLASS}
            />
          </label>
        ))}
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Usual payment term
          </span>
          <select
            value={termId}
            disabled={create.isPending || terms.isPending}
            onChange={(event) => setTermId(event.target.value)}
            className={FIELD_CLASS}
          >
            <option value="">{terms.isPending ? "Loading…" : "None"}</option>
            {terms.data?.map((term) => (
              <option key={term.id} value={term.id}>
                {term.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex cursor-pointer items-center gap-2 self-end py-2 text-xs font-medium text-foreground-2">
          <input
            type="checkbox"
            checked={ewt}
            disabled={create.isPending}
            onChange={(event) => setEwt(event.target.checked)}
            className="size-4 rounded border-border"
          />
          Usually has EWT
        </label>
      </div>
      <div className="flex flex-wrap justify-end gap-2">
        <PillButton
          type="button"
          variant="ghost"
          size="sm"
          disabled={create.isPending}
          onClick={onCancel}
        >
          Back to search
        </PillButton>
        <PillButton
          type="button"
          variant="secondary"
          size="sm"
          disabled={!name.trim() || create.isPending}
          onClick={save}
        >
          {create.isPending ? "Saving…" : "Save supplier"}
        </PillButton>
      </div>
    </div>
  )
}
