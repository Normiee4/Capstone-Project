"use client"

import * as React from "react"
import Link from "next/link"
import { useRouter, useSearchParams } from "next/navigation"
import { ArrowLeft, Eye, EyeOff, Loader2, Lock, Mail } from "lucide-react"
import { AuthAlert, AuthLayout, IconInput } from "@/components/auth/auth-layout"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { authApi } from "@/lib/api/auth"
import { ApiError } from "@/lib/api/client"
import { useWorkspace } from "@/lib/workspace/store"

function ResetPasswordContent() {
  const router = useRouter()
  const searchParams = useSearchParams()
  const { pushToast } = useWorkspace()

  const [email, setEmail] = React.useState(searchParams.get("email") ?? "")
  const [token, setToken] = React.useState(searchParams.get("token") ?? "")
  const [password, setPassword] = React.useState("")
  const [confirmPassword, setConfirmPassword] = React.useState("")
  const [showPassword, setShowPassword] = React.useState(false)
  const [showConfirm, setShowConfirm] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)
  const [successMessage, setSuccessMessage] = React.useState<string | null>(
    null
  )
  const [submitting, setSubmitting] = React.useState(false)
  const redirectTimerRef = React.useRef<ReturnType<typeof setTimeout> | null>(
    null
  )

  React.useEffect(() => {
    return () => {
      if (redirectTimerRef.current) {
        clearTimeout(redirectTimerRef.current)
      }
    }
  }, [])

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    setSuccessMessage(null)

    if (password !== confirmPassword) {
      setError("Passwords do not match.")
      pushToast({ tone: "warn", title: "Passwords do not match" })
      return
    }

    setSubmitting(true)
    try {
      const response = await authApi.resetPassword({
        token: token.trim(),
        email: email.trim(),
        password,
        password_confirmation: confirmPassword,
      })
      setSuccessMessage(response.message)
      pushToast({
        tone: "ok",
        title: "Password updated",
        detail: response.message,
      })
      redirectTimerRef.current = setTimeout(() => {
        router.push("/login")
      }, 1400)
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Unable to reset password."
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't reset password",
        detail: message,
      })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthLayout
      title="Set a new password"
      description="Choose a strong password for your iFixz work account."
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
        <div className="grid gap-2">
          <Label htmlFor="reset-token">Reset token</Label>
          <Input
            id="reset-token"
            type="text"
            required
            value={token}
            onChange={(e) => setToken(e.target.value)}
            placeholder="Paste reset token"
            className="h-11 font-mono"
          />
        </div>
        <div className="grid gap-2">
          <Label htmlFor="new-password">New password</Label>
          <IconInput
            id="new-password"
            icon={Lock}
            type={showPassword ? "text" : "password"}
            autoComplete="new-password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="Enter new password"
            trailing={
              <button
                type="button"
                onClick={() => setShowPassword((v) => !v)}
                aria-label={showPassword ? "Hide password" : "Show password"}
                className="grid size-10 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
              >
                {showPassword ? (
                  <EyeOff className="size-4" />
                ) : (
                  <Eye className="size-4" />
                )}
              </button>
            }
          />
        </div>
        <div className="grid gap-2">
          <Label htmlFor="confirm-password">Confirm password</Label>
          <IconInput
            id="confirm-password"
            icon={Lock}
            type={showConfirm ? "text" : "password"}
            autoComplete="new-password"
            required
            value={confirmPassword}
            onChange={(e) => setConfirmPassword(e.target.value)}
            placeholder="Re-enter new password"
            trailing={
              <button
                type="button"
                onClick={() => setShowConfirm((v) => !v)}
                aria-label={showConfirm ? "Hide password" : "Show password"}
                className="grid size-10 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
              >
                {showConfirm ? (
                  <EyeOff className="size-4" />
                ) : (
                  <Eye className="size-4" />
                )}
              </button>
            }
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
              Updating password
            </>
          ) : (
            "Update password"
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

export default function ResetPasswordPage() {
  return (
    <React.Suspense
      fallback={
        <div className="flex min-h-dvh items-center justify-center bg-background" />
      }
    >
      <ResetPasswordContent />
    </React.Suspense>
  )
}
