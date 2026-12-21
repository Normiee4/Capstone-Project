"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import { useCheques, useCreateCheque } from "@/lib/order-tracking/queries"
import type {
  CreateChequePayload,
  PurchaseOrderPreview,
  SupplierCheque,
} from "@/lib/order-tracking/types"

interface ChequesContextValue {
  po: PurchaseOrderPreview
  cheques: SupplierCheque[] // oldest first
  isLoading: boolean
  error: ApiError | null
  // PO total minus the cheques already made, in pesos.
  remaining: number
  canCreate: boolean
  create: (payload: CreateChequePayload) => Promise<void>
  creating: boolean
}

const ChequesContext = React.createContext<ChequesContextValue | null>(null)

const CHEQUEABLE = ["generated", "partially_received", "received"]

// Gives ChequesModal one PO's cheques and the create action.
export function ChequesProvider({
  dealId,
  po,
  canPurchase,
  children,
}: {
  dealId: string
  po: PurchaseOrderPreview
  canPurchase: boolean
  children: React.ReactNode
}) {
  const query = useCheques(po.po_id)
  const mutation = useCreateCheque(dealId, po.po_id)

  const cheques = React.useMemo(() => query.data ?? [], [query.data])
  // Sum in centavos so 0.1 + 0.2 stays exact.
  const remaining = React.useMemo(() => {
    const cents = (value: string) => Math.round(Number(value) * 100)
    const paid = cheques.reduce((sum, cheque) => sum + cents(cheque.amount), 0)
    return Math.max(0, cents(po.total) - paid) / 100
  }, [cheques, po.total])

  const value: ChequesContextValue = {
    po,
    cheques,
    isLoading: query.isPending,
    error: query.error,
    remaining,
    canCreate: canPurchase && CHEQUEABLE.includes(po.status) && remaining > 0,
    create: async (payload) => {
      await mutation.mutateAsync(payload)
    },
    creating: mutation.isPending,
  }

  return (
    <ChequesContext.Provider value={value}>{children}</ChequesContext.Provider>
  )
}

export function useChequesContext(): ChequesContextValue {
  const value = React.useContext(ChequesContext)
  if (!value) {
    throw new Error("useChequesContext must be used inside ChequesProvider")
  }
  return value
}

export function isChequeable(po: PurchaseOrderPreview): boolean {
  return CHEQUEABLE.includes(po.status)
}
