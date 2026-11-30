import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ module: string; record: string }> }

export async function PATCH(request: NextRequest, context: RouteContext) {
  const { module, record } = await context.params
  return proxyToLaravel(
    request,
    `/modules/${module}/records/${record}/archive`
  )
}
