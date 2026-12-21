import { NextRequest, NextResponse } from "next/server"

const LARAVEL_API_URL = (
  process.env.LARAVEL_API_URL ??
  process.env.NEXT_PUBLIC_API_URL ??
  "http://127.0.0.1:8000/api/v1"
).replace(/\/+$/, "")

export async function proxyToLaravel(
  request: NextRequest,
  targetPath: string
): Promise<NextResponse> {
  const normalizedPath = targetPath.startsWith("/")
    ? targetPath
    : `/${targetPath}`
  const search = request.nextUrl.search
  const url = `${LARAVEL_API_URL}${normalizedPath}${search}`

  const headers = new Headers()
  headers.set("Accept", "application/json")

  const auth = request.headers.get("authorization")
  if (auth) {
    headers.set("Authorization", auth)
  }

  const contentType = request.headers.get("content-type")
  let body: BodyInit | undefined

  if (request.method !== "GET" && request.method !== "HEAD") {
    if (contentType?.includes("multipart/form-data")) {
      body = await request.formData()
    } else {
      if (contentType) {
        headers.set("Content-Type", contentType)
      }
      const raw = await request.text()
      if (raw) {
        body = raw
      }
    }
  }

  try {
    const upstream = await fetch(url, {
      method: request.method,
      headers,
      body,
      cache: "no-store",
    })

    if (upstream.status === 204) {
      return new NextResponse(null, { status: 204 })
    }

    const upstreamType = upstream.headers.get("content-type") ?? ""
    if (upstreamType.includes("application/json")) {
      const data = await upstream.json()
      return NextResponse.json(data, { status: upstream.status })
    }

    // Bytes, not text, so photos and CSV downloads arrive intact.
    const responseHeaders = new Headers({
      "Content-Type": upstreamType || "text/plain",
    })
    const disposition = upstream.headers.get("content-disposition")
    if (disposition) responseHeaders.set("Content-Disposition", disposition)
    return new NextResponse(await upstream.arrayBuffer(), {
      status: upstream.status,
      headers: responseHeaders,
    })
  } catch {
    return NextResponse.json(
      { message: "Unable to reach the backend service." },
      { status: 502 }
    )
  }
}
