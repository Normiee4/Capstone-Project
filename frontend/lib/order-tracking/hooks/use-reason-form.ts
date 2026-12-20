"use client"

import * as React from "react"
import type { UseMutationResult } from "@tanstack/react-query"
import type { ApiError } from "@/lib/api/client"
import { useWorkspace } from "@/lib/workspace/store"
import type { ReasonPayload } from "@/lib/order-tracking/types"

function reasonErrorMessage(error: ApiError): string {
  if (error.status === 409) {
    return "This deal changed. Accounting must be in progress and not on hold."
  }
  if (error.status === 403) {
    return "You don't have permission to act on Accounting for this deal."
  }
  // 422 bodies are Laravel validation, so apiRequest already picked the message.
  return error.message
}

export function useReasonForm<TData>(
  mutation: UseMutationResult<TData, ApiError, ReasonPayload>,
  successTitle: string,
  onClose: () => void
) {
  const { pushToast } = useWorkspace()
  const [reason, setReason] = React.useState("")
  const [error, setError] = React.useState<string | null>(null)

  const trimmed = reason.trim()
  const canSubmit = trimmed.length > 0 && !mutation.isPending

  function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    setError(null)
    mutation.mutate(
      { reason: trimmed },
      {
        onSuccess: () => {
          pushToast({ tone: "ok", title: successTitle })
          onClose()
        },
        onError: (apiError) => {
          const message = reasonErrorMessage(apiError)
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
    isPending: mutation.isPending,
    trimmed,
    submit,
  }
}
