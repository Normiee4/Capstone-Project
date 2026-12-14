"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import type { ValidateFailure } from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { useLookup } from "@/lib/order-tracking/queries"
import { Banner } from "@/components/ui/workspace-ui"

const SELECT_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

export interface ValidateValues {
  paymentModeId: string
  paymentTermId: string
  vatTypeId: string
  saleCategory: "products" | "services"
  isGovernment: boolean
}

export const EMPTY_VALIDATE_VALUES: ValidateValues = {
  paymentModeId: "",
  paymentTermId: "",
  vatTypeId: "",
  saleCategory: "products",
  isGovernment: false,
}

export function valuesFromReview(
  review: {
    payment_mode_id: number
    payment_term_id: number | null
    vat_type_id: number
    sale_category: "products" | "services"
    is_government: boolean
  } | null
): ValidateValues {
  if (!review) return EMPTY_VALIDATE_VALUES
  return {
    paymentModeId: String(review.payment_mode_id),
    paymentTermId:
      review.payment_term_id == null ? "" : String(review.payment_term_id),
    vatTypeId: String(review.vat_type_id),
    saleCategory: review.sale_category,
    isGovernment: review.is_government,
  }
}

export function ValidateFields({
  values,
  onChange,
  busy,
}: {
  values: ValidateValues
  onChange: (patch: Partial<ValidateValues>) => void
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
                saleCategory: event.target.value as "products" | "services",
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

export function toFailure(error: ApiError): {
  title: string
  description: string
} {
  if (error.status === 422) {
    const payload =
      error.payload && typeof error.payload === "object"
        ? (error.payload as Partial<ValidateFailure>)
        : null
    return {
      title: `Check failed · ${payload?.check_name ?? "Validation"}`,
      description: payload?.reason ?? error.message,
    }
  }
  if (error.status === 409) {
    return {
      title: "Already approved",
      description: "This deal has already been approved.",
    }
  }
  if (error.status === 403) {
    return {
      title: "No permission",
      description:
        "You don't have permission to act on Accounting for this deal.",
    }
  }
  return { title: "Validation failed", description: error.message }
}
