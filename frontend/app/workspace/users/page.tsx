"use client"

import * as React from "react"
import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query"
import { UserPlus } from "lucide-react"
import { DataTable } from "@/components/admin/data-table"
import {
  InviteLinkModal,
  UserFormModal,
  roleLabel,
} from "@/components/admin/user-form-modal"
import { Input } from "@/components/ui/input"
import { Select } from "@/components/ui/select"
import {
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"
import { adminApi, type AdminUser, type InviteResult } from "@/lib/api/admin"
import { useAuth } from "@/lib/auth"
import { useDebouncedValue } from "@/lib/order-tracking/hooks/use-debounced-value"
import { relTime } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"

const STATUS_META = {
  active: { label: "Active", tone: "ok" },
  invited: { label: "Invited", tone: "warn" },
  suspended: { label: "Disabled", tone: "danger" },
} as const

const HEADERS = [
  "User",
  "Role",
  "Department",
  "Status",
  "Last sign-in",
  "Actions",
]

function RowAction({
  onClick,
  disabled,
  children,
}: {
  onClick: () => void
  disabled?: boolean
  children: React.ReactNode
}) {
  return (
    <PillButton variant="ghost" size="sm" onClick={onClick} disabled={disabled}>
      {children}
    </PillButton>
  )
}

export default function UsersPage() {
  const { user: me } = useAuth()
  const { pushToast } = useWorkspace()
  const queryClient = useQueryClient()
  const [page, setPage] = React.useState(1)
  const [search, setSearch] = React.useState("")
  const [status, setStatus] = React.useState("")
  const [form, setForm] = React.useState<{ user?: AdminUser } | null>(null)
  const [invite, setInvite] = React.useState<InviteResult | null>(null)
  const q = useDebouncedValue(search.trim(), 300)

  const users = useQuery({
    queryKey: ["users", { page, q, status }],
    queryFn: () => adminApi.users({ page, q, status }),
    placeholderData: keepPreviousData,
  })

  // Each action resolves to the toast to show, or null when it shows its own UI.
  const action = useMutation({
    mutationFn: (run: () => Promise<string | null>) => run(),
    onSuccess: (message) => {
      void queryClient.invalidateQueries({ queryKey: ["users"] })
      if (message) pushToast({ tone: "ok", title: message })
    },
    onError: (error) =>
      pushToast({
        tone: "danger",
        title: "Action failed",
        detail: error.message,
      }),
  })

  function setUserStatus(user: AdminUser, next: "active" | "suspended") {
    if (
      next === "suspended" &&
      !window.confirm(`Disable ${user.name}? They lose access immediately.`)
    )
      return
    action.mutate(async () => {
      await adminApi.updateUser(user.id, {
        name: user.name,
        email: user.email,
        role_id: user.role_id!,
        department_id: user.department_id,
        status: next,
      })
      return `${user.name} ${next === "active" ? "enabled" : "disabled"}`
    })
  }

  function resend(user: AdminUser) {
    action.mutate(async () => {
      setInvite(await adminApi.resendInvite(user.id))
      return null
    })
  }

  function sendReset(user: AdminUser) {
    action.mutate(async () => {
      await adminApi.sendPasswordReset(user.id)
      return `Password reset link sent to ${user.email}`
    })
  }

  function cancelInvite(user: AdminUser) {
    if (!window.confirm(`Cancel the invitation for ${user.email}?`)) return
    action.mutate(async () => {
      await adminApi.deleteUser(user.id)
      return "Invitation cancelled"
    })
  }

  function renderActions(user: AdminUser, isSelf: boolean) {
    const busy = action.isPending
    return (
      <div className="flex flex-wrap gap-1.5">
        <RowAction onClick={() => setForm({ user })}>Edit</RowAction>
        {user.status === "invited" ? (
          <>
            <RowAction disabled={busy} onClick={() => resend(user)}>
              New link
            </RowAction>
            <RowAction disabled={busy} onClick={() => cancelInvite(user)}>
              Cancel invite
            </RowAction>
          </>
        ) : null}
        {user.status === "active" ? (
          <RowAction disabled={busy} onClick={() => sendReset(user)}>
            Send reset link
          </RowAction>
        ) : null}
        {user.status === "active" && !isSelf && user.role_id ? (
          <RowAction
            disabled={busy}
            onClick={() => setUserStatus(user, "suspended")}
          >
            Disable
          </RowAction>
        ) : null}
        {user.status === "suspended" && user.role_id ? (
          <RowAction
            disabled={busy}
            onClick={() => setUserStatus(user, "active")}
          >
            Enable
          </RowAction>
        ) : null}
      </div>
    )
  }

  return (
    <>
      <Panel>
        <PanelHeader
          title="Users"
          subtitle="Everyone with access to the workspace"
          actions={
            <>
              <Input
                type="search"
                aria-label="Search users"
                placeholder="Search name or email"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value)
                  setPage(1)
                }}
                className="w-52"
              />
              <Select
                aria-label="Filter by status"
                value={status}
                onChange={(e) => {
                  setStatus(e.target.value)
                  setPage(1)
                }}
                className="w-36"
              >
                <option value="">All statuses</option>
                {Object.entries(STATUS_META).map(([value, meta]) => (
                  <option key={value} value={value}>
                    {meta.label}
                  </option>
                ))}
              </Select>
              <PillButton size="sm" onClick={() => setForm({})}>
                <UserPlus className="size-3.5" />
                Invite user
              </PillButton>
            </>
          }
        />
        <DataTable
          label="Users"
          headers={HEADERS}
          isLoading={users.isPending}
          error={users.error}
          onRetry={() => void users.refetch()}
          isEmpty={users.data?.data.length === 0}
          emptyText="No users match these filters."
          meta={users.data?.meta}
          onPage={setPage}
        >
          {users.data?.data.map((user) => {
            const meta = STATUS_META[user.status as keyof typeof STATUS_META]
            const isSelf = user.id === me?.id
            return (
              <tr key={user.id}>
                <td>
                  <p className="font-medium">
                    {user.name}
                    {isSelf ? " (you)" : ""}
                  </p>
                  <p className="text-xs text-muted-foreground">{user.email}</p>
                </td>
                <td>{roleLabel(user.role)}</td>
                <td>{user.department ?? "—"}</td>
                <td>
                  <StatusChip
                    label={meta?.label ?? user.status}
                    tone={meta?.tone}
                  />
                </td>
                <td className="whitespace-nowrap text-muted-foreground">
                  {user.status === "invited"
                    ? `Invited ${relTime(user.invited_at ?? undefined)}`
                    : user.last_login_at
                      ? relTime(user.last_login_at)
                      : "Never"}
                </td>
                <td>{renderActions(user, isSelf)}</td>
              </tr>
            )
          })}
        </DataTable>
      </Panel>

      {form ? (
        <UserFormModal
          user={form.user}
          isSelf={form.user !== undefined && form.user.id === me?.id}
          onClose={() => setForm(null)}
          onInvited={setInvite}
        />
      ) : null}
      {invite ? (
        <InviteLinkModal result={invite} onClose={() => setInvite(null)} />
      ) : null}
    </>
  )
}
