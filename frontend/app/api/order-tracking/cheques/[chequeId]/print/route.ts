import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

type RouteContext = { params: Promise<{ chequeId: string }> }

// The cheque plus amount_in_words, for printing on the cheque form.
export async function GET(request: NextRequest, context: RouteContext) {
  const { chequeId } = await context.params
  return proxyToLaravel(request, `/order-tracking/cheques/${chequeId}/print`)
}
