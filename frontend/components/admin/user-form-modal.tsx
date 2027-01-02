"use client"

import * as React from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { useMutation } from "@/hooks/use-mutation"
import { Check, Copy } from "lucide-react"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select } from "@/components/ui/select"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import { adminApi, type AdminUser, type InviteResult } from "@/lib/api/admin"
import { ROLES } from "@/lib/workspace/seed"
import type { RoleId } from "@/lib/workspace/types"

export function roleLabel(role: string | null) {
  return role ? (ROLES[role as RoleId]?.label ?? role) : "No role"
}

export function InviteLinkModal({
  result,
  onClose,
}: {
  result: InviteResult
  onClose: () => void
}) {
  const [copied, setCopied] = React.useState(false)
  const inputRef = React.useRef<HTMLInputElement>(null)

  async function copy() {
    try {
      await navigator.clipboard.writeText(result.invite_url)
      setCopied(true)
    } catch {
      // Clipboard is blocked outside HTTPS/localhost; leave the link selected.
      inputRef.current?.select()
    }
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="Invitation link ready"
      subtitle={[
        result.data.name,
        roleLabel(result.data.role),
        result.data.department,
      ]
        .filter(Boolean)
        .join(" · ")}
      footer={<PillButton onClick={onClose}>Done</PillButton>}
    >
      <div className="space-y-4">
        <Banner
          tone={result.email_sent ? "ok" : "warn"}
          title={
            result.email_sent
              ? `Email sent to ${result.data.email}`
              : "No email was delivered"
          }
          description={`${result.email_sent ? "You can also share this link yourself." : "Copy this link and share it yourself."} It works once, expires in 72 hours, and won't be shown again.`}
        />
        <div className="flex gap-2">
          <Input
            ref={inputRef}
            readOnly
            aria-label="Invitation link"
            value={result.invite_url}
            onFocus={(e) => e.target.select()}
            className="font-mono text-xs"
          />
          <PillButton size="sm" onClick={() => void copy()}>
            {copied ? (
              <Check className="size-3.5" />
            ) : (
              <Copy className="size-3.5" />
            )}
            {copied ? "Copied" : "Copy link"}
          </PillButton>
        </div>
      </div>
    </Modal>
  )
}

// Invites a new user, or edits `user` when one is given.
export function UserFormModal({
  user,
  isSelf = false,
  onClose,
  onInvited,
}: {
  user?: AdminUser
  isSelf?: boolean
  onClose: () => void
  onInvited: (result: InviteResult) => void
}) {
  const queryClient = useQueryClient()
  const roles = useQuery({ queryKey: ["roles"], queryFn: adminApi.roles })
  const departments = useQuery({
    queryKey: ["departments"],
    queryFn: adminApi.departments,
  })
  const [name, setName] = React.useState(user?.name ?? "")
  const [email, setEmail] = React.useState(user?.email ?? "")
  const [roleId, setRoleId] = React.useState(String(user?.role_id ?? ""))
  const [departmentId, setDepartmentId] = React.useState(
    String(user?.department_id ?? "")
  )

  const isSuperAdmin =
    roles.data?.data.find((r) => String(r.role_id) === roleId)?.role_name ===
    "super_admin"

  const save = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
        email: email.trim(),
        role_id: Number(roleId),
        department_id: isSuperAdmin ? null : Number(departmentId),
      }
      if (user) {
        await adminApi.updateUser(user.id, payload)
        return null
      }
      return adminApi.invite(payload)
    },
    onSuccess: (result) => {
      void queryClient.invalidateQueries({ queryKey: ["users"] })
      void queryClient.invalidateQueries({ queryKey: ["departments"] })
      onClose()
      if (result) onInvited(result)
    },
  })

  const error = save.error ?? roles.error ?? departments.error

  return (
    <Modal
      open
      onClose={onClose}
      title={user ? "Edit user" : "Invite user"}
      subtitle={user ? undefined : "The role applies as soon as they accept."}
      footer={
        <>
          <PillButton variant="secondary" onClick={onClose}>
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="user-form"
            disabled={save.isPending || !roles.data || !departments.data}
          >
            {save.isPending
              ? "Saving…"
              : user
                ? "Save changes"
                : "Create invite link"}
          </PillButton>
        </>
      }
    >
      <form
        id="user-form"
        className="space-y-4"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        {error ? (
          <div role="alert">
            <Banner
              tone="danger"
              title="Something needs attention"
              description={error.message}
            />
          </div>
        ) : null}
        <div className="space-y-1.5">
          <Label htmlFor="user-role">Role</Label>
          <Select
            id="user-role"
            required
            disabled={isSelf}
            value={roleId}
            onChange={(e) => setRoleId(e.target.value)}
          >
            <option value="">Select a role</option>
            {roles.data?.data.map((role) => (
              <option key={role.role_id} value={role.role_id}>
                {roleLabel(role.role_name)}
              </option>
            ))}
          </Select>
          {isSelf ? (
            <p className="text-xs text-muted-foreground">
              You can&apos;t change your own role.
            </p>
          ) : null}
        </div>
        {isSuperAdmin ? null : (
          <div className="space-y-1.5">
            <Label htmlFor="user-department">Department</Label>
            <Select
              id="user-department"
              required
              value={departmentId}
              onChange={(e) => setDepartmentId(e.target.value)}
            >
              <option value="">Select a department</option>
              {departments.data?.data.map((department) => (
                <option
                  key={department.department_id}
                  value={department.department_id}
                >
                  {department.name}
                </option>
              ))}
            </Select>
          </div>
        )}
        <div className="space-y-1.5">
          <Label htmlFor="user-name">Full name</Label>
          <Input
            id="user-name"
            required
            maxLength={255}
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="user-email">Work email</Label>
          <Input
            id="user-email"
            type="email"
            required
            maxLength={255}
            value={email}
            // The pending link is tied to this address.
            disabled={user?.status === "invited"}
            onChange={(e) => setEmail(e.target.value)}
          />
        </div>
      </form>
    </Modal>
  )
}
