import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ type: string }> }

export async function GET(request: NextRequest, context: RouteContext) {
  const { type } = await context.params
  return proxyToLaravel(request, `/order-tracking/lookups/${type}`)
}
