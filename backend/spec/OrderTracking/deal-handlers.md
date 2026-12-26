## 3A. Deal handlers: claiming a deal at a stage (v7.5, slice K)

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

Each stage of a deal gets one **handler**: the person doing that stage's work on that deal. The first employee who claims the deal at their stage becomes its handler, and the deal page shows "Handled by Ana" for that stage. When the head moves the deal on, the next stage starts with no handler, and someone in that department claims it. The deal keeps a handler name for every stage it went through.

### Why

v7.2 assigns employees to a stage, not to deals. Every employee assigned to Delivery sees the same queue, and nothing records who is working on which deal. Two employees can work on the same deal, or each can assume the other has it. The dashboard cannot show a person's own work or a head's per-employee workload (`dashboards.md`, "Not in this slice").

### Terms

- **Claimable stage:** `accounting`, `purchasing`, `inventory`, `technical`, `invoice`, `delivery` and `collection`. Lead CRM has no handler: the sales owner (`deals.sales_owner_user_id`) already plays that part, and deals arrive from Bitrix24.
- **Open for handling:** the deal's status is `active` and the stage's status is `in_progress`, `partial`, `returned` or `ready`. A handler can be set, changed or removed only then. A `not_started`, `done` or `not_required` stage keeps the handler it had.
- **Eligible:** a user may handle a stage when they could work on it without a handler: an `employee` with a `stage_assignments` row for the stage, or the `dept_head` whose department owns the stage (`department-access.md`). In code: `hasAction('tracking.act', new DealStage(['stage' => S]))`, an unsaved stage, which skips the handler rule below.
- **Head of the stage:** a user with `tracking.stage.move` on the stage (`department-access.md`).

### Data

`deal_stages` gains `handler_user_id`: nullable, foreign key to `users.id`, set to `null` when the user is deleted. Existing rows get `null`, so every open deal starts unclaimed. No backfill.

### Who may work on a deal's stage

The `own` rule of `tracking.act` on a saved `DealStage` adds one condition: the stage's `handler_user_id` is the user. An assigned employee therefore works on a deal only after claiming it. In full:

| Who | Works on stage S of a deal (`tracking.act`) |
| --- | --- |
| `dept_head` of S | Always, claimed or not, and by anyone (unchanged) |
| `employee` assigned to S | Only when they are the handler of S on that deal |
| Anyone else | Never (unchanged) |

- "Work" is every stage action listed in `department-access.md` ("Who may do what"), including reading the client's unpaid deals in Accounting and looking up a known PO in Inventory. Approve and move stay with the head and are unchanged.
- Checks against an **unsaved** `DealStage`, which have no deal, are unchanged: the `GET /my-stages` flags, the catalog guard, restock receiving and the unknown-PO lookup. So `can_act` in `GET /my-stages` still means "may work on this stage once handling the deal".
- A refused action answers `403` and writes nothing, as for any other permission failure.
- The Bitrix24 mirror is exempt, as in v7.2. It does not change handlers.

### Setting the handler

`PUT /order-tracking/deals/{deal}/stages/{stage}/handler`, route middleware `can:tracking.view`. Body: `{ "user_id": <integer> | null }`. The one endpoint claims, releases and reassigns:

- **Claim:** `user_id` is the caller.
- **Release:** `user_id` is `null`. The deal goes back to unclaimed.
- **Reassign:** `user_id` is someone else, or the head claims a deal someone else holds. Only the head of the stage reassigns.

Checks, in order. The first failure answers and nothing is written:

1. `404` when `{deal}` does not exist, or `{stage}` is not a claimable stage (this includes `lead_crm` and unknown keys).
2. `401` when the request has no user.
3. `403` when the caller is not eligible for `{stage}`.
4. `422` (Laravel validation) when `user_id` is missing, not an integer, or not an existing user. `null` is allowed and must be sent explicitly.
5. `409` when the stage is not open for handling: the deal is not `active`, or the stage status is `not_started`, `done` or `not_required`. Message: "This stage can change hands only while it is open."
6. The rules below, on the stage row locked for update inside one transaction, so two people claiming at once get one winner and one `409`.

With `H` the current handler, `A` the caller and `T` the requested `user_id`:

| Case | Result |
| --- | --- |
| `T` equals `H`, including both `null` | `200`, nothing changes and nothing is written |
| `T` is `A` and `H` is `null` | Claim: `H` becomes `A`; writes `stage.claimed` |
| `T` is `A`, `H` is someone else, `A` is the head | Reassign to the head; writes `stage.reassigned` |
| `T` is `A`, `H` is someone else, `A` is not the head | `409` "`<H's name>` is already handling this deal." |
| `T` is `null` and `A` is `H` or the head | Release: `H` becomes `null`; writes `stage.released` |
| `T` is `null`, `A` is neither `H` nor the head | `403` |
| `T` is someone else and `A` is not the head | `403` |
| `T` is someone else, `A` is the head, `T` is not eligible for the stage | `422` `{ "message": "<T's name> is not assigned to <Stage label>." }` |
| `T` is someone else, `A` is the head, `T` is eligible | Reassign: `H` becomes `T`; writes `stage.reassigned` |

- Each event is a `stage_events` row for `{stage}` with `actor_user_id` set to the caller and `payload` `{ "from_user_id": <H or null>, "to_user_id": <new handler or null> }`, written in the same transaction as the change. `TrackingActionCompleted` is dispatched after commit with the same event type and payload.
- The stage status, `started_at`, `completed_at` and every other stage are unchanged.
- Response `200`:

```json
{ "data": { "deal_id": 12, "stage": "delivery", "status": "in_progress", "handler": { "id": 8, "name": "Ana Cruz" } } }
```

`handler` is `null` when nobody handles the stage.

### When the handler loses access

- When a `stage_assignments` row is deleted, whether a head unassigns the employee (`PUT /stage-assignments/{user}` with `assigned: false`) or the employee changes department (`department-access.md`), every stage of that stage key that the user handles **and that is open for handling** is released in the same transaction. Each release writes `stage.released` with payload `{ "from_user_id": <the employee>, "to_user_id": null, "reason": "unassigned" }` and the signed-in user as the actor (`null` when there is none). Done stages keep the name, as a record of who did the work.
- Deleting a user sets `handler_user_id` to `null` through the foreign key and writes no event.
- A deactivated user keeps their deals until the head releases or reassigns them.

### A returned or moved deal

- The handler belongs to the stage row, so a deal that Accounting returns (`returned`) and validates again keeps its handler.
- Moving a deal on keeps the moved stage's handler as the record of who handled it. The next stage starts with whatever handler its row has: `null` for a stage reached for the first time.

### Reading handlers

- `GET /deals/{deal}` and `GET /deals/{deal}/timeline`: every row of `stages` adds `handler`, `{ "id", "name" }` or `null`, after `completed_at`.
- `GET /deals`: each row of `stages` adds `handler` in the same shape.
- `GET /deals` adds the query parameter `handled_by`, `me` or `none`. It needs `stage` (`422` without it, or with `lead_crm`). It keeps deals whose `stage` row is **open work** (defined below):
  - `me`: and is handled by the caller.
  - `none`: and has no handler.
- **Open work at S** is "open at the stage" in `dashboards.md`: the deal is `active`, the S row is `in_progress`, `partial` or `returned`, and for Accounting the deal is not waiting for the head's approval (a review that is validated, not approved and not on hold).
- `GET /deals/{deal}/timeline` returns `stage.claimed`, `stage.released` and `stage.reassigned`. Each adds `from_user_id`, `from_user_name`, `to_user_id` and `to_user_name` (names `null` when the id is `null` or the user is gone), and `reason` (`"unassigned"` or `null`).

### Dashboard changes

`dashboards.md` is updated in the same version:

- **Operations stage employee:** `queue` is replaced by two KPIs, so the employee has four: `mine` "Your deals" (open work at S that the employee handles) and `unclaimed` "Waiting for someone to claim" (open work at S with no handler). Both keep the "Oldest has waited N days" detail and alert after `target_days`. `done` and `mentions` are unchanged. Claiming, releasing and reassigning are not work events.
- **Operations stage employee, needs action:** open work at S that the employee handles or nobody handles.
- **Every needs-action row** adds `handler_user_id` and `handler_name` (`null` when unclaimed, and for Lead CRM rows).
- **Operations stage head and Collection head:** the response adds `workload`: `{ "unclaimed": <count>, "people": [{ "user_id", "name", "open" }] }`. `people` lists every employee assigned to S, plus the head when they handle at least one deal, by name, each with their count of open work at S. `unclaimed` counts open work at S with no handler. `workload` is `null` for everyone else.

### Frontend

- **Handler bar.** The deal page shows a bar above the panel of the selected claimable stage. It reads "`<Stage>` handled by `<name>`" (with "(you)" for the caller), or "Nobody is handling `<Stage>` yet." For an eligible employee it adds "Claim this deal to work on it." A stage that is not open for handling shows the bar only when it has a handler, without buttons, as a record.
- **Buttons**, shown only while the stage is open for handling and the deal is active:
  - **Claim deal:** for an eligible user (`can_act` in `GET /my-stages`) when nobody handles the stage.
  - **Take over:** for the head when someone else handles it. Sends the head's own id.
  - **Release:** for the handler, and for the head while someone handles it.
  - **Give to…:** a list of the stage's assigned staff other than the current handler (`GET /deals/{deal}/stages/{stage}/assignees`), for the head only.
  - A refused change shows the server's message in a red banner. A `409` (someone claimed first, or the stage moved on) also reloads the deal.
- **Stage buttons.** An employee's work buttons for a stage are enabled only when `can_act` is true **and** they handle the stage. The head's buttons are unchanged (`can_move` is true only for the head). Approve and move buttons are unchanged.
- **Timeline** labels: "Claimed this deal"; "Released this deal", or "Released this deal from `<name>`" when the head released it, or "Released from `<name>`, who is no longer assigned here" for `reason: "unassigned"`; "Gave this deal to `<name>`", "Gave this deal from `<name>` to `<name>`", or "Took over this deal from `<name>`" when the head took it. The actor line names who did it, as for every event.
- **Overview.** The dashboard links `mine` to `/order-tracking?stage=S&handled_by=me` and `unclaimed` to `/order-tracking?stage=S&handled_by=none`. The deals list reads both parameters from the address, says "Open `<Stage>` deals you handle" or "Open `<Stage>` deals nobody has claimed", and offers "Show all deals". Needs-action rows add "Handled by `<name>`" or "Unclaimed" (not for Lead CRM). Heads see a "Who is handling what" panel from `workload`, with the unclaimed count last, in red when above zero.

### Not in this slice

Notifying someone when a deal is assigned to them, limits on how many deals one person may hold, automatic assignment, and handlers for Lead CRM.
