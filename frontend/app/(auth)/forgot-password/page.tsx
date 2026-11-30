import { AuthShell } from "@/components/auth/auth-shell"
import { ForgotPasswordForm } from "@/components/auth/forgot-password-form"

export default function ForgotPasswordPage() {
  return (
    <AuthShell
      title="Request password reset"
      description="Submit your account email to notify an administrator."
    >
      <ForgotPasswordForm />
    </AuthShell>
  )
}
