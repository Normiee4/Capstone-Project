import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ deliveryId: string }> }

// multipart/form-data: proof_photo, and cod_collected_amount for COD.
export async function POST(request: NextRequest, context: RouteContext) {
  const { deliveryId } = await context.params
  return proxyToLaravel(
    request,
    `/order-tracking/deliveries/${deliveryId}/confirm`
  )
}
