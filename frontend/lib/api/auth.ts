import { apiRequest } from "./client"
import type { AuthTokenResponse, User } from "@/lib/types"

export const authApi = {
  login(email: string, password: string) {
    return apiRequest<AuthTokenResponse>("/auth/login", {
      method: "POST",
      body: { email, password },
      skipAuth: true,
      skipRefresh: true,
    })
  },

  refresh(refreshToken: string) {
    return apiRequest<AuthTokenResponse>("/auth/refresh", {
      method: "POST",
      body: { refresh_token: refreshToken },
      skipAuth: true,
      skipRefresh: true,
    })
  },

  logout(refreshToken?: string | null) {
    return apiRequest<{ message: string }>("/auth/logout", {
      method: "POST",
      body: refreshToken ? { refresh_token: refreshToken } : {},
      skipRefresh: true,
    })
  },

  me() {
    return apiRequest<User>("/auth/me")
  },

  requestPasswordReset(email: string) {
    return apiRequest<{ message: string }>("/auth/password-reset-request", {
      method: "POST",
      body: { email },
      skipAuth: true,
      skipRefresh: true,
    })
  },

  acceptInvitation(payload: {
    token: string
    email: string
    password: string
    password_confirmation: string
  }) {
    return apiRequest<{ message: string }>("/auth/accept-invitation", {
      method: "POST",
      body: payload,
      skipAuth: true,
      skipRefresh: true,
    })
  },

  resetPassword(payload: {
    token: string
    email: string
    password: string
    password_confirmation: string
  }) {
    return apiRequest<{ message: string }>("/auth/reset-password", {
      method: "POST",
      body: payload,
      skipAuth: true,
      skipRefresh: true,
    })
  },
}
