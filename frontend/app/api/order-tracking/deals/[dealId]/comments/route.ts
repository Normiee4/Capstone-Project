import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ dealId: string }> }

// Optional ?stage= filters to one stage.
export async function GET(request: NextRequest, context: RouteContext) {
  const { dealId } = await context.params
  return proxyToLaravel(request, `/order-tracking/deals/${dealId}/comments`)
}
