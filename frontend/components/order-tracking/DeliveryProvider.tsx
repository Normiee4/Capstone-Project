"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import {
  useConfirmDelivery,
  useDeliveryProofPhoto,
  useDeliveryStickers,
  useLookup,
  useScheduleDelivery,
} from "@/lib/order-tracking/queries"
import type {
  DealDetail,
  DeliveryStickers,
  ScheduleDeliveryPayload,
  StageStatus,
} from "@/lib/order-tracking/types"

interface DeliveryContextValue {
  dealId: string
  deal: DealDetail
  status: StageStatus
  // The scheduled delivery, read through its stickers; null before scheduling.
  delivery: DeliveryStickers | null | undefined
  isLoading: boolean
  error: ApiError | null
  delivered: boolean
  // Confirming a COD delivery needs the amount collected.
  isCod: boolean
  canAct: boolean
  stagePending: boolean
  proofPhotoUrl: string | undefined
  proofPhotoError: ApiError | null
  schedule: (payload: ScheduleDeliveryPayload) => Promise<void>
  scheduling: boolean
  confirm: (
    proofPhoto: File,
    codCollectedAmount: string | null
  ) => Promise<void>
  confirming: boolean
}

const DeliveryContext = React.createContext<DeliveryContextValue | null>(null)

// Gives DeliveryPanel and its modals the deal's delivery and its actions.
export function DeliveryProvider({
  dealId,
  deal,
  status,
  canAct,
  stagePending,
  children,
}: {
  dealId: string
  deal: DealDetail
  status: StageStatus
  canAct: boolean
  stagePending: boolean
  children: React.ReactNode
}) {
  const started = status !== "not_started" && status !== "not_required"
  const delivered = status === "ready" || status === "done"

  const stickers = useDeliveryStickers(dealId, started)
  const photo = useDeliveryProofPhoto(dealId, delivered)
  const modes = useLookup("payment-modes")
  const scheduleMutation = useScheduleDelivery(dealId)
  const confirmMutation = useConfirmDelivery(dealId)

  // Free the photo's object URL when it changes or the panel goes away.
  React.useEffect(() => {
    const url = photo.data
    return () => {
      if (url) URL.revokeObjectURL(url)
    }
  }, [photo.data])

  const paymentModeId = deal.sales_invoice?.payment_mode_id
  const paymentMode = modes.data?.find((mode) => mode.id === paymentModeId)
  const isCod = paymentMode?.name.trim().toUpperCase() === "COD"

  const deliveryId = stickers.data?.delivery_id

  const value: DeliveryContextValue = {
    dealId,
    deal,
    status,
    delivery: stickers.data,
    isLoading: started && stickers.isPending,
    error: stickers.error,
    delivered,
    isCod,
    canAct,
    stagePending,
    proofPhotoUrl: photo.data,
    proofPhotoError: photo.error,
    schedule: async (payload) => {
      await scheduleMutation.mutateAsync(payload)
    },
    scheduling: scheduleMutation.isPending,
    confirm: async (proofPhoto, codCollectedAmount) => {
      if (deliveryId === undefined) return
      await confirmMutation.mutateAsync({
        deliveryId,
        proofPhoto,
        codCollectedAmount,
      })
    },
    confirming: confirmMutation.isPending,
  }

  return (
    <DeliveryContext.Provider value={value}>
      {children}
    </DeliveryContext.Provider>
  )
}

export function useDeliveryContext(): DeliveryContextValue {
  const value = React.useContext(DeliveryContext)
  if (!value) {
    throw new Error("useDeliveryContext must be used inside DeliveryProvider")
  }
  return value
}
