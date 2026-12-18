import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

export async function PUT(request: NextRequest) {
  return proxyToLaravel(request, "/backups/settings")
}
