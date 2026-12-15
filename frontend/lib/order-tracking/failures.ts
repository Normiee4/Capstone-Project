import type { ApiError } from "@/lib/api/client"
import type { CheckFailure } from "@/lib/order-tracking/types"

// Maps purchasing/inventory API errors to banner copy. 422 carries a CoR
// check ({ check_name, reason }); Laravel structural 422s carry message/errors.
export function checkFailure(error: ApiError): {
  title: string
  description: string
} {
  if (error.status === 422) {
    const payload =
      error.payload && typeof error.payload === "object"
        ? (error.payload as Partial<CheckFailure>)
        : null
    if (payload?.check_name) {
      return {
        title: `Check failed · ${payload.check_name}`,
        description: payload.reason ?? error.message,
      }
    }
    return { title: "Check the form", description: error.message }
  }
  if (error.status === 403) {
    return {
      title: "No permission",
      description:
        "You don't have permission to act on this stage for this deal.",
    }
  }
  if (error.status === 401) {
    return { title: "Session expired", description: "Sign in again to continue." }
  }
  return { title: "Request failed", description: error.message }
}
