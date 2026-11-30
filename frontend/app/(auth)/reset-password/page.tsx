import * as React from "react"
import { AuthShell } from "@/components/auth/auth-shell"
import { ResetPasswordForm } from "@/components/auth/reset-password-form"

export default function ResetPasswordPage() {
  return (
    <AuthShell
      title="Reset password"
      description="Enter your reset token and choose a new password."
    >
      <React.Suspense
        fallback={
          <div className="h-72 animate-pulse rounded-md border border-border bg-muted/40" />
        }
      >
        <ResetPasswordForm />
      </React.Suspense>
    </AuthShell>
  )
}
