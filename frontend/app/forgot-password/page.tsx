"use client"

import * as React from "react"
import Link from "next/link"
import { useTheme } from "next-themes"
import { ArrowLeft, Mail, Moon, Sun } from "lucide-react"
import { PillButton } from "@/components/ui/workspace-ui"

export default function ForgotPasswordPage() {
  const { resolvedTheme, setTheme } = useTheme()
  const [email, setEmail] = React.useState("")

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
            Forgot password
          </h1>
          <p className="mt-1.5 text-sm text-muted-foreground">
            Enter your work email to request a password reset
          </p>
        </div>

        <section className="overflow-hidden rounded-2xl border border-border-soft bg-card p-6 shadow-float sm:p-7">
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="space-y-1.5">
              <label
                htmlFor="reset-email"
                className="block text-xs font-medium text-foreground-2"
              >
                Work email
              </label>
              <div className="relative">
                <Mail className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                  id="reset-email"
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

            <PillButton type="submit" className="w-full">
              Request password reset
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
