import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/products")
}

export async function POST(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/products")
}
