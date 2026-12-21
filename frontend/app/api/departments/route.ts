import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

// Departments the caller may see: all for a super admin, else their own.
export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/departments")
}
