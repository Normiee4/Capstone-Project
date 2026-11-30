"use client"

import * as React from "react"
import Link from "next/link"
import { useTheme } from "next-themes"
import {
  ArrowRight,
  Eye,
  EyeOff,
  Lock,
  Mail,
  Moon,
  Sun,
} from "lucide-react"
import { PillButton } from "@/components/ui/workspace-ui"

export default function LoginPage() {
  const { resolvedTheme, setTheme } = useTheme()

  const [email, setEmail] = React.useState("")
  const [password, setPassword] = React.useState("")
  const [remember, setRemember] = React.useState(false)
  const [showPassword, setShowPassword] = React.useState(false)

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
  }

  return (
    <div className="relative flex min-h-dvh flex-col justify-center bg-background px-4 py-10 text-foreground sm:px-6">
      <div className="absolute right-4 top-4 sm:right-6 sm:top-6">
        <button
          type="button"
          onClick={() => setTheme(resolvedTheme === "dark" ? "light" : "dark")}
          aria-label="Toggle color theme"
          title="Toggle theme (Press D)"
          className="flex size-9 items-center justify-center rounded-lg border border-border-soft bg-card text-foreground-2 shadow-soft transition-colors hover:border-border hover:text-foreground"
        >
          {resolvedTheme === "dark" ? (
            <Sun className="size-4" />
          ) : (
            <Moon className="size-4" />
          )}
        </button>
      </div>

      <div className="mx-auto w-full max-w-md space-y-6">
        <div className="flex flex-col items-center text-center">
          <div
            aria-hidden="true"
            className="mb-4 flex size-11 items-center justify-center rounded-xl bg-signal text-sm font-bold text-sidebar-primary-foreground shadow-soft"
          >
            iF
          </div>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">
            Sign in to iFixz Workspace
          </h1>
          <p className="mt-1.5 text-sm text-muted-foreground">
            Centralized digital workspace for operations, pipelines, and inventory
          </p>
        </div>

        <section className="overflow-hidden rounded-2xl border border-border-soft bg-card shadow-float">
          <form onSubmit={handleSubmit} className="space-y-4 p-6 sm:p-7">
            <div className="space-y-1.5">
              <label
                htmlFor="login-email"
                className="block text-xs font-medium text-foreground-2"
              >
                Work email
              </label>
              <div className="relative">
                <Mail className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="login-email"
                  type="email"
                  autoComplete="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="name@company.com"
                  className="h-10 w-full rounded-lg border border-input bg-background pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <div className="flex items-center justify-between gap-2">
                <label
                  htmlFor="login-password"
                  className="block text-xs font-medium text-foreground-2"
                >
                  Password
                </label>
                <Link
                  href="/forgot-password"
                  className="text-xs font-medium text-signal hover:underline"
                >
                  Forgot password?
                </Link>
              </div>
              <div className="relative">
                <Lock className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="login-password"
                  type={showPassword ? "text" : "password"}
                  autoComplete="current-password"
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Enter your password"
                  className="h-10 w-full rounded-lg border border-input bg-background pl-9 pr-10 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-signal focus:outline-none"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? "Hide password" : "Show password"}
                  className="absolute right-2 top-1/2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-surface-warm hover:text-foreground"
                >
                  {showPassword ? (
                    <EyeOff className="size-4" />
                  ) : (
                    <Eye className="size-4" />
                  )}
                </button>
              </div>
            </div>

            <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
              <input
                type="checkbox"
                checked={remember}
                onChange={(e) => setRemember(e.target.checked)}
                className="size-4 rounded border-input accent-signal"
              />
              <span>Keep me signed in on this device</span>
            </label>

            <PillButton type="submit" className="w-full">
              Sign in
              <ArrowRight className="size-4" />
            </PillButton>
          </form>
        </section>

        <p className="text-center text-xs text-muted-foreground">
          Need an account? Contact your workspace administrator.
        </p>
      </div>
    </div>
  )
}
