import { NextResponse } from "next/server"
import type { NextRequest } from "next/server"

const SESSION_COOKIE = "capstone_session"
const AUTH_PATHS = ["/login", "/forgot-password", "/reset-password"]

export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl
  const hasSession = request.cookies.get(SESSION_COOKIE)?.value === "1"

  if (pathname.startsWith("/workspace") && !hasSession) {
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
    "/login",
    "/forgot-password",
    "/reset-password",
  ],
}
