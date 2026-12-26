## 3A. Stage dashboards (v7.4, slice J)

The workspace Overview shows a department head and a department employee the few numbers that describe their stage's work. Before v7.4 the Overview counted imported Module Registry records for these roles, which says nothing about the stage a department owns (`department-access.md`).

### Rules

- Every view has at most 4 KPI cards and one "needs action" list of at most 5 deals.
- Every KPI has one formula, written below. The response carries the value and, where the KPI compares, the value of the previous period. The frontend shows the change.
- A KPI is marked `alert` only when it crosses its target. Nothing else is red.
- Heads see the last 30 days, compared with the 30 days before. Employees see their queue now and the last 7 days, compared with the 7 days before. Periods are rolling and end at the request time.
- Deals with status `cancelled` are never counted, except by the Lead CRM `cancelled` KPI.
- Super admins keep the module overview of `ModuleRegistry/SPEC.md`. A head or employee whose department has no stage also keeps it.

### Targets

`config/order_tracking.php` holds two numbers, until iFixz gives a time per stage (Open Item 89):

| Key | Default | Meaning |
| --- | --- | --- |
| `dashboard.target_days` | `2` | A deal should not wait at a stage longer than this |
| `dashboard.sign_off_days` | `1` | A deal should not wait for the head's sign-off longer than this |

### Terms

- **Open at the stage:** the deal is `active` and its stage row has status `in_progress`, `partial` or `returned`, and the deal is not waiting for sign-off. A deal is counted in one of the two, never both.
- **Waiting for sign-off:** the deal is `active` and its stage row is `ready`. For Accounting this also includes a stage that is `in_progress` with a review that is validated, not approved and not on hold, because only the head approves.
- **Waiting since:** for a deal open at the stage, the stage's `started_at`. For a deal waiting for sign-off, the time of the latest `stage_events` row for that deal and stage, other than `comment.added` and `check.failed`; `started_at` when there is none.
- **Work event:** a `stage_events` row other than `comment.added`, `check.failed`, `stage.mirrored`, `stage.claimed`, `stage.released` and `stage.reassigned` (v7.5).
- **Work event:** a `stage_events` row other than `comment.added`, `check.failed` and `stage.mirrored`.
- **Completed deal:** a deal whose Collection stage is `done`. Its completion time is that stage's `completed_at`.

### Operations stage head

For the head of Accounting, Purchasing, Inventory, Technical, Invoicing or Delivery. `S` is the department's stage.

| Key | Label | Value | Detail | Previous | Alert |
| --- | --- | --- | --- | --- | --- |
| `open` | Deals at your stage | Deals open at `S` | "Oldest has waited N days", or none | none | The oldest waited longer than `target_days` |
| `sign_off` | Waiting for your sign-off | Deals waiting for sign-off at `S` | "Oldest has waited N days", or none | none | The oldest waited longer than `sign_off_days` |
| `cycle_time` | Average time at your stage | Mean hours from `started_at` to `completed_at` of `S` rows that are `done` with `completed_at` in the period, one decimal; `null` when there are none | none | Same, previous period | The mean is longer than `target_days` |
| `moved` | Moved on | `S` rows that are `done` with `completed_at` in the period | none | Same, previous period | never |

### Collection head

| Key | Label | Value | Detail | Previous | Alert |
| --- | --- | --- | --- | --- | --- |
| `unpaid` | Unpaid balance | Sum of `unpaid` over the unpaid report (Stage 8) as of today | "Across N invoices" | none | never |
| `overdue` | Overdue balance | The same sum over rows whose `due_date` is before today | "N invoices past due" | none | The value is above zero |
| `collected` | Collected | Sum of `payments.amount` with `paid_at` in the period | none | Same, previous period | never |
| `sign_off` | Ready to close | Deals waiting for sign-off at Collection | "Oldest has waited N days", or none | none | The oldest waited longer than `sign_off_days` |

### Lead CRM head

| Key | Label | Value | Detail | Previous | Alert |
| --- | --- | --- | --- | --- | --- |
| `active` | Deals in progress | Deals with status `active` | none | none | never |
| `won` | Deals won | Deals with `imported_at` in the period | none | Same, previous period | never |
| `completed` | Deals completed | Completed deals with completion time in the period | none | Same, previous period | never |
| `cancelled` | Deals cancelled | `deal.cancelled` events in the period | none | Same, previous period | never |

### Operations stage employee

For an employee of any stage other than Lead CRM. `S` is the department's stage.

| Key | Label | Value | Detail | Previous | Alert |
| --- | --- | --- | --- | --- | --- |
| `mine` | Your deals | Deals open at `S` that the employee handles (v7.5, `deal-handlers.md`) | "Oldest has waited N days", or none | none | The oldest waited longer than `target_days` |
| `unclaimed` | Waiting for someone to claim | Deals open at `S` with no handler (v7.5) | "Oldest has waited N days", or none | none | The oldest waited longer than `target_days` |
| `queue` | Deals to work on | Deals open at `S` | "Oldest has waited N days", or none | none | The oldest waited longer than `target_days` |
| `done` | Your work this week | Distinct deals with a work event at `S` by the employee in the last 7 days | none | Same, the 7 days before | never |
| `mentions` | Mentions of you | Comments that mention the employee, on deals they can view, in the last 7 days | none | none | never |

An employee who is not assigned to `S` gets `assigned: false`, no KPIs and no list. They cannot work on the stage until their head assigns them.

### Lead CRM employee

For a sales employee. "Your deals" are deals with `sales_owner_user_id` equal to the employee.

| Key | Label | Value | Detail | Previous | Alert |
| --- | --- | --- | --- | --- | --- |
| `active` | Your deals in progress | Your deals with status `active` | none | none | never |
| `completed` | Your deals completed | Your completed deals with completion time in the last 30 days | none | Same, the 30 days before | never |
| `unpaid` | Unpaid on your deals | Sum of `unpaid` over unpaid report rows of your deals | "N invoices past due", or none | none | Any of those rows is past due |

### Needs action

Up to 5 deals, the oldest "waiting since" first.

- **Operations stage head and Collection head:** deals open at `S` or waiting for sign-off at `S`.
- **Operations stage employee:** deals open at `S` that the employee handles or nobody handles (v7.5).
- **Operations stage employee:** deals open at `S`.
- **Lead CRM head:** active deals. **Lead CRM employee:** your active deals. "Waiting since" is the deal's `imported_at`, and the row names the deal's current stage: the first stage in stage order whose status is not `done` or `not_required`.

### Endpoint

`GET /order-tracking/dashboard`, `can:tracking.view`. No request parameters.

```json
{
  "role": "dept_head",
  "stage": "accounting",
  "assigned": null,
  "period": { "from": "2026-11-26T09:00:00.000000Z", "to": "2026-12-26T09:00:00.000000Z", "days": 30 },
  "kpis": [
    { "key": "open", "label": "Deals at your stage", "unit": "count", "value": 7, "previous": null, "detail": "Oldest has waited 3 days", "alert": true }
  ],
  "needs_action": [
    { "deal_id": 12, "deal_number": "D-1042", "client_name": "Acme Corp", "stage": "accounting", "stage_status": "in_progress", "waiting_since": "2026-12-23T02:00:00.000000Z", "waiting_days": 3, "handler_user_id": 8, "handler_name": "Ana Cruz" }
  ],
  "workload": { "unclaimed": 2, "people": [{ "user_id": 8, "name": "Ana Cruz", "open": 4 }, { "user_id": 9, "name": "Ben Reyes", "open": 1 }] }
    { "deal_id": 12, "deal_number": "D-1042", "client_name": "Acme Corp", "stage": "accounting", "stage_status": "in_progress", "waiting_since": "2026-12-23T02:00:00.000000Z", "waiting_days": 3 }
  ]
}
```

- `role` is `dept_head` or `employee`. `stage` is the department's stage, or `null` with empty `kpis` and `needs_action` for a super admin and for a department with no stage.
- `assigned` is `true` or `false` for an employee of an Operations stage, and `null` otherwise.
- `period.days` is `30` for heads and the Lead CRM employee, and `7` for an Operations stage employee.
- `unit` is `count` (integer), `hours` (number with one decimal, or `null`) or `money` (a string with two decimals, as in the rest of Order Tracking). `previous` has the same unit, or is `null` when the KPI does not compare.
- `waiting_days` is whole days, rounded down.
- Every needs-action row adds `handler_user_id` and `handler_name` (v7.5): the handler of the row's stage, or `null` when unclaimed and for Lead CRM rows.
- `workload` (v7.5) is `{ "unclaimed", "people": [{ "user_id", "name", "open" }] }` for an Operations stage head and the Collection head, and `null` otherwise. `people` lists every employee assigned to `S`, and the head when they handle at least one deal open at `S`, ordered by name; `open` counts the deals open at `S` they handle. `unclaimed` counts deals open at `S` with no handler.
- The endpoint reads only. It writes no history and no audit row.

### Not in this slice

Per-stage targets from iFixz, trend charts and filtering the deal list by stage status. Per-employee workload is added in v7.5 (`deal-handlers.md`).
Per-stage targets from iFixz, trend charts, filtering the deal list by stage status, and per-employee workload. Workload needs per-deal assignment, which v7.2 left out.
