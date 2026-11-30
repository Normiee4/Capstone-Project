# Module Registry Specification

- **Status:** `Draft`
- **Module / Domain:** `ModuleRegistry` (Zentra iPaaS)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** Ifixz has scattered standalone systems for inventory, CRM, accounting, sales, and operations.
- **Solution:** Build an integration platform as a service (iPaaS) where Ifixz can integrate external systems via API or Webhook, and/or create pocketed native systems inside the software and migrate their existing data via file imports.
- **Use Case:** Integrate external systems or create pocketed native systems inside Zentra iPaaS, paired with an Integration Hub to monitor the connection status of integrated external software/systems.

---

## 2. User Stories

1. **View Module Status:** As a `super_admin`, I should see which modules are active and which are inactive.
2. **Register Modules:** As a `super_admin`, I will be the one to create active modules by registering them in the Module Registry.
3. **Module Workspace & Migrated Data:** I expect the Module Registry to provide an overview dashboard per employee and a management page for its records, using the data migrated during file import when registering a module.
4. **Department Head Dashboard:** As a `dept_head`, my dashboard overview should display whole-department statistics and KPI metrics.
5. **Employee Dashboard:** As an `employee`, my dashboard overview should display my tasks, my bandwidth, and my performance.
6. **Module Registration Fields & Schema:** As a `super_admin`, when registering a module I should be able to configure:
   - **Module Name**
   - **Address Key** (unique identifier/slug)
   - **Owning Department**
   - **Aggregate Record** (main record to track, e.g., Purchasing Dept = `PO Number` / Purchase Order Number ID)
   - **Description**
   - **Integration Type (`native` | `external`):**
     - `native`: Created inside Zentra iPaaS.
     - `external`: Connected via API or Webhook.
   - **Schema & Data Ingestion:** Either import a file to match company records schema (processed through an ETL pipeline) or define the schema manually by specifying fields and their types:
     - `int` -> number
     - `amount` -> float / decimal
     - `text` -> string / varchar
     - `date` -> date
     - `status` -> enum (predefined allowed values)
7. **Pipeline Rules Validation:** As a `super_admin`, after a module is created I should be able to define pipeline validation rules for it, and have a pipeline tool available in my workspace account.

---

## 3. Data Model & Schema (Planned)

### Core Entities
- **`modules`**: Stores registered module metadata (`name`, `address_key`, `department_id`, `aggregate_record`, `description`, `type` [`native` | `external`], `status` [`active` | `inactive`], connection config/status for external integrations).
- **`module_schemas` / `module_fields`**: Stores user-defined or ETL-inferred field definitions (`field_name`, `field_type` [`int` | `amount` | `text` | `date` | `status`], enum options when `status`).
- **`pipeline_rules`**: Stores validation rules attached to a module for ETL/file import and record ingestion.

---

## 4. Roles, Permissions & Authorization

| Role | Capabilities | Scope |
| --- | --- | --- |
| `super_admin` | Create, edit, activate/deactivate, and delete modules; define pipeline validation rules per module | `all` |
| `dept_head` | View whole-scope KPI metrics and stats for their department; view their department's module | `department` |
| `employee` | View their own module only; access their own personal KPIs to track | `own` / `department` |

---

## 5. Implementation Plan

Build incrementally by layer:
1. **Data Layer:** Define the data model for creating, activating/deactivating, and editing modules. Create migrations and factories for Module Registry.
2. **Application Layer:** Implement services for module registration, ETL/file import schema matching, and pipeline validation rules.
3. **Middleware & Authorization:** Add middleware and gates for permissions and authorization (`modules.manage`, `pipeline.run`, `monitoring.view`, `records.*`).
4. **Client / HTTP Layer:** Create `Controller`, `FormRequest`, and `Resource` classes, and register `/api/v1/...` routes.

---

## 6. Rules & Methodology

- **20/80 Principle:** For initial implementation, keep it simple—do the 20% of work that delivers 80% of the expected outcome.
- **SDD -> TDD Order:**
  1. Write the spec documentation first.
  2. Write tests matching the spec.
  3. Implement the code last.

---

## 7. Verification & Test Cases

### Audit & Test Loop
- Audit all implemented tasks against this `SPEC.md`.
- Run the test suite (`php artisan test`).
- If there are errors or spec drift, loop back, audit the tasks and implementation efficiently, and focus only on root causes before re-verifying.
