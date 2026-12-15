import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ dealId: string }> }

export async function GET(request: NextRequest, context: RouteContext) {
  const { dealId } = await context.params
  return proxyToLaravel(request, `/order-tracking/deals/${dealId}/purchase-orders`)
}

export async function POST(request: NextRequest, context: RouteContext) {
  const { dealId } = await context.params
  return proxyToLaravel(request, `/order-tracking/deals/${dealId}/purchase-orders`)
}
