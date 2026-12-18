import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ backup: string }> }

export async function POST(request: NextRequest, context: RouteContext) {
  const { backup } = await context.params
  return proxyToLaravel(
    request,
    `/backups/${encodeURIComponent(backup)}/restore`
  )
}
