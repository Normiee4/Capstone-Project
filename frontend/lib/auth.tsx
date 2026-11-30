"use client"

import * as React from "react"
import { useRouter } from "next/navigation"
import { authApi } from "@/lib/api/auth"
import {
  clearStoredTokens,
  getAccessToken,
  getRefreshToken,
  setStoredTokens,
} from "@/lib/api/client"
import type { User } from "@/lib/types"

interface AuthContextValue {
  user: User | null
  isLoading: boolean
  isAuthenticated: boolean
  login: (email: string, password: string) => Promise<User>
  logout: () => Promise<void>
  refreshUser: () => Promise<void>
  hasAction: (action: string) => boolean
}

const AuthContext = React.createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const router = useRouter()
  const [user, setUser] = React.useState<User | null>(null)
  const [isLoading, setIsLoading] = React.useState(true)

  const refreshUser = React.useCallback(async () => {
    const token = getAccessToken()
    if (!token) {
      setUser(null)
      setIsLoading(false)
      return
    }

    try {
      const me = await authApi.me()
      setUser(me)
    } catch {
      clearStoredTokens()
      setUser(null)
    } finally {
      setIsLoading(false)
    }
  }, [])

  React.useEffect(() => {
    let active = true
    const token = getAccessToken()
    if (!token) {
      Promise.resolve().then(() => {
        if (active) {
          setUser(null)
          setIsLoading(false)
        }
      })
      return () => {
        active = false
      }
    }

    authApi
      .me()
      .then((me) => {
        if (active) setUser(me)
      })
      .catch(() => {
        clearStoredTokens()
        if (active) setUser(null)
      })
      .finally(() => {
        if (active) setIsLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const login = React.useCallback(async (email: string, password: string) => {
    const result = await authApi.login(email, password)
    setStoredTokens(result.access_token, result.refresh_token)
    setUser(result.user)
    return result.user
  }, [])

  const logout = React.useCallback(async () => {
    const refreshToken = getRefreshToken()
    try {
      if (getAccessToken()) {
        await authApi.logout(refreshToken)
      }
    } catch {
      // Clear local session even if the backend token already expired.
    } finally {
      clearStoredTokens()
      setUser(null)
      router.push("/login")
    }
  }, [router])

  const hasAction = React.useCallback(
    (action: string) => {
      if (!user) return false
      if (user.role === "super_admin") return true
      return user.actions.includes(action)
    },
    [user]
  )

  const value = React.useMemo<AuthContextValue>(
    () => ({
      user,
      isLoading,
      isAuthenticated: Boolean(user),
      login,
      logout,
      refreshUser,
      hasAction,
    }),
    [user, isLoading, login, logout, refreshUser, hasAction]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const context = React.useContext(AuthContext)
  if (!context) {
    throw new Error("useAuth must be used inside AuthProvider.")
  }
  return context
}
