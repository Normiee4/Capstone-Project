import { NextResponse } from "next/server"
import type { NextRequest } from "next/server"

const SESSION_COOKIE = "capstone_session"
const AUTH_PATHS = ["/login", "/forgot-password", "/reset-password"]
// App pages that need a session. /accept-invite stays open: its token is the key.
const APP_PATHS = [
  "/workspace",
  "/order-tracking",
  "/module",
  "/pipeline",
  "/registry",
  "/backups",
]

export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl
  const hasSession = request.cookies.get(SESSION_COOKIE)?.value === "1"

  if (APP_PATHS.some((path) => pathname.startsWith(path)) && !hasSession) {
    const loginUrl = new URL("/login", request.url)
    loginUrl.searchParams.set("next", pathname)
    return NextResponse.redirect(loginUrl)
  }

  if (AUTH_PATHS.some((path) => pathname.startsWith(path)) && hasSession) {
    return NextResponse.redirect(new URL("/workspace", request.url))
  }

  return NextResponse.next()
}

export const config = {
  matcher: [
    "/workspace/:path*",
    "/order-tracking/:path*",
    "/module/:path*",
    "/pipeline/:path*",
    "/registry/:path*",
    "/backups/:path*",
    "/login",
    "/forgot-password",
    "/reset-password",
  ],
}
