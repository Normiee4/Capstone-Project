import type { AuthTokenResponse } from "@/lib/types"

const API_BASE_URL = "/api"

const ACCESS_TOKEN_KEY = "capstone.access_token"
const REFRESH_TOKEN_KEY = "capstone.refresh_token"
const SESSION_COOKIE_NAME = "capstone_session"

export class ApiError extends Error {
  status: number
  errors?: Record<string, string[]>
  payload?: unknown

  constructor(
    message: string,
    status: number,
    errors?: Record<string, string[]>,
    payload?: unknown
  ) {
    super(message)
    this.name = "ApiError"
    this.status = status
    this.errors = errors
    this.payload = payload
  }
}

export function getAccessToken(): string | null {
  if (typeof window === "undefined") return null
  return window.localStorage.getItem(ACCESS_TOKEN_KEY)
}

export function getRefreshToken(): string | null {
  if (typeof window === "undefined") return null
  return window.localStorage.getItem(REFRESH_TOKEN_KEY)
}

export function setStoredTokens(accessToken: string, refreshToken: string) {
  if (typeof window === "undefined") return
  window.localStorage.setItem(ACCESS_TOKEN_KEY, accessToken)
  window.localStorage.setItem(REFRESH_TOKEN_KEY, refreshToken)
  document.cookie = `${SESSION_COOKIE_NAME}=1; path=/; max-age=2592000; SameSite=Lax`
}

export function clearStoredTokens() {
  if (typeof window === "undefined") return
  window.localStorage.removeItem(ACCESS_TOKEN_KEY)
  window.localStorage.removeItem(REFRESH_TOKEN_KEY)
  document.cookie = `${SESSION_COOKIE_NAME}=; path=/; max-age=0; SameSite=Lax`
}

let refreshPromise: Promise<string | null> | null = null

export async function refreshAccessToken(): Promise<string | null> {
  if (refreshPromise) return refreshPromise

  const refreshToken = getRefreshToken()
  if (!refreshToken) return null

  refreshPromise = (async () => {
    try {
      const response = await fetch(`${API_BASE_URL}/auth/refresh`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({ refresh_token: refreshToken }),
      })

      if (!response.ok) {
        clearStoredTokens()
        return null
      }

      const data = (await response.json()) as AuthTokenResponse
      setStoredTokens(data.access_token, data.refresh_token)
      return data.access_token
    } catch {
      clearStoredTokens()
      return null
    } finally {
      refreshPromise = null
    }
  })()

  return refreshPromise
}

export interface RequestOptions extends Omit<RequestInit, "body"> {
  body?: unknown
  skipAuth?: boolean
  skipRefresh?: boolean
}

export async function apiRequest<T>(
  path: string,
  options: RequestOptions = {}
): Promise<T> {
  const {
    body,
    headers: customHeaders,
    skipAuth,
    skipRefresh,
    ...rest
  } = options

  const isFormData = typeof FormData !== "undefined" && body instanceof FormData
  const headers = new Headers(customHeaders)
  headers.set("Accept", "application/json")

  if (!isFormData && body !== undefined && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json")
  }

  if (!skipAuth) {
    const token = getAccessToken()
    if (token) {
      headers.set("Authorization", `Bearer ${token}`)
    }
  }

  const normalizedPath = path.startsWith("/") ? path : `/${path}`
  const response = await fetch(`${API_BASE_URL}${normalizedPath}`, {
    ...rest,
    headers,
    body: isFormData
      ? (body as FormData)
      : body !== undefined
        ? JSON.stringify(body)
        : undefined,
  })

  if (
    response.status === 401 &&
    !skipAuth &&
    !skipRefresh &&
    getRefreshToken()
  ) {
    const nextToken = await refreshAccessToken()
    if (nextToken) {
      return apiRequest<T>(path, {
        ...options,
        skipRefresh: true,
      })
    }
  }

  if (response.status === 204) {
    return undefined as T
  }

  const contentType = response.headers.get("content-type") ?? ""
  const payload = contentType.includes("application/json")
    ? await response.json()
    : await response.text()

  if (!response.ok) {
    const errorRecord =
      typeof payload === "object" && payload !== null
        ? (payload as {
            message?: string
            errors?: Record<string, string[]>
          })
        : null

    const firstValidationError = errorRecord?.errors
      ? Object.values(errorRecord.errors).flat()[0]
      : undefined

    throw new ApiError(
      firstValidationError ||
        errorRecord?.message ||
        `Request failed with status ${response.status}.`,
      response.status,
      errorRecord?.errors,
      payload
    )
  }

  return payload as T
}

// For files behind auth (photos, CSV downloads): an <img> or <a> cannot send
// the bearer token, so fetch the bytes and hand back a Blob.
export async function apiBlob(path: string, retried = false): Promise<Blob> {
  const headers = new Headers()
  const token = getAccessToken()
  if (token) headers.set("Authorization", `Bearer ${token}`)

  const normalizedPath = path.startsWith("/") ? path : `/${path}`
  const response = await fetch(`${API_BASE_URL}${normalizedPath}`, { headers })

  if (response.status === 401 && !retried && getRefreshToken()) {
    if (await refreshAccessToken()) return apiBlob(path, true)
  }

  if (!response.ok) {
    const contentType = response.headers.get("content-type") ?? ""
    const payload = contentType.includes("application/json")
      ? ((await response.json()) as { message?: string })
      : null
    throw new ApiError(
      payload?.message || `Request failed with status ${response.status}.`,
      response.status,
      undefined,
      payload
    )
  }

  return response.blob()
}
