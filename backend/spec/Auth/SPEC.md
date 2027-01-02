# Auth, Roles & Permissions Specification

- **Status:** `Implemented` (the Order Tracking extension in Section 4A is `Draft`: spec updated, not yet implemented)
- **Version:** `v1.4` (modified: deal handlers for Order Tracking; see Revision History)
- **Module / Domain:** `IAM` (`Auth`, `Roles`, `Permissions`, `Users`)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## Revision History

| Version | Change | Sections |
| --- | --- | --- |
| v1.5 | **Modified (2027-01-02).** The seeded role-permission matrix now matches `PermissionSeeder`, which the app and the QA cases already follow. `super_admin` also holds `modules.manage`, `pipeline.run`, `backups.manage`, `monitoring.view` and every `records.*` action at `all`. `dept_head` has no `modules.manage`, and holds `pipeline.run`, `backups.manage`, `monitoring.view` and every `records.*` action at `department`. `employee` holds `records.view` at `department` (Module ETL ME-01). No code changes. | 4 |
| v1.4 | **Modified (2026-12-26). Breaking.** Deal handlers for Order Tracking (`OrderTracking/deal-handlers.md`, v7.5). The `own` rule of `tracking.act` on a saved `DealStage` also requires the stage's `handler_user_id` to be the user, so an employee works on a deal only while handling it. Checks on an unsaved `DealStage` (no deal) are unchanged. `department` is unchanged. AU-17 and AU-18 are added. | 4A, 8 |
| v1.3 | **Modified (2026-12-21). Breaking.** Department access for Order Tracking (`OrderTracking/department-access.md`, v7.2). `departments` gains `stage`. New action `tracking.stage.move`. `dept_head` acts, approves and moves only on their department's stage (scope `department`); `employee` keeps `tracking.act` (`own`, through an assignment) and loses `tracking.stage.approve`; `super_admin` keeps `tracking.view`, `tracking.import.retry` and `tracking.assign` only. Section 4A gains the `department` rule for `DealStage`. AU-07 is restated; AU-13 to AU-16 are added. | 3, 4, 4A, 8 |
| v1.2 | **Modified.** Added the Order Tracking extension: six `tracking.*` actions, seeded permission rows, scope resolution for deals and stages (Section 4A), stage assignment management (`tracking.assign`), user story 8 and acceptance tests AU-01 to AU-12. | 2, 3, 4, 4A, 5, 6, 7, 8 |
| v1.1 | Previous version (implemented): authentication, token refresh, password reset, role-based permissions and user management. | all |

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
8. **Order Tracking Access (Draft):** As a `super_admin` or `dept_head`, I want to assign `employee` users to Order Tracking stages so that each employee acts only on the stage they are responsible for. As an `employee`, I want to act on my assigned stage(s) and view the other stages read-only. As a Sales `employee` (no stage assignment), I want to see only the deals I won.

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
| `stage` | `enum` of the eight Order Tracking stage keys | nullable, unique (v1.3) | The Order Tracking stage this department owns; `null` for none. See `OrderTracking/department-access.md` |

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

### Cross-module reference (Draft)
- **`stage_assignments`** (`user_id`, `stage`; unique together) is **owned by Order Tracking** and defined in `OrderTracking/data-model.md` (Section 3). IAM does not store it. IAM only defines the `tracking.*` actions and how their scopes are resolved (Section 4A). Deleting a user cascades to their assignments.

---

## 4. Roles, Permissions & Authorization

### Action Catalog (`App\Support\Action`)
- **User & Access Governance:** `users.view`, `users.invite`, `users.create`, `users.update`, `users.reset_password`, `users.disable`, `users.archive`, `users.delete`, `roles.assign`, `permissions.manage`, `audit.view`
- **Workspace Operations:** `modules.manage`, `pipeline.run`, `backups.manage`, `monitoring.view`
- **Business Records:** `records.view`, `records.create`, `records.update`, `records.archive`, `records.approve`
- **Order Tracking (Draft):** `tracking.view`, `tracking.act`, `tracking.stage.approve`, `tracking.stage.move` (v1.3), `tracking.approve_process`, `tracking.import.retry`, `tracking.assign`

### Seeded Role-Permission Matrix (`RoleSeeder` & `PermissionSeeder`)

| Role | Granted Actions | Scope |
| --- | --- | --- |
| `super_admin` | `users.view`, `users.invite`, `users.create`, `users.update`, `users.reset_password`, `users.disable`, `users.archive`, `users.delete`, `roles.assign`, `permissions.manage`, `audit.view` | `all` |
| `super_admin` | `modules.manage`, `pipeline.run`, `backups.manage`, `monitoring.view` | `all` (v1.5) |
| `super_admin` | `records.view`, `records.create`, `records.update`, `records.archive`, `records.approve` | `all` (v1.5) |
| `dept_head` | `users.view`, `users.invite`, `users.update`, `users.disable` | `department` |
| `dept_head` | `pipeline.run`, `backups.manage`, `monitoring.view` | `department` (v1.5: no `modules.manage`) |
| `dept_head` | `records.view`, `records.create`, `records.update`, `records.archive`, `records.approve` | `department` (v1.5) |
| `employee` | `monitoring.view`, `records.view` | `department` (v1.5: `records.view` was `own`) |
| `employee` | `records.create`, `records.update`, `records.archive`, `records.approve` | `own` |
| `super_admin` | `tracking.view`, `tracking.import.retry`, `tracking.assign` | `all` (v1.3: no stage work in Order Tracking) |
| `dept_head` | `tracking.view`, `tracking.approve_process`, `tracking.import.retry` | `all` |
| `dept_head` | `tracking.act`, `tracking.stage.approve`, `tracking.stage.move`, `tracking.assign` | `department` (v1.3) |
| `employee` | `tracking.view`, `tracking.act` | `own` (v1.3: no `tracking.stage.approve`) |

The last four rows are the Order Tracking additions (Draft). Sales employees are ordinary `employee` users with no stage assignment; the `own` rules in Section 4A are what limit them.

### Gate & Scope Resolution (`AppServiceProvider` & `User::hasAction()`)
1. Every constant in `Action::all()` is registered as a Laravel `Gate` accepting `(User $user, ?Model $target = null)`.
2. `User::hasAction(string $action, ?Model $target = null)`:
   - Returns `false` if the user has no role or `role_status !== 'active'`.
   - Looks up the permission grant for `$action` on `$user->role->permissions`. Returns `false` if missing.
   - If `scope === 'all'` or `$target === null`, returns `true`.
   - If `scope === 'own'`, returns `(int) $this->getKey() === (int) $target->getKey()`.
   - Otherwise (`scope === 'department'`), returns `$this->department_id !== null && $this->department_id === $target->department_id`.

### 4A. Scope Resolution for Order Tracking Actions (Draft)

**Why this section exists.** The default `own` rule compares the user's key with the target's key. That is correct for `User` targets but wrong for a `Deal` (a deal's id is unrelated to a user's id). The default `department` rule needs a `department_id` on the target, which deals do not have. So `tracking.*` actions need their own resolution.

**Contract.** Introduce an interface (name proposed: `App\Support\ScopeResolvable`) with `resolveScope(User $user, string $action, string $scope): bool`. In `User::hasAction()`, after the grant lookup and the `all` / `$target === null` checks, **if `$target` implements the contract, return `$target->resolveScope(...)`**; otherwise the existing rules apply unchanged.

**Targets and rules** (the implementing models are defined in `OrderTracking/data-model.md`):

| Action | Target | `all` | `own` |
| --- | --- | --- | --- |
| `tracking.view` | `Deal` | `true` | `true` if `deals.sales_owner_user_id` equals the user's id, **or** the user has at least one `stage_assignments` row (stage staff view every deal, read-only) |
| `tracking.act` | `DealStage` | `true` | `true` only if the user has a `stage_assignments` row for that `DealStage`'s `stage`, and (v1.4) for a saved `DealStage` its `handler_user_id` is the user. v1.3: `department` is `true` only if the user's department `stage` equals the `DealStage`'s `stage`, whoever the handler is |
| `tracking.stage.approve`, `tracking.stage.move` (v1.3) | `DealStage` | `true` | never granted with `own`. `department`: `true` only if the user's department `stage` equals the `DealStage`'s `stage` |
| `tracking.approve_process`, `tracking.import.retry` | none or `Deal` | `true` | `false` (never granted with `own`) |
| `tracking.assign` | `User` (the employee being assigned) | `true` | default rules apply: `department` = same `department_id`; the target must have the `employee` role |

- **Fail closed:** for the `tracking.*` actions, any other scope returns `false`, including `department` on `tracking.view`, and `own` on `tracking.stage.approve` and `tracking.stage.move`. A user with no department, or whose department has no `stage`, never passes a `department` check.
- **Null target:** `hasAction('tracking.act')` with no target returns `true` for any granted scope (existing rule). Route middleware such as `can:tracking.act` is therefore **not enough**. Controllers MUST resolve the `DealStage` (or `Deal`) and re-check with it as the target before acting. List endpoints (`GET /deals`) must filter the query by the same rules instead of authorizing each row.
- **Heads** (`department`) do not need stage assignments for their own stage. Since v1.3 no role holds `all` on `tracking.act`, `tracking.stage.approve` or `tracking.stage.move`.
- **Assigning stages:** only `tracking.assign` may create or remove `stage_assignments`. A `dept_head` can assign only `employee` users in their own department; `super_admin` can assign any `employee`. An employee may be assigned only to their own department's `stage` (v1.3). Every change is audited as `tracking.assignment.updated`.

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

> **Order Tracking endpoints** (including stage assignment management) are defined in `OrderTracking/api.md` (Section 5). They use the `tracking.*` actions above. `GET /api/v1/auth/me` already returns the user's `actions`, so the new actions appear there with no change.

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

1. **Data Layer:** Migrations (`departments`, `roles`, `users`, `permissions`, `personal_access_tokens`), Eloquent models (`User`, `Role`, `Permission`, `Department`), factories, `RoleSeeder`, `PermissionSeeder`. *(Draft addition: `PermissionSeeder` gains the `tracking.*` rows from Section 4.)*
2. **Application Layer:** `AuthService`, `PasswordResetService`, `UserService`, `AuditService`, `PasswordResetRequested` notification.
3. **Middleware & Authorization:** `Action` catalog, `AppServiceProvider` gate definitions & rate limiters, `EnsureUserIsActive` middleware, `UserController` guardrails. *(Draft addition: `tracking.*` constants in `Action`, the `ScopeResolvable` contract, and its delegation step in `User::hasAction()`.)*
4. **Client / HTTP Layer:** `AuthController`, `PasswordResetController`, `UserController`, FormRequests (`LoginRequest`, `RefreshTokenRequest`, `RequestPasswordResetRequest`, `ResetPasswordRequest`, `StoreUserRequest`, `UpdateUserRequest`), `UserResource`, `routes/api.php`.

---

## 7. Rules & Methodology

- Keep token separation strict: `access-token` (`['*']`, 15 min) vs `refresh-token` (`['issue-access-token']`, 30 days) checked by both token name and ability.
- All security-sensitive events (`login.*`, `logout`, `token.refreshed`, `password.reset.*`, `user.*`) must be recorded via `AuditService`.
- Any future changes to auth, roles, or permissions must update this `SPEC.md` first, add/update tests, and then implement.
- Stage assignment changes (`tracking.assignment.updated`) must be recorded via `AuditService`.
- Authorization fails closed: an unknown action or a scope that a rule does not define returns `false`.

---

## 8. Verification & Test Cases

### Existing Test Suites
- `tests/Feature/Auth/AuthRoutesTest.php`
- `tests/Feature/Auth/LoginTest.php`
- `tests/Feature/Auth/RefreshTokenTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `tests/Feature/IAM/UserAuthorizationTest.php`

### Order Tracking Extension (Draft): Acceptance Criteria

| ID | Given | When | Then |
| --- | --- | --- | --- |
| AU-01 | The seeded database | Permissions are read | `tracking.*` rows match the Section 4 matrix for each role |
| AU-02 | An `employee` whose user id equals a deal's id but who does not own it | `hasAction('tracking.view', $deal)` | `false` (resolved by the contract, not by comparing keys) |
| AU-03 | A Sales `employee` with no stage assignments | Views a deal they own, then another deal | `true`, then `false` |
| AU-04 | The same user | `hasAction('tracking.act', $dealStage)` | `false` (no assignment) |
| AU-05 | An `employee` assigned to Purchasing | Acts on the Purchasing `DealStage`, then the Inventory one | `true`, then `false` |
| AU-06 | The same employee | Views any deal | `true` (stage staff view all deals read-only) |
| AU-07 | A `dept_head` and a `super_admin` (restated v1.3) | Call `tracking.view` on any deal | `true` for both. `tracking.approve_process` is `true` for the `dept_head` and `false` for the `super_admin` |
| AU-08 | A `dept_head` | `tracking.assign` on an `employee` in the same department, in another department, and on a non-`employee` | `true`, `false`, `false` |
| AU-09 | An `employee` | Calls `tracking.assign`, `tracking.approve_process` or `tracking.import.retry` | `false` (not granted) |
| AU-10 | Any `tracking.*` action | `hasAction($action)` with a null target | `true` if granted (documents why controllers re-check with a target) |
| AU-11 | A `tracking.*` grant with an undefined scope (for example `department` on `tracking.act`) | Resolved | `false` (fail closed) |
| AU-12 | A stage assignment is created or removed | The change completes | An `AuditService` entry `tracking.assignment.updated` exists |
| AU-13 | The Accounting `dept_head` (v1.3) | `tracking.act`, `tracking.stage.approve` and `tracking.stage.move` on an `accounting` and a `purchasing` `DealStage` | `true` on `accounting`, `false` on `purchasing` |
| AU-14 | A `super_admin` (v1.3) | `tracking.act`, `tracking.stage.approve` and `tracking.stage.move` on any `DealStage` | `false` |
| AU-15 | An `employee` assigned to `inventory` (v1.3) | `tracking.act`, `tracking.stage.approve` and `tracking.stage.move` on an `inventory` `DealStage` | `true`, `false`, `false` |
| AU-16 | A `dept_head` with no department, or whose department has no `stage` (v1.3) | `tracking.act` on any `DealStage` | `false` |
| AU-17 | An `employee` assigned to `delivery` (v1.4) | `tracking.act` on a saved `delivery` `DealStage` with no handler, with another handler, and with the employee as handler | `false`, `false`, `true` |
| AU-18 | The same employee, and the Delivery `dept_head` (v1.4) | `tracking.act` on an unsaved `delivery` `DealStage`; the head on a saved one handled by someone else | `true`; `true` |

Extend `tests/Feature/IAM/UserAuthorizationTest.php` with these cases (or add `tests/Feature/IAM/TrackingScopeTest.php`).

### Verification Command
```sh
php artisan test
```
