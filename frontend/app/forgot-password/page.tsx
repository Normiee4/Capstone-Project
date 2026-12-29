"use client"

import * as React from "react"
import Link from "next/link"
import { ArrowLeft, Loader2, Mail } from "lucide-react"
import { AuthAlert, AuthLayout, IconInput } from "@/components/auth/auth-layout"
import { Button } from "@/components/ui/button"
import { Label } from "@/components/ui/label"
import { authApi } from "@/lib/api/auth"
import { ApiError } from "@/lib/api/client"
import { useWorkspace } from "@/lib/workspace/store"

export default function ForgotPasswordPage() {
  const { pushToast } = useWorkspace()
  const [email, setEmail] = React.useState("")
  const [error, setError] = React.useState<string | null>(null)
  const [successMessage, setSuccessMessage] = React.useState<string | null>(
    null
  )
  const [submitting, setSubmitting] = React.useState(false)

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    setSuccessMessage(null)
    setSubmitting(true)
    try {
      const response = await authApi.requestPasswordReset(email.trim())
      setSuccessMessage(response.message)
      pushToast({
        tone: "ok",
        title: "Reset request sent",
        detail: response.message,
      })
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Unable to send password reset request."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't send reset request",
        detail: message,
      })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthLayout
      title="Forgot password"
      description="Enter your work email to request a password reset."
    >
      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        {error ? <AuthAlert tone="error">{error}</AuthAlert> : null}
        {successMessage ? (
          <AuthAlert tone="success">{successMessage}</AuthAlert>
        ) : null}
        <div className="grid gap-2">
          <Label htmlFor="reset-email">Work email</Label>
          <IconInput
            id="reset-email"
            icon={Mail}
            type="email"
            autoComplete="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="name@ifixz.com"
          />
        </div>
        <Button
          type="submit"
          size="lg"
          className="mt-2 w-full"
          disabled={submitting}
        >
          {submitting ? (
            <>
              <Loader2 className="animate-spin" />
              Sending request
            </>
          ) : (
            "Request password reset"
          )}
        </Button>
        <Link
          href="/login"
          className="inline-flex min-h-11 items-center justify-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
        >
          <ArrowLeft className="size-4" />
          Back to sign in
        </Link>
      </form>
    </AuthLayout>
  )
}
