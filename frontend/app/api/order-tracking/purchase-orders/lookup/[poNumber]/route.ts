import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ poNumber: string }> }

export async function GET(request: NextRequest, context: RouteContext) {
  const { poNumber } = await context.params
  return proxyToLaravel(
    request,
    `/order-tracking/purchase-orders/lookup/${encodeURIComponent(poNumber)}`
  )
}
