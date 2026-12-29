"use client"

import * as React from "react"
import Link from "next/link"
import { useRouter, useSearchParams } from "next/navigation"
import { ArrowRight, Eye, EyeOff, Loader2, Lock, Mail } from "lucide-react"
import { AuthAlert, AuthLayout, IconInput } from "@/components/auth/auth-layout"
import { Button } from "@/components/ui/button"
import { Label } from "@/components/ui/label"
import { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { useWorkspace } from "@/lib/workspace/store"

function LoginContent() {
  const router = useRouter()
  const searchParams = useSearchParams()
  const { login } = useAuth()
  const { pushToast } = useWorkspace()

  const [email, setEmail] = React.useState("")
  const [password, setPassword] = React.useState("")
  const [showPassword, setShowPassword] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)
  const [submitting, setSubmitting] = React.useState(false)

  const nextParam = searchParams.get("next")
  const safeNext =
    nextParam &&
    nextParam.startsWith("/") &&
    !nextParam.startsWith("//") &&
    !nextParam.startsWith("/\\")
      ? nextParam
      : "/workspace/modules"

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    setSubmitting(true)
    try {
      const user = await login(email.trim(), password)
      pushToast({
        tone: "ok",
        title: "Signed in",
        detail: `Welcome back, ${user.name}`,
      })
      router.push(safeNext)
      router.refresh()
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Unable to reach the authentication server."
      setError(message)
      pushToast({ tone: "danger", title: "Sign in failed", detail: message })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthLayout title="Sign in" description="Use your iFixz work account.">
      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        {error ? <AuthAlert tone="error">{error}</AuthAlert> : null}
        <div className="grid gap-2">
          <Label htmlFor="login-email">Work email</Label>
          <IconInput
            id="login-email"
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
          <div className="flex items-center justify-between gap-2">
            <Label htmlFor="login-password">Password</Label>
            <Link
              href="/forgot-password"
              className="-my-3 inline-flex min-h-11 items-center text-sm font-medium text-primary hover:underline"
            >
              Forgot password?
            </Link>
          </div>
          <IconInput
            id="login-password"
            icon={Lock}
            type={showPassword ? "text" : "password"}
            autoComplete="current-password"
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
              Signing in
            </>
          ) : (
            <>
              Sign in
              <ArrowRight />
            </>
          )}
        </Button>
      </form>

      <p className="mt-8 text-center text-sm text-muted-foreground">
        Need an account? Contact your workspace administrator.
      </p>
    </AuthLayout>
  )
}

export default function LoginPage() {
  return (
    <React.Suspense
      fallback={
        <div className="flex min-h-dvh items-center justify-center bg-background" />
      }
    >
      <LoginContent />
    </React.Suspense>
  )
}
