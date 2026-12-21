import { NextRequest } from "next/server"
import { proxyToLaravel } from "@/lib/server/laravel-proxy"

// ?as_of=Y-m-d, and ?format=csv for the CSV file.
export async function GET(request: NextRequest) {
  return proxyToLaravel(request, "/order-tracking/reports/unpaid")
}
