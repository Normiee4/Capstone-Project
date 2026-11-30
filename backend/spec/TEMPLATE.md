# `<Module Name>` Specification

- **Status:** `Draft | In Progress | Implemented`
- **Module / Domain:** `<Module Name>`
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** Describe the pain point or gap this module solves.
- **Solution:** Describe the proposed system capability at a high level.
- **Use Case:** Describe the primary workflow inside Zentra iPaaS.

---

## 2. User Stories

1. As a `<role>`, I want `<capability>` so that `<outcome>`.
2. As a `<role>`, I want `<capability>` so that `<outcome>`.

---

## 3. Data Model & Schema

### Entities / Tables

#### `<table_name>`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `id` | `bigint` | PK, auto-increment | |

### Relationships
- `<ModelA>` belongsTo / hasMany `<ModelB>`

---

## 4. Roles, Permissions & Authorization

| Role | Action | Scope | Notes |
| --- | --- | --- | --- |
| `super_admin` | | `all` | |
| `dept_head` | | `department \| all` | |
| `employee` | | `own \| department` | |

### Guardrails
- List controller/service-level authorization rules that go beyond basic gate checks.

---

## 5. API Endpoints & Contracts

| Method | Endpoint | Auth / Middleware | Request | Response |
| --- | --- | --- | --- | --- |
| `GET` | `/api/v1/...` | `auth:sanctum`, `user.active`, `can:...` | Query / Body | `200 OK` |

---

## 6. Implementation Plan

Build incrementally by layer:
1. **Data Layer:** Migrations, models, relationships, factories, seeders.
2. **Application Layer:** Services, business logic, audit logging, notifications.
3. **Middleware & Authorization:** Gates, policies, middleware, controller guardrails.
4. **Client / HTTP Layer:** Form requests, API resources, controllers, routes.

---

## 7. Rules & Methodology

- **20/80 Principle:** For initial implementation, keep it simple—focus on the 20% of work that delivers 80% of the expected outcome.
- **SDD -> TDD Order:**
  1. Write and finalize this `SPEC.md` first.
  2. Write failing feature/unit tests matching the spec.
  3. Implement the code until all tests pass.

---

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [ ] Happy path scenarios covered by feature/unit tests.
- [ ] Validation & error-handling edge cases covered.
- [ ] Authorization / role-scope boundaries verified (`401` / `403`).

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).
- If tests fail or behavior drifts from the spec, loop back, diagnose root causes efficiently, and re-verify.
