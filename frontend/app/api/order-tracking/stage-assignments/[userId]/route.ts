import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ userId: string }> }

// { assigned: boolean } assigns or removes the employee on their department's stage.
export async function PUT(request: NextRequest, context: RouteContext) {
  const { userId } = await context.params
  return proxyToLaravel(request, `/order-tracking/stage-assignments/${userId}`)
}
