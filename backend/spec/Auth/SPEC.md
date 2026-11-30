# Auth, Roles & Permissions Specification

- **Status:** `Implemented`
- **Module / Domain:** `IAM` (`Auth`, `Roles`, `Permissions`, `Users`)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** Zentra iPaaS serves multiple departments and organizational tiers (`super_admin`, `dept_head`, `employee`). The backend needs secure token-based authentication, account lifecycle enforcement, password reset workflows, and fine-grained Role-Based Access Control (RBAC) with record/department scoping.
- **Solution:** Implement Sanctum-backed short-lived access tokens with rotating refresh tokens, active-account middleware, administrator-mediated password resets, and a `(role, action, scope)` permission model enforced via Laravel Gates and controller guardrails.
- **Use Case:** Authenticate users into Zentra iPaaS, issue and refresh session tokens, enforce account status (`active`, `invited`, `suspended`), and authorize API actions across all, department, or own scopes.

---

## 2. User Stories

1. **Login & Token Issuance:** As a user with an `active` account, I want to log in with my email and password so that I receive an access token, a refresh token, and my user profile with role and permitted actions.
2. **Token Refresh:** As an authenticated client, I want to exchange a valid `refresh_token` for a new `access_token` and rotated `refresh_token` without re-entering credentials.
3. **Logout:** As an authenticated user, I want to log out so my current access token and refresh token(s) are revoked.
4. **Current Profile:** As an authenticated user, I want to fetch my own profile, role, department, and action list via `/api/v1/auth/me`.
5. **Password Reset:** As a user who forgot their password, I want to request a password reset (notifying `super_admin`s) and reset my password using a valid reset token, revoking all existing API tokens.
6. **User & Access Governance:** As a `super_admin`, I want full CRUD and password-reset link dispatch over users across all departments, while preventing self-deletion and deletion of the last `super_admin`.
7. **Department-Scoped Management:** As a `dept_head`, I want to view, invite/create, update, and enable/disable `employee` accounts within my own department only, without changing their role or department.

---

## 3. Data Model & Schema

### Tables

#### `departments`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `department_id` | `bigint` | PK, auto-increment | |
| `department_name` | `string` | | |
| `department_description` | `text` | nullable | |
| `department_head` | `string` | nullable | |
| `department_status` | `string` | | |

#### `roles`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `role_id` | `bigint` | PK, auto-increment | |
| `role_name` | `string(100)` | unique | `super_admin`, `dept_head`, `employee` |
| `role_description` | `text` | nullable | |
| `role_status` | `enum('active', 'inactive')` | default `'active'` | Inactive roles fail all `hasAction()` checks |

#### `permissions`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `permission_id` | `bigint` | PK, auto-increment | |
| `role_id` | `foreignId` | FK -> `roles.role_id`, cascade on delete | |
| `action` | `string(100)` | unique with `role_id` (`permissions_role_action_unique`) | Defined in `App\Support\Action` |
| `scope` | `enum('all', 'department', 'own')` | default `'department'` | Determines target breadth |

#### `users`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `id` | `bigint` | PK, auto-increment | |
| `name` | `string` | | |
| `email` | `string` | unique | |
| `password` | `string` | hashed | Hidden from serialization |
| `status` | `enum('invited', 'active', 'suspended')` | default `'active'` | Only `active` users may authenticate/access API |
| `role_id` | `foreignId` | nullable, FK -> `roles.role_id`, null on delete | |
| `department_id` | `foreignId` | nullable, FK -> `departments.department_id`, null on delete | |
| `invited_at` | `timestamp` | nullable | |
| `last_login_at` | `timestamp` | nullable | Updated on successful login |

### Relationships
- `User` belongsTo `Role` (`role_id`) and `Department` (`department_id`).
- `Role` hasMany `Permission` (`role_id`) and `User` (`role_id`).
- `Department` hasMany `User` (`department_id`).

---

## 4. Roles, Permissions & Authorization

### Action Catalog (`App\Support\Action`)
- **User & Access Governance:** `users.view`, `users.invite`, `users.create`, `users.update`, `users.reset_password`, `users.disable`, `users.archive`, `users.delete`, `roles.assign`, `permissions.manage`, `audit.view`
- **Workspace Operations:** `modules.manage`, `pipeline.run`, `backups.manage`, `monitoring.view`
- **Business Records:** `records.view`, `records.create`, `records.update`, `records.archive`, `records.approve`

### Seeded Role-Permission Matrix (`RoleSeeder` & `PermissionSeeder`)

| Role | Granted Actions | Scope |
| --- | --- | --- |
| `super_admin` | `users.view`, `users.invite`, `users.create`, `users.update`, `users.reset_password`, `users.disable`, `users.archive`, `users.delete`, `roles.assign`, `permissions.manage`, `audit.view` | `all` |
| `dept_head` | `users.view`, `users.invite`, `users.update`, `users.disable` | `department` |
| `dept_head` | `modules.manage`, `pipeline.run`, `backups.manage`, `monitoring.view` | `all` |
| `employee` | `monitoring.view` | `department` |
| `employee` | `records.view`, `records.create`, `records.update`, `records.archive`, `records.approve` | `own` |

### Gate & Scope Resolution (`AppServiceProvider` & `User::hasAction()`)
1. Every constant in `Action::all()` is registered as a Laravel `Gate` accepting `(User $user, ?Model $target = null)`.
2. `User::hasAction(string $action, ?Model $target = null)`:
   - Returns `false` if the user has no role or `role_status !== 'active'`.
   - Looks up the permission grant for `$action` on `$user->role->permissions`. Returns `false` if missing.
   - If `scope === 'all'` or `$target === null`, returns `true`.
   - If `scope === 'own'`, returns `(int) $this->getKey() === (int) $target->getKey()`.
   - Otherwise (`scope === 'department'`), returns `$this->department_id !== null && $this->department_id === $target->department_id`.

### Middleware & Controller Guardrails
- **`EnsureUserIsActive` (`user.active`):** Rejects unauthenticated or non-`active` users with `403` (`"Account is not active."`).
- **Rate Limiting:**
  - `login` limiter: `5` requests/minute keyed by `email|ip`.
  - `api` limiter: `60` requests/minute keyed by `user_id` or `ip`.
- **`UserController` Guardrails:**
  - `index`: Non-`super_admin` actors are filtered to `employee` users in their own `department_id`.
  - `store` (`guardProvisioning`): Actors without `users.create` may only provision `employee` accounts in their own `department_id` (`403` otherwise).
  - `update` (`guardUpdate`): Actors without `roles.assign` may only update `employee` targets, cannot change `role_id` or `department_id`, and may only set `status` to `active` or `suspended`.
  - `destroy` (`guardDelete`): Actors cannot delete their own account, and the last `super_admin` cannot be deleted (`403`).

---

## 5. API Endpoints & Contracts

### Public / Rate-Limited Auth Endpoints (`/api/v1`, `throttle:login`)

| Method | Endpoint | Request Validation | Behavior & Response |
| --- | --- | --- | --- |
| `POST` | `/api/v1/auth/login` | `email` (required, email), `password` (required, string) | Verifies hashed password & `status === 'active'`; updates `last_login_at`; logs `login.success` / `login.failure` / `login.blocked`. Returns `200` with `{ user, access_token, refresh_token, expires_in }` (`access_token` TTL: 15 min, `refresh_token` TTL: 30 days). |
| `POST` | `/api/v1/auth/refresh` | `refresh_token` (required, string) | Validates token `name === 'refresh-token'`, `issue-access-token` ability, non-expired, and `active` user. Deletes old refresh token, logs `token.refreshed`, and issues rotated token pair. |
| `POST` | `/api/v1/auth/password-reset-request` | `email` (required, email) | If user exists, notifies all `super_admin` users (`PasswordResetRequested`) and logs `password.reset.requested`. Always returns generic `200` message. |
| `POST` | `/api/v1/auth/reset-password` | `email` (required, email), `token` (required), `password` (required, min:8, confirmed) | Resets password, revokes all user tokens, logs `password.reset.completed`, returns `200` (or `422` on invalid token/status). |

### Protected Endpoints (`/api/v1`, `auth:sanctum` + `user.active`)

| Method | Endpoint | Gate Middleware | Notes |
| --- | --- | --- | --- |
| `POST` | `/api/v1/auth/logout` | — | Deletes current access token and specified `refresh_token` (or all refresh tokens if omitted); logs `logout`. |
| `GET` | `/api/v1/auth/me` | — | Returns `UserResource` (`id`, `name`, `email`, `status`, `role`, `department`, `actions`, `last_login_at`). |
| `GET` | `/api/v1/users` | `can:users.view` | Paginated list (15/page) via `UserResource`. |
| `POST` | `/api/v1/users` | `can:users.create` | Creates user (`201`), logs `user.created`, enforces `guardProvisioning`. |
| `GET` | `/api/v1/users/{user}` | `can:users.view,user` | Returns `UserResource` for target user. |
| `PUT` | `/api/v1/users/{user}` | `can:users.update,user` | Updates user, logs `user.updated`, enforces `guardUpdate`. |
| `DELETE` | `/api/v1/users/{user}` | `can:users.delete,user` | Deletes user, logs `user.deleted`, enforces `guardDelete`. |
| `POST` | `/api/v1/users/{user}/password-reset` | `can:users.reset_password,user` | Sends password reset link (`PasswordResetService::sendLink`) and logs `password.reset.link_sent`. |

---

## 6. Implementation Plan (Reference Architecture)

1. **Data Layer:** Migrations (`departments`, `roles`, `users`, `permissions`, `personal_access_tokens`), Eloquent models (`User`, `Role`, `Permission`, `Department`), factories, `RoleSeeder`, `PermissionSeeder`.
2. **Application Layer:** `AuthService`, `PasswordResetService`, `UserService`, `AuditService`, `PasswordResetRequested` notification.
3. **Middleware & Authorization:** `Action` catalog, `AppServiceProvider` gate definitions & rate limiters, `EnsureUserIsActive` middleware, `UserController` guardrails.
4. **Client / HTTP Layer:** `AuthController`, `PasswordResetController`, `UserController`, FormRequests (`LoginRequest`, `RefreshTokenRequest`, `RequestPasswordResetRequest`, `ResetPasswordRequest`, `StoreUserRequest`, `UpdateUserRequest`), `UserResource`, `routes/api.php`.

---

## 7. Rules & Methodology

- Keep token separation strict: `access-token` (`['*']`, 15 min) vs `refresh-token` (`['issue-access-token']`, 30 days) checked by both token name and ability.
- All security-sensitive events (`login.*`, `logout`, `token.refreshed`, `password.reset.*`, `user.*`) must be recorded via `AuditService`.
- Any future changes to auth, roles, or permissions must update this `SPEC.md` first, add/update tests, and then implement.

---

## 8. Verification & Test Cases

### Existing Test Suites
- `tests/Feature/Auth/AuthRoutesTest.php`
- `tests/Feature/Auth/LoginTest.php`
- `tests/Feature/Auth/RefreshTokenTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `tests/Feature/IAM/UserAuthorizationTest.php`

### Verification Command
```sh
php artisan test
```
