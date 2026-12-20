import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ failureId: string }> }

export async function POST(request: NextRequest, context: RouteContext) {
  const { failureId } = await context.params
  return proxyToLaravel(
    request,
    `/order-tracking/import-failures/${failureId}/retry`
  )
}
