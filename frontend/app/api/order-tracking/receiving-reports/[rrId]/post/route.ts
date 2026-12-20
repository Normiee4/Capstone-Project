import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ rrId: string }> }

export async function POST(request: NextRequest, context: RouteContext) {
  const { rrId } = await context.params
  return proxyToLaravel(
    request,
    `/order-tracking/receiving-reports/${rrId}/post`
  )
}
