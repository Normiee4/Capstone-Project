import * as React from "react"
import { AuthShell } from "@/components/auth/auth-shell"
import { LoginForm } from "@/components/auth/login-form"

export default function LoginPage() {
  return (
    <AuthShell
      title="Sign in"
      description="Enter your credentials to open the operations workspace."
    >
      <React.Suspense
        fallback={
          <div className="h-52 animate-pulse rounded-md border border-border bg-muted/40" />
        }
      >
        <LoginForm />
      </React.Suspense>
    </AuthShell>
  )
}
