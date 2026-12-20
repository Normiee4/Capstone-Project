# Module Registry Specification (v1)

- **Status:** `Implemented`
- **Module / Domain:** `ModuleRegistry` (Zentra iPaaS)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** Ifixz has scattered standalone systems for inventory, CRM, accounting, sales, and operations.
- **Solution:** Build an integration platform as a service (iPaaS) where Ifixz can integrate external systems via API or Webhook, and/or create pocketed native systems inside the software and migrate their existing data via file imports.
- **Use Case:** Register native or external modules inside Zentra iPaaS, define their record schemas and pipeline validation rules, ingest migrated records (JSON or CSV), and surface role-scoped overview dashboards and integration hub status.

---

## 2. User Stories

1. **View Module Status (`super_admin`):** See both `active` and `inactive` modules across all departments, including external connection status.
2. **Register Modules (`super_admin`):** Create modules in the Module Registry with metadata, integration type (`native` | `external`), field schema, and optional initial data import.
3. **Module Workspace & Migrated Data:** Provide an overview dashboard and a records management API per module backed by data migrated during registration or subsequent imports.
4. **Department Head Dashboard (`dept_head`):** Overview endpoint returns whole-department statistics and KPI metrics for modules belonging to the user's department.
5. **Employee Dashboard (`employee`):** Overview endpoint returns personal tasks, bandwidth, and performance metrics for their department's module(s) and own records.
6. **Module Registration Fields & Schema (`super_admin`):**
   - `name` (Module Name)
   - `address_key` (unique slug/identifier, e.g. `purchasing-po`)
   - `department_id` (Owning Department)
   - `aggregate_record` (main record identifier label, e.g. `PO Number`)
   - `description` (nullable text)
   - `type`: `native` (created inside Zentra) | `external` (connected via API or Webhook, with `connection_config` & `connection_status`)
   - `status`: `active` | `inactive` (default `active`)
   - `fields` schema definitions:
     - `field_name` (string, unique per module)
     - `field_type`: `int` | `amount` | `text` | `date` | `status`
     - `is_required` (boolean, default `false`)
     - `enum_options` (JSON array of allowed values; required when `field_type === 'status'`)
7. **Pipeline Rules Validation (`super_admin`):** Define validation rules per module (`required`, `min`, `max`, `regex`, `in`) and run/validate incoming records through the pipeline.

---

## 3. Data Model & Schema

### `modules`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `module_id` | `bigint` | PK, auto-increment | |
| `department_id` | `foreignId` | FK -> `departments.department_id`, cascade on delete | Owning department |
| `name` | `string(150)` | required | Display name |
| `address_key` | `string(100)` | unique | URL-safe identifier / slug |
| `aggregate_record` | `string(150)` | required | Main tracked record label |
| `description` | `text` | nullable | |
| `type` | `enum('native', 'external')` | default `'native'` | |
| `status` | `enum('active', 'inactive')` | default `'active'` | |
| `connection_status` | `enum('connected', 'disconnected', 'pending', 'n/a')` | default `'n/a'` | Integration Hub status (`n/a` for `native`) |
| `connection_config` | `json` | nullable | Mode (`api`\|`webhook`), endpoint URL, etc. URLs can hold a secret token, so the API returns them as `https://host/********` for every role. Sending that value back keeps the saved URL |
| `created_by` | `foreignId` | nullable, FK -> `users.id`, null on delete | |
| `timestamps` | | | |

### `module_fields`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `field_id` | `bigint` | PK, auto-increment | |
| `module_id` | `foreignId` | FK -> `modules.module_id`, cascade on delete | |
| `field_name` | `string(100)` | unique with `module_id` | |
| `field_type` | `enum('int', 'amount', 'text', 'date', 'status')` | required | |
| `is_required` | `boolean` | default `false` | |
| `enum_options` | `json` | nullable | Allowed values when `field_type === 'status'` |
| `sort_order` | `unsignedInteger` | default `0` | |
| `timestamps` | | | |

### `module_pipeline_rules`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `rule_id` | `bigint` | PK, auto-increment | |
| `module_id` | `foreignId` | FK -> `modules.module_id`, cascade on delete | |
| `field_name` | `string(100)` | required | Target field in module schema |
| `rule_type` | `enum('required', 'min', 'max', 'regex', 'in')` | required | |
| `rule_value` | `string` | nullable | Threshold, pattern, or comma-separated list |
| `error_message` | `string` | nullable | Custom validation failure message |
| `is_active` | `boolean` | default `true` | |
| `timestamps` | | | |

### `module_records`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `record_id` | `bigint` | PK, auto-increment | |
| `module_id` | `foreignId` | FK -> `modules.module_id`, cascade on delete | |
| `department_id` | `foreignId` | FK -> `departments.department_id`, cascade on delete | Mirrors owning module's department |
| `assigned_to` | `foreignId` | nullable, FK -> `users.id`, null on delete | Owner/assignee for `employee` `own` scope |
| `aggregate_key` | `string(150)` | nullable, index | Value of the module's aggregate record (e.g. `PO-1001`) |
| `status` | `enum('open', 'in_progress', 'completed', 'approved', 'archived')` | default `'open'` | Workflow status for KPIs |
| `payload` | `json` | required | Dynamic fields matching `module_fields` |
| `source` | `enum('manual', 'import', 'api', 'webhook')` | default `'manual'` | Origin of record |
| `timestamps` | | | |

---

## 4. Roles, Permissions & Authorization

| Role | Capabilities | Scope |
| --- | --- | --- |
| `super_admin` | Full CRUD on modules (`modules.manage`), activate/deactivate modules, configure pipeline rules (`pipeline.run`), view Integration Hub & all overview stats (`monitoring.view`), manage all module records (`records.*`) | `all` |
| `dept_head` | View department modules (`monitoring.view`), view department KPI overview, view/create/update/approve department module records, run pipeline validation on department modules (`pipeline.run`) | `department` |
| `employee` | View active modules in their department (`monitoring.view`), view personal KPI/tasks/bandwidth/performance overview, view/create/update own assigned records (`records.*` with `own` scope) | `department` / `own` |

---

## 5. API Endpoints & Contracts (`/api/v1`, `auth:sanctum` + `user.active`)

### Module Registry & Overview
| Method | Endpoint | Authorization | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/v1/modules` | Authenticated | List modules (`super_admin`: all active/inactive; `dept_head`/`employee`: own department modules; optional `?status=active\|inactive` filter) |
| `GET` | `/api/v1/modules/overview` | `can:monitoring.view` | Role-aware dashboard KPIs (`super_admin`: module & integration hub counts; `dept_head`: department totals & completion rate; `employee`: personal tasks, bandwidth, performance) |
| `POST` | `/api/v1/modules` | `can:modules.manage` | Register module with fields schema and optional `records` array or CSV `import_file` (`201`) |
| `GET` | `/api/v1/modules/{module}` | Authenticated + dept check | Show module with `fields`, `pipeline_rules`, and `department` |
| `PUT` | `/api/v1/modules/{module}` | `can:modules.manage` | Update module metadata, connection config, and/or replace `fields` schema |
| `PATCH` | `/api/v1/modules/{module}/status` | `can:modules.manage` | Activate or deactivate module (`status`: `active` \| `inactive`) |
| `DELETE` | `/api/v1/modules/{module}` | `can:modules.manage` | Delete module |

### Pipeline Validation & Data Import
| Method | Endpoint | Authorization | Purpose |
| --- | --- | --- | --- |
| `PUT` | `/api/v1/modules/{module}/pipeline-rules` | `can:modules.manage` | Define/replace pipeline validation rules for a module |
| `POST` | `/api/v1/modules/{module}/pipeline/validate` | `can:pipeline.run` + dept check | Clean and validate a batch of `records` or a CSV `import_file` without persisting (`200` with `valid_count`, `invalid_count`, `duplicate_count`, `valid_rows`, `errors`) |
| `POST` | `/api/v1/modules/{module}/import` | `can:modules.manage` or (`can:records.create` + dept check) | Import `records` JSON array or CSV `import_file` through cleaning, schema and pipeline validation into `module_records`. Valid rows are saved and rejected rows returned (`201` with `imported_count`, `rejected_count`, `duplicate_count`, `errors`; `422` if no row is valid) |

#### Cleaning rules
The Laravel importer cleans values by field type before validating. A value it cannot repair with certainty is rejected with a reason.

- **All strings:** trim, collapse spaces, convert Excel's Windows-1252 text to UTF-8. `N/A`, `NA`, `null`, `none`, `nan`, `-` and `--` become empty.
- **`int`, `amount`:** remove thousands commas, and `₱`, `PHP` or `P` from amounts.
- **`date`:** saved as `YYYY-MM-DD`. Slash dates are read day first; `12/25/2026` is rejected.
- **`status`:** fix casing, spacing, one wrong letter or swapped letters, only when exactly one option matches.
- **Duplicates:** rows identical after cleaning are removed within one file. Existing records are not compared, so importing a file twice saves it twice.
- Registering a module with data is stricter: one bad row stops its import.

#### Automatic sync
`modules:sync --due` runs every minute and syncs each `active`, `connected`, `external` module on its `connection_config.sync_interval` (`15m`, `1h`; anything unreadable means 15 minutes). `php artisan modules:sync` syncs all of them at once.

- Only modules whose `endpoint` starts with `BITRIX24_WEBHOOK_URL` are synced. Their deals come from Order Tracking's Bitrix24 poll, so `BITRIX24_IMPORT_FROM` applies.
- Only fields defined on the module are filled, matched by name:
  - From Order Tracking: `id`, `title`, `price` (sum of the item lines), `quantity`, `items`.
  - Client: `client_name`, `client_contact`, `client_phone`, `client_email`, `client_address`.
  - `sales_agent`: the deal's responsible person. The webhook needs the `user_brief` permission; without it this field is left unchanged and a warning is logged.
  - Any other deal field by its Bitrix24 label, such as `supplier_name`, `supplier_po_number` or `payment_terms`. Files, users and links to other CRM records are not copied.
- Each deal is added once, with `source = 'api'` and the deal number as `aggregate_key`. Later syncs update the fields above from Bitrix24, so manual edits to them are replaced. Workflow status, other fields, archived records and imported records are not changed.
- The scheduler must be running: `php artisan schedule:work` locally, or a cron entry for `schedule:run` on a server.

### Module Records Management
| Method | Endpoint | Authorization | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/v1/modules/{module}/records` | `can:records.view` + scope | Paginated records (`super_admin`: all; `dept_head`: module in own dept; `employee`: `assigned_to === user.id`) |
| `POST` | `/api/v1/modules/{module}/records` | `can:records.create` + dept check | Create single record validated against module schema + pipeline rules (`201`) |
| `PUT` | `/api/v1/modules/{module}/records/{record}` | `can:records.update` + scope | Update record payload/status (`employee` restricted to own assigned records) |
| `PATCH` | `/api/v1/modules/{module}/records/{record}/archive` | `can:records.archive` + scope | Archive a record (`status = 'archived'`) |

---

## 6. Rules & Methodology

- **20/80 Principle:** Keep v1 simple—store dynamic module records as validated JSON payloads with schema & pipeline rule definitions in relational tables rather than dynamically generating SQL tables per module.
- **SDD -> TDD Order:**
  1. Finalize this `SPEC.md`.
  2. Write failing feature tests covering module registration, RBAC scoping, pipeline validation, file/JSON import, record management, and role-based overview dashboards.
  3. Implement migrations, models, services, requests, resources, controllers, and routes until all tests pass.

---

## 7. Verification & Test Cases

- [x] `super_admin` can register `native` and `external` modules with typed fields (`int`, `amount`, `text`, `date`, `status` with `enum_options`), list active/inactive modules, update, toggle status, and delete.
- [x] `dept_head` and `employee` cannot create, update, toggle status, delete modules, or edit pipeline rules (`403`), and can only view modules in their own department.
- [x] Pipeline validation rules (`required`, `min`, `max`, `regex`, `in`) and field types (`int`, `amount`, `text`, `date`, `status`) reject invalid records with structured row/field errors and accept valid ones.
- [x] CSV file import and JSON bulk import migrate records into `module_records` with `source = 'import'`.
- [x] Module records respect `super_admin` (`all`), `dept_head` (`department`), and `employee` (`own`) scopes.
- [x] `/api/v1/modules/overview` returns role-appropriate KPIs for `super_admin`, `dept_head`, and `employee`.
- [x] Run `php artisan test` with zero failures.
