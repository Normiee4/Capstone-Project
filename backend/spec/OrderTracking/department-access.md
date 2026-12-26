## 3A. Department access and head sign-off (v7.2, slice I)

Each department owns one stage. Employees do a stage's work, and the department head is the stage's final validator: only the head approves and moves a deal on from their stage. Super admins oversee and never act. The rules below replace the v1.2 stage-access rules in `Auth/SPEC.md` Section 4A, which is updated in the same version.

### Why

Until v7.2 a department head held `tracking.act` and `tracking.stage.approve` with scope `all`, so the Accounting head could generate a Purchasing PO, approve Technical work or move any deal. Employees could act only through `stage_assignments` rows, and no endpoint or seeder created any. Departments were seeded one per stage but nothing linked a department to its stage.

### Who may do what

| Role | View deals | Work on a stage (`tracking.act`) | Approve (`tracking.stage.approve`) | Move or close (`tracking.stage.move`, new) |
| --- | --- | --- | --- | --- |
| `super_admin` | all, read-only (may import and retry deals) | none | none | none |
| `dept_head` | all, read-only outside their stage | their department's stage | their department's stage | their department's stage |
| `employee` | won deals (sales), or every deal once assigned to a stage | the stage they are assigned to | none | none |

- **"Work"** is every stage action other than approve and move: validate and reading the client's unpaid deals in Accounting; drafting, generating and changing POs and supplier cheques in Purchasing; receiving in Inventory; routing to Technical; issuing the invoice; scheduling and confirming the delivery; recording payments and the 2307.
- **Approve** is every decision on a deal: Accounting "Approve deal", "Put on hold", "Release hold" and "Return deal" (these already checked `tracking.stage.approve` before v7.2), and Technical "Approve technical work". Employees lose this right in v7.2.
- **Move** is "Move to next stage" for Accounting to Delivery, and "Close deal" for Collection (below).
- **Importing deals** (`tracking.import.retry`) is not stage work. A `super_admin` keeps it, because uploading a CSV into a deal-creating registry module is module management, and a `dept_head` keeps it as before.
- **Handling a deal (v7.5):** an employee works on a deal's stage only while they handle it. The first to claim the deal becomes its handler, and the head may release or reassign it. The head works on any deal of their stage. See `deal-handlers.md`.
- **Restock POs** belong to Purchasing: only the Purchasing head creates, changes and generates them and records their cheques (`tracking.act` on Purchasing plus `tracking.approve_process`).
- **Lead CRM** has no actions in Zentra: deals arrive from Bitrix24. Its department gets no stage assignments. Lead CRM employees see the deals they won, as before.
- **An absent head** is covered through existing user management: a `super_admin` makes another member of the department its head for the time being. No delegation feature is added.
- **The Bitrix24 mirror is exempt.** A mirrored move (`bitrix-mirror.md`) records what already happened in Bitrix24, has no user (`actor_user_id = null`) and is not checked against these rules. This includes mirroring Bitrix24 "Done", which completes a deal without a head closing it (Open Item 88).

### Department and stage

- `departments` gains `stage`: nullable, unique, one of the eight stage keys (`Auth/SPEC.md` Section 3). A department with `stage = null` has no Order Tracking stage.
- The seeder sets the stage of each of the eight seeded departments by name. The Invoicing department gets `invoice`, the stage key; the seeder's local slug `invoicing` is not used for it.
- A user's **department stage** is the `stage` of their department, or none when they have no department or it has no stage.

### Scope resolution

`DealStage::resolveScope()` learns the `department` scope for `tracking.act`, `tracking.stage.approve` and `tracking.stage.move`: `true` only when the user's department stage equals the `DealStage`'s `stage`. `own` keeps its meaning (a `stage_assignments` row for that stage) for `tracking.act` only. Every other combination fails closed. The full table is in `Auth/SPEC.md` Section 4A.

### Assignments

An employee may be assigned only to their own department's stage, so an assignment is a yes or no per employee.

- `GET /order-tracking/stage-assignments`, `can:tracking.assign`. Returns the caller's department stage and its `employee` users, by name: `{ "stage": "accounting", "data": [{ "user_id", "name", "assigned" }] }`. A `dept_head` sees their own department. A `super_admin` names the department with `?department_id=` (required for them; `422` without it). A caller with no department stage gets `stage: null` and an empty list.
- `PUT /order-tracking/stage-assignments/{user}`, `can:tracking.assign`. Body `{ "assigned": true | false }`. The stage is the target's department stage and is never sent. `403` when the actor may not assign the target under `tracking.assign` (another department, or not an `employee`); `422` when the target's department has no stage. Setting the current value again is a no-op that still returns `200`. Returns the row shape above.
- Each change is audited as `tracking.assignment.updated` with the actor, the employee, the stage and the new value. Existing `StageAssignmentService` is reused.
- When an employee changes department, their assignments for other stages no longer match their department; they are removed in the same update (`UserController@update`), so a stale row never grants access.

### What a user can do, per stage

`GET /my-stages` changes shape (breaking): `{ "data": [{ "stage", "can_act", "can_approve", "can_move" }] }`, one row per stage on which at least one flag is true, in stage order. Each flag is `hasAction(<action>, <a DealStage for that stage>)`. The frontend uses only these flags to show stage buttons and no longer infers rights from the role.

### Move and close

- `POST /deals/{deal}/stages/{stage}/move` checks `tracking.stage.move` against `{stage}` instead of `tracking.act`. The permission check runs before the `StageReady` chain and answers `403`; the chain still answers `422` and writes `check.failed` only for a stage that is not `ready`. A refused permission writes nothing to the timeline.
- **Close deal.** Collection joins the move path. Recording a payment or the 2307 that makes the invoice status `paid` sets Collection to `ready` instead of completing the deal. `POST /deals/{deal}/stages/collection/move` then runs `StageReady` (reason: "Record full payment and the 2307 before closing the deal."), sets Collection `done` with `completed_at`, sets the deal `completed`, and writes `collection.completed` and `stage.moved` (with `next_stage: null`). `DealStageCompleted` is dispatched after commit. This replaces the v7.0 automatic completion (Open Item 77).
- Recording a payment while Collection is `ready` is refused by the existing stage guard (`403`): a `ready` Collection has nothing left to pay.

### A ready stage stays ready

`StageReady` trusts the stage status. An audit for v7.2 confirmed that no action can undo a stage's work once it is `ready`:
- PO create, change and generate, and supplier changes to a PO, need Purchasing `in_progress` or `partial`.
- Receiving needs Inventory `in_progress` or `partial`.
- Accounting return and hold are refused once the deal is approved (`409`).
- Invoice issue and delivery schedule or confirm need their stage `in_progress`.
- A Bitrix24 cancel makes the deal `cancelled`, so its move answers `409`; the mirror never moves backwards (Open Item 84).

No re-check is added. A later action that can undo finished work must reset the stage from `ready` in the same transaction.

### Events

Unchanged. History stays written in the same transaction as each action. `TrackingActionCompleted` and `DealStageCompleted` are dispatched after commit as before, with Close deal dispatching both. No listener is added in this slice.

### Not in this slice

Delegating head rights, more than one stage per department, per-deal technician allocation, and the queued listeners (`WriteTrackingChangeToBitrix24`, `NotifyTrackingSubscribers`).
