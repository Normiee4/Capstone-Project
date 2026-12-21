import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

// Comments that mention the caller, newest first, 15 per page.
export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/mentions")
}
