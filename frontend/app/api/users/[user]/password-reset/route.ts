import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ user: string }> }

export async function POST(request: NextRequest, context: RouteContext) {
  const { user } = await context.params
  return proxyToLaravel(request, `/users/${user}/password-reset`)
}
