"use client"

import * as React from "react"
import Link from "next/link"
import { useRouter, useSearchParams } from "next/navigation"
import { ArrowLeft, Eye, EyeOff, Loader2, Lock } from "lucide-react"
import { AuthAlert, AuthLayout, IconInput } from "@/components/auth/auth-layout"
import { Button } from "@/components/ui/button"
import { Label } from "@/components/ui/label"
import { authApi } from "@/lib/api/auth"
import { ApiError } from "@/lib/api/client"
import { useWorkspace } from "@/lib/workspace/store"

function AcceptInviteContent() {
  const router = useRouter()
  const searchParams = useSearchParams()
  const { pushToast } = useWorkspace()

  const email = searchParams.get("email")?.trim() ?? ""
  const token = searchParams.get("token")?.trim() ?? ""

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

  const hasInvitation = Boolean(email && token)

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

    if (!hasInvitation) {
      setError(
        "This invitation link is incomplete. Ask your administrator to send a new invitation."
      )
      return
    }

    if (password.length < 8) {
      setError("Your password must contain at least 8 characters.")
      return
    }

    if (password !== confirmPassword) {
      setError("Passwords do not match.")
      pushToast({ tone: "warn", title: "Passwords do not match" })
      return
    }

    setSubmitting(true)

    try {
      const response = await authApi.acceptInvitation({
        token,
        email,
        password,
        password_confirmation: confirmPassword,
      })

      setSuccessMessage(response.message)
      pushToast({
        tone: "ok",
        title: "Account activated",
        detail: response.message,
      })

      redirectTimerRef.current = setTimeout(() => {
        router.push("/login")
      }, 1400)
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Unable to accept this invitation. Please try again."

      setError(message)
      pushToast({
        tone: "danger",
        title: "Unable to activate account",
        detail: message,
      })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthLayout
      title="Accept your invitation"
      description="Create a password to activate your iFixz workspace account."
    >
      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        {!hasInvitation ? (
          <AuthAlert tone="error">
            This invitation link is incomplete or invalid. Please ask your
            administrator to send a new invitation.
          </AuthAlert>
        ) : null}

        {error ? <AuthAlert tone="error">{error}</AuthAlert> : null}

        {successMessage ? (
          <AuthAlert tone="success">{successMessage}</AuthAlert>
        ) : null}

        <div className="grid gap-1 rounded-xl border border-border bg-muted/30 px-4 py-3">
          <span className="text-xs font-medium text-muted-foreground">
            Invitation sent to
          </span>
          <span className="text-sm font-semibold break-all text-foreground">
            {email || "Email address missing"}
          </span>
        </div>

        <div className="grid gap-2">
          <Label htmlFor="invite-password">Create password</Label>
          <IconInput
            id="invite-password"
            icon={Lock}
            type={showPassword ? "text" : "password"}
            autoComplete="new-password"
            minLength={8}
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="Enter your password"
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
          <p className="text-xs text-muted-foreground">
            Use at least 8 characters.
          </p>
        </div>

        <div className="grid gap-2">
          <Label htmlFor="invite-confirm-password">Confirm password</Label>
          <IconInput
            id="invite-confirm-password"
            icon={Lock}
            type={showConfirm ? "text" : "password"}
            autoComplete="new-password"
            minLength={8}
            required
            value={confirmPassword}
            onChange={(e) => setConfirmPassword(e.target.value)}
            placeholder="Re-enter your password"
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
          disabled={submitting || !hasInvitation}
        >
          {submitting ? (
            <>
              <Loader2 className="animate-spin" />
              Activating account
            </>
          ) : (
            "Activate account"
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

export default function AcceptInvitePage() {
  return (
    <React.Suspense
      fallback={
        <div className="flex min-h-dvh items-center justify-center bg-background" />
      }
    >
      <AcceptInviteContent />
    </React.Suspense>
  )
}
