// @vitest-environment node
import { describe, expect, it } from "vitest"
import { NextRequest } from "next/server"
import { unstable_doesMiddlewareMatch } from "next/experimental/testing/server"
import nextConfig from "./next.config"
import { config, proxy } from "./proxy"

const APP_PAGES = [
  "/workspace",
  "/order-tracking",
  "/order-tracking/1",
  "/module/5",
  "/pipeline",
  "/registry",
  "/backups",
]

function visit(path: string, signedIn: boolean) {
  const request = new NextRequest(new URL(path, "http://localhost:3000"))
  if (signedIn) request.cookies.set("capstone_session", "1")
  return proxy(request)
}

describe("proxy", () => {
  // FE-AUTH-06 / AUTH-16: no app page opens signed out.
  // The matcher decides whether proxy() runs at all.
  it.each(APP_PAGES)("runs on %s", (url) => {
    expect(unstable_doesMiddlewareMatch({ config, nextConfig, url })).toBe(true)
  })

  it.each(APP_PAGES)("sends a signed-out visit to %s to login", (path) => {
    const response = visit(path, false)

    expect(response.status).toBe(307)
    const location = new URL(response.headers.get("location")!)
    expect(location.pathname).toBe("/login")
    expect(location.searchParams.get("next")).toBe(path)
  })

  it("lets a signed-in visit to an app page through", () => {
    expect(visit("/order-tracking/1", true).headers.get("location")).toBeNull()
  })

  it("keeps the invite page open, since its token is the key", () => {
    expect(visit("/accept-invite", false).headers.get("location")).toBeNull()
  })

  it("sends a signed-in visit to login back to the workspace", () => {
    const location = visit("/login", true).headers.get("location")
    expect(new URL(location!).pathname).toBe("/workspace")
  })
})
