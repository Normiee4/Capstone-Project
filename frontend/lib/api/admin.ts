import { apiRequest } from "./client"
import type { PaginatedResponse, PaginationMeta, User } from "@/lib/types"
import type { StageKey, StageStatus } from "@/lib/order-tracking/types"

export interface AdminUser extends User {
  role_id: number | null
  department_id: number | null
  invited_at: string | null
}

export interface Role {
  role_id: number
  role_name: string
}

export interface Department {
  department_id: number
  name: string
  description: string | null
  status: "active" | "inactive"
  heads: string[]
  users_count: number
  modules_count: number
}

export interface AuditLog {
  id: number
  actor_label: string | null
  event: string
  subject_type: string | null
  subject_id: number | null
  subject_label: string | null
  metadata: Record<string, unknown> | null
  created_at: string
}

export interface ActivityResponse {
  stages: Partial<Record<StageKey, Partial<Record<StageStatus, number>>>>
  data: {
    event_id: number
    deal_number: string | null
    stage: StageKey
    type: string
    actor: string | null
    occurred_at: string
  }[]
  meta: PaginationMeta
}

export interface UserPayload {
  name: string
  email: string
  role_id: number
  department_id: number | null
  status?: string
}

export interface InviteResult {
  data: AdminUser
  invite_url: string
  email_sent: boolean
}

function query(params: Record<string, string | number>) {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== "") search.set(key, String(value))
  }
  return search.toString()
}

export const adminApi = {
  users: (params: { page: number; q: string; status: string }) =>
    apiRequest<PaginatedResponse<AdminUser>>(`/users?${query(params)}`),
  invite: (body: UserPayload) =>
    apiRequest<InviteResult>("/users/invitations", { method: "POST", body }),
  resendInvite: (id: number) =>
    apiRequest<InviteResult>(`/users/${id}/invitation`, { method: "POST" }),
  sendPasswordReset: (id: number) =>
    apiRequest<{ message: string }>(`/users/${id}/password-reset`, {
      method: "POST",
    }),
  updateUser: (id: number, body: UserPayload) =>
    apiRequest<{ data: AdminUser }>(`/users/${id}`, { method: "PUT", body }),
  deleteUser: (id: number) =>
    apiRequest<{ message: string }>(`/users/${id}`, { method: "DELETE" }),
  roles: () => apiRequest<{ data: Role[] }>("/roles"),
  departments: () => apiRequest<{ data: Department[] }>("/departments"),
  auditLogs: (params: { page: number; q: string }) =>
    apiRequest<PaginatedResponse<AuditLog>>(`/audit-logs?${query(params)}`),
  activity: (params: { page: number }) =>
    apiRequest<ActivityResponse>(`/monitoring/activity?${query(params)}`),
}
