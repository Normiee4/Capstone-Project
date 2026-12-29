"use client"

import type { SaleCategory } from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { useLookup } from "@/lib/order-tracking/queries"
import { Banner } from "@/components/ui/workspace-ui"

const SELECT_CLASS =
  "w-full rounded-full border border-transparent bg-muted px-4 py-2 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15 disabled:cursor-not-allowed disabled:opacity-60 [&:is(textarea)]:rounded-2xl"

export interface InvoiceFieldValues {
  paymentModeId: string
  paymentTermId: string
  vatTypeId: string
  saleCategory: SaleCategory
  isGovernment: boolean
}

export function InvoiceFields({
  values,
  onChange,
  busy,
}: {
  values: InvoiceFieldValues
  onChange: (patch: Partial<InvoiceFieldValues>) => void
  busy: boolean
}) {
  const modes = useLookup("payment-modes")
  const terms = useLookup("payment-terms", { kind: "client" })
  const vats = useLookup("vat-types")
  const pending = modes.isPending || terms.isPending || vats.isPending
  const lookupFailed = modes.isError || terms.isError || vats.isError
  const disabled = busy || pending

  return (
    <>
      {lookupFailed ? (
        <Banner
          tone="danger"
          title="Reference data unavailable"
          description="Lookup values could not be loaded. Close this dialog and try again."
        />
      ) : null}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Payment mode *
          </span>
          <select
            autoFocus
            value={values.paymentModeId}
            disabled={disabled}
            onChange={(event) =>
              onChange({ paymentModeId: event.target.value })
            }
            className={cn(SELECT_CLASS, pending && "animate-pulse")}
          >
            <option value="">
              {pending ? "Loading…" : "Select payment mode"}
            </option>
            {modes.data?.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </select>
        </label>

        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Client payment term
          </span>
          <select
            value={values.paymentTermId}
            disabled={disabled}
            onChange={(event) =>
              onChange({ paymentTermId: event.target.value })
            }
            className={cn(SELECT_CLASS, pending && "animate-pulse")}
          >
            <option value="">{pending ? "Loading…" : "None"}</option>
            {terms.data?.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
                {item.days != null ? ` · ${item.days} days` : ""}
              </option>
            ))}
          </select>
        </label>

        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            VAT type *
          </span>
          <select
            value={values.vatTypeId}
            disabled={disabled}
            onChange={(event) => onChange({ vatTypeId: event.target.value })}
            className={cn(SELECT_CLASS, pending && "animate-pulse")}
          >
            <option value="">{pending ? "Loading…" : "Select VAT type"}</option>
            {vats.data?.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </select>
        </label>

        <label className="block space-y-1.5">
          <span className="text-xs font-medium text-foreground-2">
            Sale category *
          </span>
          <select
            value={values.saleCategory}
            disabled={disabled}
            onChange={(event) =>
              onChange({
                saleCategory: event.target.value as SaleCategory,
              })
            }
            className={SELECT_CLASS}
          >
            <option value="products">Products</option>
            <option value="services">Services</option>
          </select>
        </label>

        <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-foreground-2 sm:col-span-2">
          <input
            type="checkbox"
            checked={values.isGovernment}
            disabled={disabled}
            onChange={(event) =>
              onChange({ isGovernment: event.target.checked })
            }
            className="size-4 rounded border-border"
          />
          Government transaction
        </label>
      </div>
    </>
  )
}
