"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import {
  useCollection,
  useRecord2307,
  useRecordPayment,
} from "@/lib/order-tracking/queries"
import type {
  Collection,
  RecordPaymentPayload,
  StageStatus,
} from "@/lib/order-tracking/types"

interface CollectionContextValue {
  dealId: string
  dealNumber: string
  status: StageStatus
  // null until the deal has an invoice.
  collection: Collection | null | undefined
  isLoading: boolean
  error: ApiError | null
  canAct: boolean
  stagePending: boolean
  recordPayment: (payload: RecordPaymentPayload) => Promise<void>
  recordingPayment: boolean
  record2307: (receivedOn: string) => Promise<void>
  recording2307: boolean
}

const CollectionContext = React.createContext<CollectionContextValue | null>(
  null
)

// Gives CollectionPanel and its modals the deal's collection and its actions.
export function CollectionProvider({
  dealId,
  dealNumber,
  status,
  canAct,
  stagePending,
  children,
}: {
  dealId: string
  dealNumber: string
  status: StageStatus
  canAct: boolean
  stagePending: boolean
  children: React.ReactNode
}) {
  const started = status !== "not_started" && status !== "not_required"
  const query = useCollection(dealId, started)
  const payment = useRecordPayment(dealId)
  const cert = useRecord2307(dealId)

  const value: CollectionContextValue = {
    dealId,
    dealNumber,
    status,
    collection: query.data,
    isLoading: started && query.isPending,
    error: query.error,
    canAct,
    stagePending,
    recordPayment: async (payload) => {
      await payment.mutateAsync(payload)
    },
    recordingPayment: payment.isPending,
    record2307: async (receivedOn) => {
      await cert.mutateAsync(receivedOn)
    },
    recording2307: cert.isPending,
  }

  return (
    <CollectionContext.Provider value={value}>
      {children}
    </CollectionContext.Provider>
  )
}

export function useCollectionContext(): CollectionContextValue {
  const value = React.useContext(CollectionContext)
  if (!value) {
    throw new Error(
      "useCollectionContext must be used inside CollectionProvider"
    )
  }
  return value
}
