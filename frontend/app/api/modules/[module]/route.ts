import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ module: string }> }

export async function GET(request: NextRequest, context: RouteContext) {
  const { module } = await context.params
  return proxyToLaravel(request, `/modules/${module}`)
}

export async function PUT(request: NextRequest, context: RouteContext) {
  const { module } = await context.params
  return proxyToLaravel(request, `/modules/${module}`)
}

export async function DELETE(request: NextRequest, context: RouteContext) {
  const { module } = await context.params
  return proxyToLaravel(request, `/modules/${module}`)
}
