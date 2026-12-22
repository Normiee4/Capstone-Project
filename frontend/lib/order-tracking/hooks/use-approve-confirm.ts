"use client"

import * as React from "react"
import { ApiError } from "@/lib/api/client"
import { useApproveDeal } from "@/lib/order-tracking/queries"
import { useWorkspace } from "@/lib/workspace/store"

function approveErrorMessage(error: ApiError): string {
  if (error.status === 422) return "Validate the deal before approving."
  if (error.status === 409) {
    return "This deal has already been approved or is on hold."
  }
  if (error.status === 403) {
    return "You don't have permission to act on Accounting for this deal."
  }
  return error.message
}

export function useApproveConfirm(dealId: string, onClose: () => void) {
  const approve = useApproveDeal(dealId)
  const { pushToast } = useWorkspace()
  const [serviceOnly, setServiceOnly] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)

  function confirm() {
    setError(null)
    approve.mutate(
      { service_only: serviceOnly },
      {
        onSuccess: () => {
          pushToast({
            tone: "ok",
            // Approving makes Accounting ready; the move to the next stage is a separate step.
            title: "Deal approved",
            detail: `Move it on to ${serviceOnly ? "Invoicing" : "Purchasing"} when you are ready.`,
          })
          onClose()
        },
        onError: (apiError) => {
          const message = approveErrorMessage(apiError)
          setError(message)
          pushToast({
            tone: "danger",
            title: "Couldn't approve deal",
            detail: message,
          })
        },
      }
    )
  }

  return {
    error,
    isPending: approve.isPending,
    serviceOnly,
    setServiceOnly,
    confirm,
  }
}
