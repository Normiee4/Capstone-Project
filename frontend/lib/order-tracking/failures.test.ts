import { describe, expect, it } from "vitest"
import { ApiError } from "@/lib/api/client"
import { checkFailure } from "./failures"

describe("checkFailure", () => {
  it("names the failed chain check from a 422 payload", () => {
    const error = new ApiError("Invalid", 422, undefined, {
      check_name: "ItemQuantity",
      reason: "Quantity must be at least 1.",
    })

    expect(checkFailure(error)).toEqual({
      title: "Check failed · ItemQuantity",
      description: "Quantity must be at least 1.",
    })
  })

  it("treats a 422 without a check as a form error", () => {
    expect(checkFailure(new ApiError("The name is required.", 422))).toEqual({
      title: "Check the form",
      description: "The name is required.",
    })
  })

  it("explains 401, 403 and other failures", () => {
    expect(checkFailure(new ApiError("x", 401)).title).toBe("Session expired")
    expect(checkFailure(new ApiError("x", 403)).title).toBe("No permission")
    expect(checkFailure(new ApiError("Server error", 500))).toEqual({
      title: "Request failed",
      description: "Server error",
    })
  })
})
