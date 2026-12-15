import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ poId: string }> }

export async function POST(request: NextRequest, context: RouteContext) {
  const { poId } = await context.params
  return proxyToLaravel(request, `/order-tracking/purchase-orders/${poId}/generate`)
}
