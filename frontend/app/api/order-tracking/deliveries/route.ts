import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

// The day's delivery board; ?format=csv returns the CSV file.
export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/deliveries")
}
