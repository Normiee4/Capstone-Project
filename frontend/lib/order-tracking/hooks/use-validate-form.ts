"use client"

import * as React from "react"
import { useLookup, useValidateDeal } from "@/lib/order-tracking/queries"
import { useWorkspace } from "@/lib/workspace/store"
import {
  toFailure,
  valuesFromReview,
  type ValidateValues,
} from "@/components/order-tracking/validate-fields"
import type {
  AccountingReview,
  ValidatePayload,
  ValidateResponse,
} from "@/lib/order-tracking/types"

export function useValidateForm(
  dealId: string,
  initial: AccountingReview | null
) {
  const validate = useValidateDeal(dealId)
  const { pushToast } = useWorkspace()
  // Shared with ValidateFields through the query cache — no extra requests.
  const modes = useLookup("payment-modes")
  const terms = useLookup("payment-terms", { kind: "client" })
  const vats = useLookup("vat-types")
  const lookupsPending = modes.isPending || terms.isPending || vats.isPending

  const [values, setValuesState] = React.useState<ValidateValues>(() =>
    valuesFromReview(initial)
  )
  const [failure, setFailure] = React.useState<{
    title: string
    description: string
  } | null>(null)
  const [result, setResult] = React.useState<ValidateResponse | null>(null)

  const canSubmit =
    Boolean(values.paymentModeId && values.vatTypeId) &&
    !validate.isPending &&
    !lookupsPending

  function setValues(patch: Partial<ValidateValues>) {
    setValuesState((current) => ({ ...current, ...patch }))
  }

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    const payload: ValidatePayload = {
      payment_mode_id: Number(values.paymentModeId),
      payment_term_id: values.paymentTermId
        ? Number(values.paymentTermId)
        : null,
      vat_type_id: Number(values.vatTypeId),
      sale_category: values.saleCategory,
      is_government: values.isGovernment,
    }
    setFailure(null)
    validate.mutate(payload, {
      onSuccess: (response) => {
        setResult(response)
        pushToast({ tone: "ok", title: "Deal validated" })
      },
      onError: (error) => {
        const nextFailure = toFailure(error)
        setFailure(nextFailure)
        pushToast({
          tone: "danger",
          title: nextFailure.title,
          detail: nextFailure.description,
        })
      },
    })
  }

  return {
    values,
    setValues,
    failure,
    result,
    canSubmit,
    isPending: validate.isPending,
    lookupsPending,
    submit,
    toFailure,
  }
}
