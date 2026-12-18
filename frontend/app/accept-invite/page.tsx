"use client"

import * as React from "react"
import Link from "next/link"
import { useSearchParams } from "next/navigation"
import { useMutation } from "@tanstack/react-query"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Banner, Panel, PillButton } from "@/components/ui/workspace-ui"
import { authApi } from "@/lib/api/auth"

function AcceptInvite() {
  const params = useSearchParams()
  const email = params.get("email") ?? ""
  const token = params.get("token") ?? ""
  const [password, setPassword] = React.useState("")
  const [confirm, setConfirm] = React.useState("")
  const mismatch = confirm !== "" && password !== confirm

  const accept = useMutation({
    mutationFn: () =>
      authApi.acceptInvitation({
        token,
        email,
        password,
        password_confirmation: confirm,
      }),
  })

  if (accept.isSuccess) {
    return (
      <div role="status" className="space-y-4">
        <Banner
          tone="ok"
          title="Account activated"
          description={accept.data.message}
        />
        <Link
          href="/login"
          className="block text-center text-sm font-medium text-signal hover:underline"
        >
          Go to sign in
        </Link>
      </div>
    )
  }

  if (!email || !token) {
    return (
      <Banner
        tone="danger"
        title="This link is incomplete"
        description="Open the full link from your invitation, or ask your administrator for a new one."
      />
    )
  }

  return (
    <Panel className="p-6">
      <form
        className="space-y-4"
        onSubmit={(e) => {
          e.preventDefault()
          accept.mutate()
        }}
      >
        {accept.error ? (
          <div role="alert">
            <Banner
              tone="danger"
              title="Couldn't activate your account"
              description={accept.error.message}
            />
          </div>
        ) : null}
        <div className="space-y-1.5">
          <Label htmlFor="invite-email">Work email</Label>
          <Input
            id="invite-email"
            type="email"
            autoComplete="username"
            readOnly
            value={email}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="invite-password">Password</Label>
          <Input
            id="invite-password"
            type="password"
            autoComplete="new-password"
            required
            minLength={8}
            aria-describedby="invite-password-hint"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
          <p
            id="invite-password-hint"
            className="text-xs text-muted-foreground"
          >
            At least 8 characters.
          </p>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="invite-confirm">Confirm password</Label>
          <Input
            id="invite-confirm"
            type="password"
            autoComplete="new-password"
            required
            aria-invalid={mismatch}
            value={confirm}
            onChange={(e) => setConfirm(e.target.value)}
          />
          {mismatch ? (
            <p role="alert" className="text-xs text-danger-text">
              Passwords do not match.
            </p>
          ) : null}
        </div>
        <PillButton
          type="submit"
          className="w-full"
          disabled={accept.isPending || mismatch}
        >
          {accept.isPending ? "Activating…" : "Activate account"}
        </PillButton>
      </form>
    </Panel>
  )
}

export default function AcceptInvitePage() {
  return (
    <main className="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center gap-6 px-4 py-10">
      <div className="text-center">
        <h1 className="text-2xl font-semibold tracking-tight">
          Join Zentra Integration
        </h1>
        <p className="mt-1.5 text-sm text-muted-foreground">
          Set a password to activate your account
        </p>
      </div>
      <React.Suspense fallback={null}>
        <AcceptInvite />
      </React.Suspense>
    </main>
  )
}
