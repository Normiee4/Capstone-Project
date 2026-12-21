"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import { useApproveTechnical, useTechnical } from "@/lib/order-tracking/queries"
import type { TechnicalDetail } from "@/lib/order-tracking/types"

interface TechnicalContextValue {
  dealId: string
  technical: TechnicalDetail | undefined
  isLoading: boolean
  error: ApiError | null
  canApprove: boolean
  stagePending: boolean
  approve: () => Promise<void>
  approving: boolean
  approveError: ApiError | null
}

const TechnicalContext = React.createContext<TechnicalContextValue | null>(null)

// Holds the Technical stage's data and its approve action for the panel below.
export function TechnicalProvider({
  dealId,
  canApprove,
  stagePending,
  enabled = true,
  children,
}: {
  dealId: string
  canApprove: boolean
  stagePending: boolean
  // Skips the request while the deal never routed through Technical.
  enabled?: boolean
  children: React.ReactNode
}) {
  const query = useTechnical(dealId, enabled)
  const mutation = useApproveTechnical(dealId)

  const value: TechnicalContextValue = {
    dealId,
    technical: query.data,
    isLoading: enabled && query.isPending,
    error: query.error,
    canApprove,
    stagePending,
    approve: async () => {
      await mutation.mutateAsync()
    },
    approving: mutation.isPending,
    approveError: mutation.error,
  }

  return (
    <TechnicalContext.Provider value={value}>
      {children}
    </TechnicalContext.Provider>
  )
}

export function useTechnicalContext(): TechnicalContextValue {
  const value = React.useContext(TechnicalContext)
  if (!value) {
    throw new Error("useTechnicalContext must be used inside TechnicalProvider")
  }
  return value
}
