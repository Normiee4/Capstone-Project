import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

// The employees of the caller's department and whether each works on its
// stage. A super admin passes ?department_id=.
export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/stage-assignments")
}
