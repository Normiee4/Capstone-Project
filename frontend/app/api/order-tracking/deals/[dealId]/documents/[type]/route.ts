import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ dealId: string; type: string }> }

export async function GET(request: NextRequest, context: RouteContext) {
  const { dealId, type } = await context.params
  return proxyToLaravel(
    request,
    `/order-tracking/deals/${dealId}/documents/${type}`
  )
}
