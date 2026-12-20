"use client"

import * as React from "react"
import Link from "next/link"
import { useRouter, useSearchParams } from "next/navigation"
import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  Eye,
  EyeOff,
  Loader2,
  Lock,
  Mail,
} from "lucide-react"
import { ThemeToggle } from "@/components/theme-toggle"
import { PillButton } from "@/components/ui/workspace-ui"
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
    <div className="relative flex min-h-dvh flex-col justify-center bg-background px-4 py-10 text-foreground sm:px-6">
      <div className="absolute top-4 right-4 sm:top-6 sm:right-6">
        <ThemeToggle />
      </div>

      <div className="mx-auto w-full max-w-md space-y-6">
        <div className="flex flex-col items-center text-center">
          <div
            aria-hidden="true"
            className="mb-4 flex size-11 items-center justify-center rounded-xl bg-signal text-sm font-bold text-sidebar-primary-foreground shadow-soft"
          >
            Z
          </div>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">
            Set a new password
          </h1>
          <p className="mt-1.5 text-sm text-muted-foreground">
            Choose a strong password for your Zentra Integration account
          </p>
        </div>

        <section className="overflow-hidden rounded-2xl border border-border-soft bg-card p-6 shadow-float sm:p-7">
          <form onSubmit={handleSubmit} className="space-y-4">
            {error ? (
              <div
                role="alert"
                className="flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-3.5 py-2.5 text-xs font-medium text-danger-text"
              >
                <AlertCircle className="mt-0.5 size-4 shrink-0" />
                <span>{error}</span>
              </div>
            ) : null}
            {successMessage ? (
              <div
                role="status"
                className="flex items-start gap-2.5 rounded-lg border border-success/25 bg-success-soft px-3.5 py-2.5 text-xs font-medium text-success-text"
              >
                <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                <span>{successMessage}</span>
              </div>
            ) : null}

            <div className="space-y-1.5">
              <label
                htmlFor="reset-email"
                className="block text-xs font-medium text-foreground-2"
              >
                Work email
              </label>
              <div className="relative">
                <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="reset-email"
                  type="email"
                  autoComplete="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="name@company.com"
                  className="h-10 w-full rounded-lg border border-input bg-background pr-3 pl-9 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <label
                htmlFor="reset-token"
                className="block text-xs font-medium text-foreground-2"
              >
                Reset token
              </label>
              <input
                id="reset-token"
                type="text"
                required
                value={token}
                onChange={(e) => setToken(e.target.value)}
                placeholder="Paste reset token"
                className="h-10 w-full rounded-lg border border-input bg-background px-3 font-mono text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
              />
            </div>
            <div className="space-y-1.5">
              <label
                htmlFor="new-password"
                className="block text-xs font-medium text-foreground-2"
              >
                New password
              </label>
              <div className="relative">
                <Lock className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="new-password"
                  type={showPassword ? "text" : "password"}
                  autoComplete="new-password"
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Enter new password"
                  className="h-10 w-full rounded-lg border border-input bg-background pr-10 pl-9 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? "Hide password" : "Show password"}
                  className="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-surface-warm hover:text-foreground"
                >
                  {showPassword ? (
                    <EyeOff className="size-4" />
                  ) : (
                    <Eye className="size-4" />
                  )}
                </button>
              </div>
            </div>

            <div className="space-y-1.5">
              <label
                htmlFor="confirm-password"
                className="block text-xs font-medium text-foreground-2"
              >
                Confirm password
              </label>
              <div className="relative">
                <Lock className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="confirm-password"
                  type={showConfirm ? "text" : "password"}
                  autoComplete="new-password"
                  required
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  placeholder="Re-enter new password"
                  className="h-10 w-full rounded-lg border border-input bg-background pr-10 pl-9 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
                />
                <button
                  type="button"
                  onClick={() => setShowConfirm((v) => !v)}
                  aria-label={showConfirm ? "Hide password" : "Show password"}
                  className="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-surface-warm hover:text-foreground"
                >
                  {showConfirm ? (
                    <EyeOff className="size-4" />
                  ) : (
                    <Eye className="size-4" />
                  )}
                </button>
              </div>
            </div>

            <PillButton type="submit" className="w-full" disabled={submitting}>
              {submitting ? (
                <>
                  <Loader2 className="size-4 animate-spin" />
                  Updating password
                </>
              ) : (
                "Update password"
              )}
            </PillButton>

            <Link
              href="/login"
              className="flex items-center justify-center gap-1.5 pt-1 text-xs font-medium text-muted-foreground hover:text-foreground"
            >
              <ArrowLeft className="size-3.5" />
              Back to sign in
            </Link>
          </form>
        </section>
      </div>
    </div>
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
