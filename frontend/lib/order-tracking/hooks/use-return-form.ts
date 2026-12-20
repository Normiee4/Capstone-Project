"use client"

import * as React from "react"
import { ApiError } from "@/lib/api/client"
import { useReturnDeal } from "@/lib/order-tracking/queries"
import { useWorkspace } from "@/lib/workspace/store"

function returnErrorMessage(error: ApiError): string {
  if (error.status === 409) {
    return "Accounting must be In progress to return this deal."
  }
  if (error.status === 403) {
    return "You don't have permission to act on Accounting for this deal."
  }
  // 422 bodies are Laravel validation — apiRequest already picked the message.
  return error.message
}

export function useReturnForm(dealId: string, onClose: () => void) {
  const returnDeal = useReturnDeal(dealId)
  const { pushToast } = useWorkspace()
  const [reason, setReason] = React.useState("")
  const [error, setError] = React.useState<string | null>(null)

  const trimmed = reason.trim()
  const canSubmit = trimmed.length > 0 && !returnDeal.isPending

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    setError(null)
    returnDeal.mutate(
      { reason: trimmed },
      {
        onSuccess: () => {
          pushToast({ tone: "ok", title: "Deal returned" })
          onClose()
        },
        onError: (apiError) => {
          const message = returnErrorMessage(apiError)
          setError(message)
          pushToast({
            tone: "danger",
            title: "Couldn't return deal",
            detail: message,
          })
        },
      }
    )
  }

  return {
    reason,
    setReason,
    error,
    canSubmit,
    isPending: returnDeal.isPending,
    trimmed,
    submit,
  }
}
