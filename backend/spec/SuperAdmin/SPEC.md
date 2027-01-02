# `Super Admin Dashboard` Specification

- **Status:** `Implemented`. The four pages are under `/workspace/users`, `/workspace/departments`, `/workspace/activity` and `/workspace/audit`
- **Module / Domain:** `IAM` (user management, invitations, audit) with read-only views of departments and business activity
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** The Super Admin had user endpoints but no screen to use them. New people could only use seeded mock accounts, because the invite flow (IAM-06) was never built. Audit events went only to the log file (AUDIT-01), so nobody could review them in the app.
- **Solution:** Four Super Admin pages: user management with invite links, a user-actions audit, read-only business activity monitoring, and read-only departments.
- **Use Case:** The Super Admin picks a role and department, creates an invite link, and shares it. The invitee sets a password and signs in with their own account.

---

## 2. User Stories

1. As a `super_admin`, I want to search, edit, enable and disable users so that access stays correct.
2. As a `super_admin`, I want to create an invite link with the role already assigned so that a new employee never needs a mock account.
3. As a `super_admin`, I want to reissue or cancel a pending invitation so that a lost link is not a dead end.
4. As an invited user, I want to set my own password from the link so that nobody else knows it.
5. As a `super_admin`, I want to see who did what and when so that user actions can be reviewed.
6. As a `super_admin`, I want to view deal activity and departments without changing them.

---

## 3. Data Model & Schema

### Entities / Tables

#### `audit_logs`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `id` | `bigint` | PK, auto-increment | |
| `user_id` | `bigint` | nullable, indexed, **no FK** | Actor. History must survive user deletion |
| `actor_label` | `string` | nullable | Actor email at the time of the action |
| `event` | `string(100)` | indexed | For example `user.invited`, `login.success` |
| `subject_type`, `subject_id` | `string`, `bigint` | nullable | Record that was acted on |
| `subject_label` | `string` | nullable | Email or name of the subject at the time |
| `metadata` | `json` | nullable | Extra context. Never passwords or tokens |
| `ip`, `user_agent` | `string(45)`, `text` | nullable | |
| `created_at` | `timestamp` | indexed | Rows are never updated |

#### `invitation_tokens`
Same shape as `password_reset_tokens`: `email` (PK), hashed `token`, `created_at`. It is a separate table so that invitation and password reset links cannot replace each other.

### Existing columns used
- `users.status` (`invited`, `active`, `suspended`), `users.invited_at`, `users.email_verified_at`

---

## 4. Roles, Permissions & Authorization

| Role | Action | Scope | Notes |
| --- | --- | --- | --- |
| `super_admin` | `users.*`, `roles.assign`, `audit.view`, `tracking.view` | `all` | All four pages |
| `dept_head` | `users.invite`, `users.view` | `department` | API only. May invite employees into their own department |
| `employee` | none of the above | | No access to these pages |

No permission grants changed in this spec.

### Guardrails
- `role_id` is required to invite. `department_id` is required unless the role is `super_admin`, where it is prohibited.
- A Department Head may only invite or reissue links for employees in their own department. Reissuing is checked against the target's role, because the link activates that role.
- The page does not let the Super Admin change their own role or disable their own account.
- An invitation only works while the user's status is `invited`.
- "Read-only" describes the Activity monitoring and Departments pages, which have no write actions. The Super Admin still holds `tracking.act` and `tracking.stage.approve` on the Order Tracking pages (see Open Items).

---

## 5. API Endpoints & Contracts

All paths start with `/api/v1`. All except `accept-invitation` use `auth:sanctum` and `user.active`.

| Method | Endpoint | Auth / Middleware | Request | Response |
| --- | --- | --- | --- | --- |
| `GET` | `/users` | `can:users.view` | `q`, `status`, `page` | `200` paginated users |
| `POST` | `/users/invitations` | `can:users.invite` | `name`, `email`, `role_id`, `department_id` | `201` `{ data, invite_url, email_sent }` |
| `POST` | `/users/{user}/invitation` | `can:users.invite,user` | none | `200` same shape; `422` if not pending |
| `POST` | `/auth/accept-invitation` | `throttle:login` | `email`, `token`, `password`, `password_confirmation` | `200`; `422` if invalid, used or expired |
| `GET` | `/roles` | `can:users.invite` | none | `200` active roles |
| `GET` | `/departments` | `can:users.view` | none | `200` departments with heads and counts |
| `GET` | `/audit-logs` | `can:audit.view` | `q`, `page` | `200` paginated, newest first |
| `GET` | `/monitoring/activity` | `can:tracking.view` | `page` | `200` `{ stages, data, meta }`, limited to deals the actor can see |

Editing, disabling and cancelling an invite use the existing `/users/{user}` endpoints.

### Invitation rules
- The link is `FRONTEND_URL/accept-invite?token=...&email=...`. It works once and expires after 72 hours.
- Creating a new link replaces the previous one.
- The admin enters the name, since `users.name` and `users.password` are required columns. The account holds a random password until the invitee sets one.
- The link is emailed and also returned once to the admin. If the email fails, or the mailer is `log` or `array`, the account and link are kept and `email_sent` is `false`.
- The email is sent directly, not queued, so the plain token is never stored in the `jobs` table.

### Audit rules
- `token.refreshed` is recorded but hidden from the list, because the app does it automatically.
- `user.updated` stores changed fields. A password change is recorded only as `password_changed: true`.

---

## 6. Implementation Plan

1. **Data Layer:** one migration for both tables, `AuditLog` model, `invitations` password broker.
2. **Application Layer:** `InvitationService`, persistent `AuditService`, `UserInvited` notification.
3. **Middleware & Authorization:** existing gates plus the guardrails above.
4. **Client / HTTP Layer:** endpoints above, Next.js proxy routes, and pages `/workspace/users`, `/workspace/audit`, `/workspace/activity`, `/workspace/departments` and `/accept-invite`.

### Setup
- Run `php artisan migrate` before using this version. Sign-in writes to `audit_logs` and fails without it.
- Set `FRONTEND_URL` if the frontend is not at `http://localhost:3000`. Set a real `MAIL_MAILER` to deliver email; with `log`, share the link by hand.
- Seeded mock accounts are kept for testing. Do not seed them in production, because their password is public.

---

## 7. Rules & Methodology

- **20/80 Principle:** Reuses Laravel's password broker, existing user endpoints and existing permissions.
- **Known limit:** `audit_logs.ip` holds the Next.js proxy address, not the user's, so the page does not show it.
- **Out of scope:** bulk invites, permanent deletion of active users from the UI (disable them instead), department editing, audit export, role-permission editing.

### Open Items
- Should the Super Admin lose `tracking.act`, `tracking.stage.approve` and record write grants? `ARCHITECTURE.md` says the role is read-only for operations, while the Order Tracking spec grants them.
- The existing `POST /users/{user}/password-reset` has no frontend link configured, so it is not offered on the page.
- `SCHEMA.md` and `ARCHITECTURE.md` still give modules and backups to the Department Head, unlike the code.

---

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [x] An invited employee can accept once, then sign in with the assigned role.
- [x] Inviting without a role, or without a department for non-super-admins, returns `422`.
- [x] Links fail after 72 hours, after being replaced, and when the user is suspended.
- [x] A Department Head cannot invite or reissue a link for another Department Head.
- [x] Audit entries name the actor and target, and contain no passwords or tokens.
- [x] Activity returns stage counts and events; departments are scoped for Department Heads.
- [x] Employees receive `403` on users, roles, departments, audit logs and invitations.

Tests: `backend/tests/Feature/IAM/SuperAdminDashboardTest.php`

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).
- If tests fail or behavior drifts from the spec, loop back, diagnose root causes efficiently, and re-verify.
