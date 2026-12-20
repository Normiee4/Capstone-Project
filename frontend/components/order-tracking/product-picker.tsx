"use client"

import * as React from "react"
import { Banner, PillButton } from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useDebouncedValue } from "@/lib/order-tracking/hooks/use-debounced-value"
import {
  useCreateProduct,
  useLookup,
  useProductSearch,
} from "@/lib/order-tracking/queries"
import type { Product } from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"
import { FIELD_CLASS, SearchPicker } from "./search-picker"

export function ProductPicker({
  itemName,
  supplierId,
  product,
  onChange,
  disabled,
}: {
  itemName: string
  supplierId: number | null
  product: Pick<Product, "product_id" | "item_code" | "description"> | null
  onChange: (product: Product | null, warning?: string) => void
  disabled: boolean
}) {
  const [query, setQuery] = React.useState("")
  const [open, setOpen] = React.useState(false)
  const [creating, setCreating] = React.useState(false)
  const search = useProductSearch(
    useDebouncedValue(query.trim(), 250),
    supplierId,
    open
  )

  if (creating) {
    return (
      <NewProduct
        initialDescription={itemName}
        onCancel={() => setCreating(false)}
        onCreated={(created, warning) => {
          setCreating(false)
          onChange(created, warning)
        }}
      />
    )
  }

  return (
    <SearchPicker
      label={`Catalog product for ${itemName}`}
      placeholder="Search by item code or description"
      selected={
        product && {
          id: product.product_id,
          code: product.item_code,
          name: product.description,
        }
      }
      options={(search.data ?? []).map((item) => ({
        id: item.product_id,
        code: item.item_code,
        name: item.description,
        note:
          item.quantity_available > 0
            ? `${item.quantity_available} available in stock`
            : undefined,
      }))}
      isLoading={search.isFetching}
      isError={search.isError}
      query={query}
      onQueryChange={setQuery}
      open={open}
      onOpenChange={setOpen}
      onSelect={(id) => {
        setOpen(false)
        onChange(search.data?.find((item) => item.product_id === id) ?? null)
      }}
      onClear={() => onChange(null)}
      createLabel="Add a new product"
      onCreate={() => setCreating(true)}
      disabled={disabled}
    />
  )
}

// Not a <form>: it sits inside the PO form, and HTML does not allow nesting.
function NewProduct({
  initialDescription,
  onCancel,
  onCreated,
}: {
  initialDescription: string
  onCancel: () => void
  onCreated: (product: Product, warning?: string) => void
}) {
  const create = useCreateProduct()
  const { pushToast } = useWorkspace()
  const brands = useLookup("brands")
  const categories = useLookup("categories")
  const [brandId, setBrandId] = React.useState("")
  const [categoryId, setCategoryId] = React.useState("")
  const [description, setDescription] = React.useState(initialDescription)
  const [serialized, setSerialized] = React.useState(false)

  const pending = brands.isPending || categories.isPending
  const lookupFailed = brands.isError || categories.isError
  const noCodes = brands.data?.length === 0 || categories.data?.length === 0
  const failure = create.error ? checkFailure(create.error) : null
  const canSave =
    brandId !== "" &&
    categoryId !== "" &&
    description.trim() !== "" &&
    !create.isPending

  function save() {
    if (!canSave) return
    create.mutate(
      {
        brand_id: Number(brandId),
        category_id: Number(categoryId),
        description: description.trim(),
        is_serialized: serialized,
      },
      {
        onSuccess: ({ product, warnings }) => {
          pushToast({
            tone: warnings[0] ? "warn" : "ok",
            title: "Product added",
            detail: warnings[0]?.message ?? product.description,
          })
          onCreated(product, warnings[0]?.message)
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
      aria-label="New product"
      className="space-y-4 rounded-xl border border-border-soft bg-background/40 p-4"
      onKeyDown={(event) => {
        if (event.key === "Enter" && event.target instanceof HTMLInputElement) {
          event.preventDefault()
          save()
        }
      }}
    >
      <p className="text-sm font-semibold text-foreground">New product</p>
      {failure ? (
        <Banner
          tone="danger"
          title={failure.title}
          description={failure.description}
        />
      ) : null}
      {lookupFailed ? (
        <Banner
          tone="danger"
          title="Brands and categories unavailable"
          description="The lists could not load. Go back to search and try again."
        />
      ) : noCodes ? (
        <Banner
          tone="warn"
          title="No brand or category codes yet"
          description="Products need a brand code and a category code. Ask an administrator to load them first."
        />
      ) : null}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">Brand *</span>
          <select
            autoFocus
            value={brandId}
            disabled={pending || create.isPending}
            onChange={(event) => setBrandId(event.target.value)}
            className={FIELD_CLASS}
          >
            <option value="">{pending ? "Loading…" : "Select brand"}</option>
            {brands.data?.map((brand) => (
              <option key={brand.id} value={brand.id}>
                {brand.name} ({brand.code})
              </option>
            ))}
          </select>
        </label>
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Category *
          </span>
          <select
            value={categoryId}
            disabled={pending || create.isPending}
            onChange={(event) => setCategoryId(event.target.value)}
            className={FIELD_CLASS}
          >
            <option value="">{pending ? "Loading…" : "Select category"}</option>
            {categories.data?.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name} ({category.code})
              </option>
            ))}
          </select>
        </label>
        <label className="block space-y-1.5 sm:col-span-2">
          <span className="text-xs font-medium text-foreground-2">
            Description *
          </span>
          <input
            value={description}
            maxLength={255}
            disabled={create.isPending}
            onChange={(event) => setDescription(event.target.value)}
            className={FIELD_CLASS}
          />
        </label>
        <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-foreground-2 sm:col-span-2">
          <input
            type="checkbox"
            checked={serialized}
            disabled={create.isPending}
            onChange={(event) => setSerialized(event.target.checked)}
            className="size-4 rounded border-border"
          />
          Each unit has a serial number
        </label>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-[11px] text-muted-foreground">
          The item code is generated when you save.
        </p>
        <div className="flex flex-wrap gap-2">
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
            disabled={!canSave}
            onClick={save}
          >
            {create.isPending ? "Saving…" : "Save product"}
          </PillButton>
        </div>
      </div>
    </div>
  )
}
