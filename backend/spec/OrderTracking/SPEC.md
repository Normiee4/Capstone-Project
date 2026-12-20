# Order Tracking Specification

- **Status:** `Draft`
- **Version:** `v1.19` (modified: specified the first Delivery slice; see Revision History)
- **Module / Domain:** `OrderTracking` (working name; formerly "BAM" / "Business Stage Activity Monitoring". The official name is not final.)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

> **Reading guide.** Sections 1-8 follow `backend/spec/TEMPLATE.md`. Section 3A (**Stage Specifications**) is an addition to the template: one block per stage, taken from the team's Deal-to-Cash diagram. Every item in the diagram is a **requirement**, not a note. Items not yet answered by iFixz are in Section 9 (**Open Items**) with a default for dev to build against.

---

## Revision History

| Version | Change | Sections |
| --- | --- | --- |
| v1.19 | **Modified (2026-12-15).** Specified the first Delivery slice: schedule and confirm, one full delivery per deal, the `deliveries` table, the COD amount check, server-recorded delivery time, activation of Collection, events and acceptance criteria. Partial delivery, release documents (DR and warranty certificate), serial matching and the Delivery dashboard are deferred (Open Items 48 and 49). | 3, 3A, 5, 8, 9 |
| v1.18 | **Modified (2026-12-14).** Specified the first Invoicing slice: invoice preview and issue, the `sales_invoices` table, one sales invoice per deal, amounts copied from the approved Accounting review, four ordered checks, activation of Delivery, and acceptance criteria. Requiring an invoice before Delivery is a team assumption (Open Item 47). | 3, 3A, 4, 5, 8, 9 |
| v1.17 | **Modified (2026-12-14).** Specified the minimal Technical slice: `POST /deals/{deal}/inventory/route`, `GET /deals/{deal}/technical`, `POST /deals/{deal}/technical/approve`, the `not_required` stage status with its migration, activation of Invoicing, and acceptance criteria. Route decision, skipped status and approval ending are team assumptions pending iFixz confirmation (Open Item 26). | 3, 3A, 4, 5, 8, 9 |
| v1.16 | **Modified (2026-12-14).** Specified that `GET /deals/{deal}/timeline` returns `rr.generated` (Inventory receiving) alongside the existing events, in chronological order and with the standard event fields only, and documented the returned event types. No migration, new endpoint, or other response-shape change is included. | 5, 8 |
| v1.15 | **Modified (2026-12-14).** Specified `GET /deals/{deal}/purchase-orders`, including all-status PO listing, ascending `po_id` order, the existing PO preview response shape, deal-view authorization, empty-list behavior, read-only guarantees, and acceptance criteria. No migration or existing endpoint/response-shape changes are included. | 3A, 5, 7, 8 |
| v1.14 | **Modified (2026-12-14).** Specified the read-only Bitrix24 inbound import slice: poll every 5 minutes, stage-history discovery, overlap and import cutoff, deal/item mapping, duplicate suppression, zero-price bundled items, fake-HTTP tests, and the polling/open-item decisions. No outbound write-back is added in this slice. | 1, 3, 3A, 6, 7, 8, 9 |
| v1.13 | **Modified (2026-12-13).** Specified the first Inventory slice: PO lookup, receiving-report creation, ordered CoR checks, serial and receipt behavior, PO/stage completion rules, MySQL/SQLite migrations, and acceptance criteria. RR preview, Inventory reservation figures, restock receiving, PO cancellation, role-specific serial entry, technician verification, and the Technical route decision remain deferred. | 3, 3A, 5, 7, 8, 9 |
| v1.12 | **Modified (2026-12-13).** Specified MySQL-compatible `POST /deals` limits for deal identifiers and item values, including Laravel default `422` validation and no database writes for rejected payloads. | 3, 5, 8 |
| v1.11 | **Modified (2026-12-12).** Reconciled iFixz company answers: managers may cancel deals at any stage with reservation/PO cancellation rules; JO cards follow the deal process; card types and problem-card handling are defined; Don Don validates and approves with staff-edit approval rules; payment modes, terms, payment completeness and overdue Collection behavior are specified; restocking, serial handling, DR/warranty delivery documents, delivery dates and 2307 tracking are specified. Withholding/rounding rules remain open. The earlier same-user/v1 approval assumption and the JO scope uncertainty are corrected. Team assumptions, pending iFixz confirmation: Don Don's validation and approval are performed and recorded in the system with user and time; staff edits can happen in every stage and the Don Don edit-adjustment approval rule applies to every stage. | 1, 2, 3, 3A, 4, 5, 7, 8, 9 |
| v1.10 | **Modified (2026-12-12).** Specified the Purchasing create, preview and generate contract: draft PO creation, preview and money shapes, generate-stage transitions, duplicate/generated-PO rules, purchasing timeline events, authorization, and acceptance criteria. Add-item, re-PO, item-edit `PoLocked`, restock and PO lookup remain deferred. | 3A, 5, 7, 8 |
| v1.9 | **Modified (2026-12-12).** Added the Accounting return contract: permission and stage rules, transactional review/stage/history updates, returned-stage validation and approve behavior, timeline payload rules, and acceptance criteria. | 3A, 4, 5, 7, 8, 9 |
| v1.8 | **Modified (2026-12-11).** Added the canonical JSON manual-deal import contract for employee testing, formalized deal read/list/timeline, lookup, and my-stage response shapes, and specified provisional import authorization. | 3A, 4, 5, 8 |
| v1.7 | **Modified (2026-12-08).** Specified canonical-key-only import handlers without changing the import API behavior; added the missing/blank `product_name` check to `ItemLines` after its existing quantity and price checks. | 3A, 6, 8 |
| v1.6 | **Modified (2026-12-08).** Defined Accounting review persistence and validate/approve contracts; restored the v1.5 canonical handler payload and eight-check order; clarified server-built amounts and unpaid-balance input, nullable withholding-rate mapping, same-person approval for v1, and explicit `deal_reviews` uniqueness and unresolved FK deletion behavior. | 3, 3A, 4, 5, 7, 8, 9 |
| v1.5 | **Modified (2026-12-07).** Defined Accounting withholding and total-computation rules from iFixz sample invoices; documented the new canonical inputs, fixed-rate/table behavior, rounding assumption, and unresolved combinations. | 1, 3, 3A, 5, 7, 8, 9 |
| v1.4 | **Modified (2026-12-05).** Defined the partial Accounting CoR branch, its canonical payload, warning-only result behavior, and deferred checks; clarified that this partial chain does not establish approval readiness. | 3A, 7, 8 |
| v1.3 | **Modified (2026-12-04).** Clarified import-time stage statuses and canonical Lead CRM payload; allowed unattached `check.failed` history only for failed imports; documented retry source availability, repeated failure updates, and pending Bitrix24 client verification. | 3, 3A, 5, 6, 7, 8 |
| v1.2 | **Modified (2026-12-04).** Added the optional Technical stage, Invoicing display name, Technical data and status rules, deal/stage authorization, transactional append-only history, after-commit Laravel events, proposed technician assignments, security rules, and acceptance criteria. | 1, 2, 3, 3A, 4, 5, 6, 7, 8, 9 |
| v1.1 | **Modified (2026-12-03).** Wording fix: 'order number' renamed to 'deal number' in RequiredFields (OT-LC) to match deal_number / Bitrix24 title; `Deal.orderNumber` renamed to `Deal.dealNumber` | 3A |

---

## 1. Problem & Solution

- **Problem:** The earlier Order Tracking was a simple view: attached files and a few deal details, built on sample data. After the latest meeting with iFixz, the real Operations workflow is known: what each stage's employees enter, what they do, and the checks that must pass before a deal moves on. The Operations process currently lives in Bitrix24 plus an older system used for PO and RR.
- **Solution:** Order Tracking becomes the working system for the Operations department. A deal won in Bitrix24 is imported automatically and moves through Accounting, Purchasing, Inventory, optional Technical, Invoicing, Delivery and Collection. Deals requiring technical work pass from Inventory through Technical; other deals pass directly from Inventory to Invoicing. Each stage has its own form, its own **Chain of Responsibility (CoR)** checks that stop at the first failure, and its own responsible employees. Employees can act only on their assigned stage and can only view other stages. Every change is written to an append-only history. Zentra mirrors Bitrix24 during the transition. The v1.14 inbound slice is read-only: it does not write status, fields or files back to Bitrix24.
- **Use Case:** A Sales employee wins a deal in the Bitrix24 Deal CRM. Zentra imports it, Accounting validates and approves it, Purchasing issues POs, Inventory receives items against POs (with serial numbers), Technical assembles units when required, Invoicing issues the sales invoice, Delivery schedules and confirms delivery, and Collection records payments until the balance is zero. Sales, Operations employees and heads can follow progress according to their role.

### Scope

| In scope | Out of scope (for this spec) |
| --- | --- |
| Workflow stages: Lead CRM (import), Accounting, Purchasing, Inventory, optional Technical, Invoicing, Delivery, Collection | Client records (Zentra keeps only a Bitrix24 client reference) |
| Per-stage CoR checks, per-stage status, append-only history | Bitrix24 columns outside this workflow (RMA, Sales & Tech Fee, etc.) |
| Automatic read-only import from Bitrix24 | Bitrix24 write-back and PO document layout/what "generate" outputs (deferred; stage movement comes first) |
| Role/stage-based access, including Sales read-only progress view | Admin editor for lookup lists (later; fixed defaults ship first) |
| Dashboards per stage (Inventory, Delivery, Collection) | Bulk file imports (handled by the Module Registry importer) |

### Architecture Decisions (settled)

- **Per-stage CoR runs in the application layer (Laravel)** when a user submits a stage form. It is **not** part of the ETL. The Module Registry importer (`backend/spec/ModuleRegistry/SPEC.md`) handles bulk file imports and migrations, and "Laravel remains the source of truth".
- **Unit tracked:** `deal_number` identifies a deal and everything attached to it (PO, RR, DR, SI, payments). Inventory records received-item serials in `item_serials`. Whether that table can represent a newly assembled unit's serial is open (Section 9).
- **Per-stage status:** every stage keeps its own status. The deal's overall status is **derived** from the stage statuses (not a single "current stage"). Technical is optional; a skipped stage is `not_required` (team assumption, Section 9).
- **Append-only history:** history rows are never edited or deleted. A correction is a new event. Stage history, including `check.failed`, is written synchronously in the same database transaction as the action.
- **Zentra wins on totals.** Zentra computes totals automatically. If a figure in Bitrix24 differs, Zentra's value is the correct one.
- **Behavior and data rules are technology-neutral;** section 6 notes how they map onto Laravel.
- `prototype/document.md` is outdated for this module; where it says Zentra must not write back to an external source system, **this spec overrides it**.

### Confirmed by iFixz (answers received Dec 2026)

- **Payment terms come in two lists:** supplier terms (used on POs) and client terms (used on deals and Accounting). Exact values are in Section 3 (lookup tables).
- **A deal can have several POs.** Example: Deal #52837 carries four supplier PO numbers (`PO00022108`, `PO00022109`, `PO00022177`, `PO00022237`) in one Bitrix24 "Supplier PO Number" field, next to "PO Created Date" and "Supplier Name".
- **A generated (approved) PO cannot be changed.** To change it, Purchasing issues a new PO (a "re-PO") that replaces it.
- **Unit cost is what iFixz paid the supplier.** Sales gives the selling price, with the margin already included, and **the selling price is what goes on the invoice**.
- **Cards are explicitly typed:** each card is a Lead, Deal or JO.
- **JO cards use the same stage process as deals:** JO follows Lead CRM -> Accounting -> Purchasing -> Inventory -> Technical when required -> Invoicing -> Delivery -> Collection.
- **Don Don both validates and approves in Accounting.** Sir Kai only views and edits in operations and does not approve.
- **Cancellation is available to managers at any stage.** Reserved stock that is not yet invoiced is released; an existing PO is cancelled when the stock has not been received.
- **Accepted payment modes are:** cash, GCash, card, installment, COD and PDC.
- **Client terms are:** 7, 15, 30, 45 and 60 days for installment/PDC; COD is collected on arrival.
- **Restocking without a deal is allowed** only with manager approval and an Open Stock tag.
- **Serial entry is performed by Ace or the Inventory Assistant;** the technician checks the item, serial and specifications.
- **SI is not required before every release.** DR and warranty certificate are required before delivery or turnover.
- **Collection records payment amounts and terms, and the cashier currently responsible is RB.**
- Accounting sample-invoice rules: VAT-inclusive VAT is gross total / 1.12 * 0.12, and net of VAT is gross total minus VAT. Zero-rated VAT is 0. For VAT-inclusive withholding, products use 1% of net of VAT and services use 2%; zero-rated withholding is 1% of gross. For VAT-inclusive government products, withholding is 6% of net of VAT (1% + 5%). Amount due is gross total minus withholding; VAT is not subtracted again. Amounts are expressed to two decimal places. Open Items record the remaining assumptions and unresolved combinations.

---

## 2. User Stories

1. As a **Sales employee**, I want to see the progress of the deals I won while Operations processes them so that I can answer clients without asking Operations.
2. As a **stage employee** (Accounting, Purchasing, Inventory, Technical, Invoicing, Delivery or Collection), I want to work on deals in my assigned stage and only view deals in other stages so that responsibility stays clear.
3. As a **stage employee**, I want the system to run my stage's CoR checks and stop at the first failure with a clear reason so that wrong data never moves to the next stage.
4. As an **Accounting employee**, I want deal details validated and totals computed automatically (cost plus VAT, 2307 withholding, government withholding) so that I stop computing them by hand.
5. As an **approver**, I want a validate-then-approve step in Accounting so that no deal goes to Purchasing unapproved.
6. As a **Purchasing employee**, I want to turn a deal's items into one or more POs (customer order or stock allocation) so that each PO shows which deal it belongs to.
7. As an **Inventory employee**, I want to enter a PO number and have the receiving report autofilled, receive items partially, and record serial numbers so that stock and history stay accurate per deal and PO.
8. As a **Technical employee**, I want technicians to assemble required units, view item and completed-unit information with its serial, and verify Bitrix24 sales PO information against the system's purchasing PO so that the completed product and orders are checked before Invoicing.
9. As a **Technical employee**, I want the time a deal spends in Technical recorded so that stage duration can be monitored.
10. As an **Invoicing employee**, I want a sales invoice generated from the deal's approved profile with gross, VAT and net computed so that invoices match what Accounting approved.
11. As a **Delivery employee / crew**, I want to schedule an AM or PM slot, see items, payment type and address, and confirm delivery (including COD collection) so that deliveries are tracked per deal.
12. As a **Collection employee**, I want to record multiple payments per deal and see paid, unpaid, due date and 2307 status so that a deal is closed only when fully paid.
13. As a **department head**, I want to see tracking for all stages and approve the whole process so that I can supervise Operations.
14. As **Operations staff, a department head or a super admin**, I want failed imports to remain visible for manual investigation and retry. Import-failure notifications are deferred.
15. As a **super admin / dept head**, I want to see who validated, approved or changed what and when so that the process is auditable.

---

## 3. Data Model & Schema

Types follow the existing specs (`bigint` PKs, `foreignId`, `enum`). Money columns are `decimal(15,2)`. All tables have `timestamps` unless stated otherwise. All text compared against Bitrix24 values must be **sanitized** first (see Rules).

### Entities / Tables

#### `deals`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_id` | `bigint` | PK, auto-increment | |
| `deal_number` | `string(100)` | unique | Bitrix24 deal title, usually `Deal # <n>`. A won lead creates a deal titled like `Lead #1999`. |
| `card_type` | `enum('lead','deal','jo')` | required | Card type must be clearly displayed as Lead, Deal or JO. |
| `bitrix_deal_id` | `string(50)` | unique, nullable | Bitrix24 internal id (for write-back) |
| `bitrix_client_ref` | `string(100)` | | Reference only; client data lives in Bitrix24 |
| `sales_owner_user_id` | `foreignId` | nullable, FK -> `users.id` | Sales employee who won the deal. Used for Sales visibility. |
| `status` | `enum('active','completed','cancelled')` | default `'active'` | Derived from stages; `completed` when Collection closes the deal; managers may cancel at any stage |
| `imported_at` | `timestamp` | | |

#### `deal_items`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_item_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | FK -> `deals.deal_id`, cascade | |
| `product_name` | `string(255)` | required | |
| `quantity` | `unsignedInteger` | > 0 | |
| `unit_price` | `decimal(15,2)` | >= 0 | Selling price to the client, typed manually in Bitrix24. `0.00` is allowed only for a free/bundle item when the deal total is above zero. The lead-dev confirmation of this exception remains an open item until recorded in Section 9. |

#### `deal_stages`
One row per deal and stage. This is the per-stage status.
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_stage_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | FK -> `deals.deal_id`, cascade | |
| `stage` | `enum('lead_crm','accounting','purchasing','inventory','technical','invoice','delivery','collection')` | unique with `deal_id` | `invoice` is the internal key displayed as "Invoicing" |
| `status` | `enum('not_started','in_progress','partial','done','returned','not_required')` | default `'not_started'` | `partial` = some items/amounts processed; `not_required` marks a skipped Technical stage and bypasses it in stage progression (team assumption, Open Item 26) |
| `started_at`, `completed_at` | `timestamp` | nullable | |

Technical duration is derived from the Technical `deal_stages.started_at` and `completed_at` timestamps (`completed_at - started_at`), where `started_at` is set when the stage becomes `in_progress` and `completed_at` when it becomes `done`. No duration column is added.

On successful import, `lead_crm` is `done`, `accounting` is `in_progress`, and every other stage—including `technical`—is `not_started`. The Accounting `started_at` and Lead CRM `completed_at` timestamps are set at import.

#### `stage_events` (append-only history)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `event_id` | `bigint` | PK | No updates or deletes; each action's history, including `check.failed`, is written synchronously in the same database transaction as that action |
| `deal_id` | `foreignId` | nullable FK -> `deals.deal_id` | `null` is valid only for a failed Lead CRM import (`stage = lead_crm`, `event_type = check.failed`) before a deal exists |
| `stage` | `string(30)` | | |
| `event_type` | `string(60)` | | e.g. `deal.imported`, `check.failed`, `review.validated`, `review.approved`, `review.returned`, `po.drafted`, `po.generated`, `rr.generated`, `technical.routed`, `technical.completed`, `technical.approved`, `invoice.issued`, `delivery.scheduled`, `delivery.confirmed`, `payment.recorded`, `bitrix.write_back` (request recorded with the action), `bitrix.inbound_change` |
| `actor_user_id` | `foreignId` | nullable | `null` for system events |
| `payload` | `json` | nullable | Before/after values, failed check name, reason |
| `created_at` | `timestamp` | | |

#### `import_failures`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `import_failure_id` | `bigint` | PK | |
| `bitrix_deal_id` | `string(50)` | | |
| `deal_number` | `string(100)` | nullable | |
| `failed_check` | `string(60)` | | First failed Lead CRM check, e.g. `DuplicateDeal` |
| `reason` | `text` | | |
| `status` | `enum('needs_fixing','resolved')` | default `'needs_fixing'` | |
| `attempts` | `unsignedInteger` | default `1` | |
| `last_attempt_at` | `timestamp` | | |

#### `deal_reviews` (Accounting)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_review_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | unique, FK -> `deals.deal_id` | One review row per deal; this is the table's only unique constraint besides the primary key. |
| `payment_mode_id` | `foreignId` | FK -> `payment_modes` | |
| `payment_term_id` | `foreignId` | nullable, FK -> `payment_terms` | Client term selected for the review; fit is not enforced yet (Open Item 35) |
| `vat_type_id` | `foreignId` | FK -> `vat_types` | inclusive / zero-rated / exempt |
| `sale_category` | `enum('products','services')` | | Persisted Accounting input used by the withholding calculation |
| `is_government` | `boolean` | default `false` | Triggers extra VAT withholding |
| `withholding_2307_rate_id` | `foreignId` | nullable, FK -> `withholding_rates` | Proposed: server-derived rate; stays `null` until the lookup mapping is confirmed because `withholding_rates` currently contains only `none` (Open Items 30 and 36). No rate ID is accepted from the request. |
| `subtotal`, `vat_amount`, `withholding_amount`, `total` | `decimal(15,2)` | computed by system | `subtotal` is gross; `total` is amount due (gross less withholding, without subtracting VAT again) |
| `validated_by`, `approved_by` | `foreignId` | nullable, FK -> `users.id` | Separate fields; Don Don validates and approves |
| `validated_at`, `approved_at` | `timestamp` | nullable | |
| `return_reason` | `text` | nullable | |

All `deal_reviews` foreign keys reference the tables shown above. Their `ON DELETE` behavior is unspecified; no cascade, restrict, or null-on-delete behavior is assumed (Open Item 34). There are no other unique constraints on `deal_reviews`.

#### `purchase_orders` and `purchase_order_items`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `po_id` | `bigint` | PK | |
| `po_number` | `string(100)` | unique | Generated in the old system today; who generates it in Zentra is open. Observed format: `PO` + 8 digits (e.g. `PO00022108`); do not hard-enforce it |
| `deal_id` | `foreignId` | nullable, FK -> `deals.deal_id` | Required unless `source_type = restock` |
| `supplier_id` / `supplier_name` | `string` | nullable | Required when buying |
| `source_type` | `enum('customer_order','restock','reserved')` | | `reserved` = stock allocation |
| `status` | `enum('draft','generated','partially_received','received','superseded','cancelled')` | default `'draft'` | A `generated` PO is locked: no edits. `superseded` = replaced by a re-PO; `cancelled` = cancelled because stock was not received |
| `payment_term_id` | `foreignId` | nullable, FK -> `payment_terms` (type `supplier`) | Supplier terms, e.g. "30 DAYS PDC" |
| `replaces_po_id` | `foreignId` | nullable, FK -> `purchase_orders.po_id` | Set on a re-PO; points to the PO it replaces |
| `long_description` | `text` | nullable | |

`purchase_order_items`: `po_item_id` (PK), `po_id` (FK), `deal_item_id` (FK, nullable for restock), `product_name`, `quantity` (> 0), `unit_cost` (`decimal`, required; the **price paid to the supplier**, not the selling price).
Several POs per deal are allowed (confirmed by iFixz).

#### `receiving_reports`, `receiving_report_items`, `item_serials`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `rr_id` | `bigint` | PK | |
| `rr_number` | `string(100)` | unique | |
| `po_id` | `foreignId` | FK -> `purchase_orders.po_id` | PO number entered by user autofills the RR |
| `dr_number` | `string(100)` | nullable | Delivery receipt; required when marked "if needed" |
| `status` | `enum('partial','complete')` | | Partial RR is allowed |
| `long_description` | `text` | nullable | |

`receiving_report_items`: `rr_item_id`, `rr_id`, `po_item_id`, `quantity_received` (cannot exceed the open quantity on the PO item).
`item_serials`: `serial_id`, `serial_number` (**unique**), `rr_item_id`, `deal_id` (the deal the unit is attached to), `po_id`. Item history per deal/PO is built from this table plus `stage_events`. No manual "add item" in Inventory: only confirmed PO items add stock.

**v1.13 migrations**
- Add migrations for `receiving_reports`, `receiving_report_items`, and `item_serials`.
- `receiving_reports.rr_id` is the primary key; `rr_number` is `string(100)` and unique; `po_id` is a required foreign key to `purchase_orders.po_id`; `dr_number` is nullable `string(100)`; `status` is `enum('partial','complete')`; `timestamps` are included.
- `receiving_report_items.rr_item_id` is the primary key; `rr_id` and `po_item_id` are required foreign keys; `quantity_received` is an unsigned integer. `rr_id` uses cascade deletion, and `po_item_id` uses restrict behavior unless another existing project convention applies.
- `item_serials.serial_id` is the primary key; `serial_number` is `string(255)` and unique; `rr_item_id`, `deal_id`, and `po_id` are required foreign keys. `rr_item_id` and `deal_id` use cascade deletion where the parent is deleted; `po_id` uses the established foreign-key convention for PO references.
- Add `partially_received`, `received`, and `cancelled` to `purchase_orders.status`. The migration must work on MySQL and SQLite. It must not use an unsupported MySQL-only enum `ALTER` or an SQLite-incompatible enum change. It may convert/rebuild the column and must preserve `draft`, `generated`, `superseded`, `partially_received`, `received`, and `cancelled`. A cancelled PO is not active and remains non-receivable.

#### `sales_invoices`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `invoice_id` | `bigint` | PK | |
| `invoice_number` | `string(100)` | unique, required | Entered by the employee |
| `deal_id` | `foreignId` | unique, FK -> `deals.deal_id` | One sales invoice per deal |
| `si_date` | `date` | required | Entered by the employee; due-date start date for credit terms |
| `vat_type_id` | `foreignId` | FK -> `vat_types.id` | Copied from the approved review |
| `withholding_2307_rate_id` | `foreignId` | nullable, FK -> `withholding_rates.id` | Copied from the approved review (Open Item 30) |
| `gross`, `vat_amount`, `net`, `withholding_amount`, `total`, `gross_profit` | `decimal(15,2)` | | See the v1.18 Invoicing slice |
| `status` | `enum('draft','issued')` | default `'draft'` | v1.18 only creates `issued` rows |

An SI is not required before every release (OT-IV-05). The v1.18 slice still requires one before Delivery (Open Item 47).

#### `deliveries`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `delivery_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | FK | |
| `invoice_id` | `foreignId` | nullable, FK | |
| `schedule_date` | `date` | | |
| `slot` | `enum('AM','PM')` | | |
| `address` | `text` | required | |
| `personnel` | `json` | | Delivery staff assigned |
| `cod_collected_amount` | `decimal(15,2)` | nullable | Required for COD |
| `delivered_at` | `timestamp` | nullable | Actual delivery date/time recorded for Collection |
| `status` | `enum('scheduled','delivered','partial')` | default `'scheduled'` | |

v1.19 creates this table in a migration. `deal_id` is unique (one delivery per deal in this slice). `invoice_id` is set to the deal's invoice. `personnel` is a JSON array of names. `status` is `scheduled` until confirmed and then `delivered`; `partial` is deferred. The migration also adds the `COD` payment mode when it is missing, because the seeded modes do not include it yet (Open Item 15).

#### `payments`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `payment_id` | `bigint` | PK | Several payments per deal |
| `invoice_id` | `foreignId` | FK -> `sales_invoices` | Required |
| `amount` | `decimal(15,2)` | > 0, <= balance | |
| `method` | `foreignId` | FK -> `payment_modes` | |
| `reference_no` | `string(100)` | nullable | Cheque numbers need not be unique |
| `paid_at` | `date` | | |
| `due_date` | `date` | nullable | Counted from the SI date; flag if overdue |
| `has_2307` | `boolean` | default `false` | Certificate received when tax was withheld |
| `applied_taxes` | `json` | nullable | |
| `salesman` | `string` | nullable | |
| `recorded_by` | `foreignId` | FK -> `users.id` | Cashier currently responsible: RB |
| `status` | `enum('recorded','verified')` | default `'recorded'` | |

Derived per deal (not stored as columns on `payments`): `paid_amount`, `unpaid_amount`, `latest_payment_date`.

#### Lookup tables (fixed defaults now, admin editor later)
`payment_modes`, `payment_terms`, `vat_types`, `withholding_rates`, each with `id`, `name`, `is_active`. `payment_terms` also has `type` (`supplier` or `client`) and `days` (nullable integer, used to compute due dates; `null` for COD and split terms).

**Seed `payment_terms` (confirmed by iFixz):**

| Supplier terms (`type = supplier`, used on POs) | Client terms (`type = client`, used on deals) |
| --- | --- |
| COD | CASH/COD |
| 7 DAYS PDC | 7 DAYS TERMS |
| 15 DAYS PDC | 15 DAYS TERMS |
| 30 DAYS PDC | 30 DAYS TERMS |
| 30 DAYS TERMS | 45 DAYS TERMS |
| 50% CASH | 60 DAYS TERMS |
| 50% - 30DAYS | |

(PDC = post-dated check.) Seed `payment_modes` as cash, GCash, card, installment, COD and PDC. Use VAT types inclusive, zero-rated and exempt, and keep withholding rules/rates pending. Client terms use 7, 15, 30, 45 and 60 days for installment/PDC; COD is collected on arrival. Cash and GCash are straight payment; card is also straight payment. The Accounting calculation below currently states fixed rules as assumptions and not as confirmed withholding requirements.

#### `stage_assignments`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `id` | `bigint` | PK | |
| `user_id` | `foreignId` | FK -> `users.id`, cascade on delete | |
| `stage` | `enum('lead_crm','accounting','purchasing','inventory','technical','invoice','delivery','collection')` | unique with `user_id` | Employee may act on this stage; Technical technicians are eligible through `stage = 'technical'`. This stage-level assignment does not define per-deal or per-unit technician allocation. |

`stage_assignments` grants stage access; it does not record which technicians are allocated to a deal.

#### `deal_technician_assignments` (proposed)
Proposed per-deal technician allocation. Multiple technician rows may be associated with one deal. Per-unit allocation and who may create assignments remain open (Section 9).
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_technician_assignment_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | FK -> `deals.deal_id` | Multiple assignments per deal are allowed |
| `user_id` | `foreignId` | FK -> `users.id` | Assigned technician |
| `assigned_by` | `foreignId` | FK -> `users.id` | User who made the assignment |
| `assigned_at` | `timestamp` | | Assignment time |

This proposed table does not grant stage access; `stage_assignments` remains the access control source. No completed-unit serial field or storage design is proposed; `item_serials` requires `rr_item_id` and may not represent a serial for a newly assembled unit (Section 9).

### Relationships
- `Deal` hasMany `DealItem`, `DealStage`, `StageEvent`, `PurchaseOrder`, `SalesInvoice`, `Delivery`; hasOne `DealReview`; belongsTo `User` (`sales_owner_user_id`).
- `PurchaseOrder` belongsTo `Deal` (nullable); hasMany `PurchaseOrderItem`, `ReceivingReport`.
- `ReceivingReport` hasMany `ReceivingReportItem`; `ReceivingReportItem` hasMany `ItemSerial`.
- `SalesInvoice` belongsTo `Deal`; hasMany `Payment`, `Delivery`.
- `User` belongsToMany stages through `StageAssignment`.
- `Deal` hasMany proposed `DealTechnicianAssignment`; each assignment belongsTo `Deal` and the assigned `User`, and records the assigning `User`.

---

## 3A. Stage Specifications (addition to the template)

Each stage has **What happens** (behavior), **CoR checks** (run synchronously in order; stop at the first failure and return that check's name and reason) and a **class** (attributes and behaviors). IDs are `OT-<stage>-<n>` so tests can reference them. Moving to the next stage means the stage's status becomes `done` (or `partial` where noted) and the next required stage becomes `in_progress`.

**Stage flow:** Lead CRM -> Accounting -> Purchasing -> Inventory -> (Technical -> Invoicing, when Technical is required; otherwise Inventory -> Invoicing) -> Delivery -> Collection. `invoice` remains the internal key; its display and Bitrix24 stage name is **Invoicing**. Technical's internal key is `technical`.

### Stage 1 - Lead CRM (class `Deal`)

**What happens**
- OT-LC-01: The deal comes from the Bitrix24 **Deal CRM**. A won lead in the Lead CRM creates a deal titled like `Lead #1999`, and Zentra imports it as any other deal.
- OT-LC-02: The deal number (Bitrix24 title) is how every deal, PO, item, RR and document is tied together.
- OT-LC-03: A deal has many items (product name, quantity, manually typed selling price).
- OT-LC-04: Sales employees can view progress of the deals **they won** that Operations is processing.
- OT-LC-05: Import is **automatic** when the deal reaches the Bitrix24 stage **"Deal won"**. The stage name is compared after sanitizing (see Rules).
- OT-LC-06: Every card must clearly show whether it is a Lead, Deal or JO.
- OT-LC-07: JO cards follow the same process as deals. After Accounting, Purchasing processes the JO order; if stock exists, it is invoiced and delivered.
- OT-LC-08: Purchasing adds status labels or remarks to cards.
- OT-LC-09: Ace or Don Don fixes problem cards and is notified.
- OT-LC-10: A manager may cancel a Lead, Deal or JO card at any stage. Cancellation stops the workflow.
- OT-LC-11: On cancellation, release reserved stock only if it has been reserved and is not yet invoiced.
- OT-LC-12: On cancellation, cancel the supplier PO if it exists and stock has not been received.
- OT-LC-13: Read-only Bitrix24 inbound polling uses `BITRIX24_WEBHOOK_URL` from `.env`. The URL is a secret: it must never be committed or logged.
- OT-LC-14: Every 5 minutes, Zentra discovers recently won deals with `crm.stagehistory.list` using `entityTypeId=2`, `filter[STAGE_ID]=WON`, a `filter[>=CREATED_TIME]` filter, and no page-size parameter. Bitrix24 returns 50 records per page; pagination follows the top-level `next` value with `start=<next>` and stops when `next` is absent from the last response. Each history item's `OWNER_ID` is the deal ID, while `ID` identifies the history record.
- OT-LC-15: Deals leave the Sale Process within about a minute, so Lead CRM discovery and duplicate/import checks do not require the deal's current stage to remain `"Deal won"`.
- OT-LC-16: Polling imports only deals won on or after `BITRIX24_IMPORT_FROM`. `BITRIX24_IMPORT_FROM` must include a timezone offset. Compare it and Bitrix24 timestamps by instant, not local wall-clock text. Won deals older than that cutoff are not backfilled by this slice.
- OT-LC-17: The polling window overlaps by one poll interval (5 minutes) to tolerate a late stage-history record. An already-imported `bitrix_deal_id` found during overlap or discovery is silently skipped with no import-failure record.
- OT-LC-18: Stage history discovery uses each item's `OWNER_ID` as the deal ID and ignores the history-record `ID`. For a discovered deal, Zentra reads `crm.deal.get` and `crm.deal.productrows.get`, then maps deal `ID` -> `bitrix_deal_id`, `TITLE` -> `deal_number`, `COMPANY_ID` if set otherwise `CONTACT_ID` -> `bitrix_client_ref`, and `PRODUCT_NAME`, `QUANTITY`, `PRICE` -> item fields. Inbound `client_exists` is true only when the selected client reference is set; `stage_name` is `"Deal won"` for the discovered won-deal import. `DealSource` uses the same reader, so manual retry reads the same deal and item data.
- OT-LC-19: `unit_price = 0` is accepted only when the current deal total is above zero and the item is a free item in a bundle. Negative or all-zero deal prices are not accepted.

**CoR (stops at first failure)**
1. `RequiredFields` - deal number, client reference and items present.
2. `DuplicateDeal` - the deal is not already imported.
3. `DealStage` - the deal reached the agreed CRM stage ("Deal won").
4. `ClientRecord` - the client exists **in Bitrix24** (Zentra keeps only the reference; it does not create clients).
5. `ItemLines` - quantity is above zero and price is non-negative; after those checks, each item's `product_name` is present and nonblank. Zero unit price is allowed only for a free/bundle item when the complete deal total is above zero and remains pending lead-dev confirmation.

**Class `Deal`:** `dealId`, `dealNumber`, `clientId`, `items`, `status`. **Behaviors:** `receive()`, `validate()`, `reject()`.

**Rejection handling:**
- A deal that fails a check is stored in `import_failures` with `status = needs_fixing`.
- `check.failed` is stored in `stage_events` in the same transaction as the failure record. For this event only, `deal_id` is `null`; its payload contains `bitrix_deal_id`, `deal_number`, and `import_failure_id`.
- A later failed attempt for the same `bitrix_deal_id` updates the open `needs_fixing` row, increments `attempts`, and writes another `check.failed` event.
- Automatic polling and manual retry are supported by the inbound reader in this slice. Manual retry reads the same canonical data through `DealSource`; if it fails again, the failure remains `needs_fixing` and is updated as described above. Import-failure notifications are deferred.

`RequiredFields`, `DealStage` and `ItemLines` read canonical keys only and do not accept aliases: `client_reference`, `clientReference` or `client_id` for `bitrix_client_ref`; `stageName` or `stage` for `stage_name`; and `selling_price` or `price` for `unit_price`. `DealImportService` allowlists only these canonical payload keys: `bitrix_deal_id`, `deal_number`, `bitrix_client_ref`, `stage_name`, `client_exists`, and `items[]` with `product_name`, `quantity`, and `unit_price`, so import API behavior does not change. The `ItemLines` handler checks each item's `product_name` for direct callers after its existing quantity and price checks; a missing or blank name fails with check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` `DealImportService` retains its own per-item `product_name` check to preserve import error precedence and results. Its whole-number quantity check and ordering remain unchanged. A duplicate Bitrix24 deal id submitted manually or through an explicit import fails `DuplicateDeal`, including a collision caught by the database unique constraint. During polling, a discovered deal whose `bitrix_deal_id` already exists is silently skipped before the CoR and creates no failure, event, or notification. Inbound client existence is represented by `client_exists` from the selected reference; the reader does not create a Zentra client. Real verification of client data in Bitrix24 remains out of scope.

For employee testing while Bitrix24 is disconnected, `POST /api/v1/order-tracking/deals` accepts the canonical JSON payload above and calls `DealImportService::import()` directly. Laravel validation checks structure only; Lead CRM business-value failures remain in the import chain and are returned as `422` responses with an `import_failures` record.

### Stage 2 - Accounting (class `DealReview`)

**What happens**
- OT-AC-01: Validate deal details.
- OT-AC-02: Check the client's unpaid deals using Zentra data only until the Bitrix24 field is confirmed (Open Item 6). Return any unpaid-balance warning from `validate`; it is non-blocking and is not persisted. The approver decides.
- OT-AC-03: Auto-compute cost plus tax from the deal's selling prices.
- OT-AC-04: Record payment status or terms for the company's unpaid items and GP when the client has a TPC. Store these details in remarks or comments as the record.
- OT-AC-04a: Assign withholding, payment terms and payment mode.
- OT-AC-05: **Validation is not verbal.** Don Don validates in Accounting and records payment status or terms plus GP if applicable. Don Don also approves; Sir Kai does not approve in operations and only views and edits.
- OT-AC-05a: Validation and approval are separate recorded steps (`validated_by`, `approved_by`), but both belong to Don Don.
- OT-AC-05b: **Team assumption, pending iFixz confirmation:** Don Don's validation and approval are performed and recorded in the system. Validation records the validating user and time; approval records the approving user and time.
- OT-AC-06: "Request PO" means **moving the deal to Purchasing**. It is triggered by approval (no separate manual process).
- OT-AC-07: Items can be added to a deal after approval (client orders more). Editing and adjustment require Don Don's approval when it moves to Purchasing or when a PO already exists.
- OT-AC-07a: A returned deal is never invalidated. Someone with the right credentials edits or adjusts it and it usually returns to Don Don, depending on the concern.
- OT-AC-07b: **Team assumption, pending iFixz confirmation:** staff edits can happen in every stage. In every stage, Don Don approves staff edits, all adjustments when moving to Purchasing, and any adjustment once a PO exists.

**CoR (stops at first blocking failure)**
The eight checks and their order are:
1. `DealDetails` - client, items and prices complete. **Included in this branch.**
2. `UnpaidBalance` - previous unpaid deals: **warning only**. **Included in this branch.**
3. `PaymentMode` - mode is selected. **Included in this branch.**
4. `PaymentTerms` - terms fit the mode. **Not enforced yet:** no compatibility rules are inferred; return the non-blocking warning `payment-term check not enforced yet` (Open Item 35).
5. `VatType` - inclusive, zero-rated or exempt. **Included in this branch.**
6. `Withholding2307` - checks VAT type and `sale_category`; receives `is_government`, items and gross total as inputs to the profile calculation. For VAT-inclusive non-government sales, computes 1% of net of VAT for products or 2% for services. For zero-rated non-government sales, computes 1% of gross, regardless of category. VAT-exempt withholding is unresolved (Open Item 31). The server derives the rate; the request does not supply a rate ID. The stored rate ID remains null until the lookup mapping is confirmed (Open Items 30 and 36).
7. `Government` - checks `is_government`, VAT type and `sale_category`; receives net of VAT and the `Withholding2307` result. For VAT-inclusive government products only, computes total withholding as 6% of net of VAT (1% + 5%). For non-government sales, it leaves the `Withholding2307` result unchanged. Government with zero-rated VAT is unresolved (Open Item 32), and government services are unresolved (Open Item 33).
8. `TotalComputation` - recomputes gross total from the item quantities and unit prices, then recomputes VAT, net of VAT, withholding and amount due from the items and VAT/withholding profile. It compares recomputed `subtotal` (gross total), `vat_amount`, `withholding_amount` and `total` (amount due) with the amounts in the canonical payload. Amount due is gross total minus withholding; VAT is not subtracted again. Rounding is half-up to two decimals as an assumption pending iFixz confirmation (Open Item 28). The calculation rules for unresolved VAT/withholding combinations are not defined.

The canonical Accounting handler payload uses only the key names below; handlers enforce requiredness, and aliases are not part of this contract. This is the service-to-handler payload, not the HTTP request.

| Key | Type | Required | Meaning |
| --- | --- | --- | --- |
| `bitrix_client_ref` | non-empty string | Yes | Client reference used by `DealDetails`. |
| `items` | list of objects | Yes | Deal items used by `DealDetails`. Each item has exactly the keys below. |
| `items[].product_name` | non-empty string | Yes | Item description. |
| `items[].quantity` | positive integer | Yes | Item quantity. |
| `items[].unit_price` | non-negative `decimal(15,2)` value, represented as a decimal string | Yes | Selling price for the item. A zero is allowed only for a free/bundle item when the complete deal total is above zero and remains pending lead-dev confirmation. |
| `sale_category` | string enum: `products` or `services` | Yes | Category used by `Withholding2307`; requiredness is an assumption pending iFixz confirmation (Open Item 29). |
| `is_government` | boolean | Yes | Government profile flag used by `Government`; requiredness is an assumption pending iFixz confirmation (Open Item 29). |
| `unpaid_balance_result` | boolean | Yes | Result supplied to `UnpaidBalance`: whether previous unpaid deals were found. `true` produces a warning; `false` produces no warning. The service builds it from Zentra data only (Open Item 6). |
| `payment_mode_id` | positive integer or `null` | Yes | Selected payment-mode lookup ID checked by `PaymentMode`; `null` or a missing key fails the check. |
| `payment_term_id` | positive integer or `null` | Deferred | Selected client payment-term lookup ID passed to `PaymentTerms`; compatibility and requiredness remain deferred. |
| `vat_type_id` | positive integer or `null` | Yes | Selected VAT-type lookup ID checked by `VatType`; `null` or a missing key fails the check. The ID must identify `inclusive`, `zero-rated` or `exempt`. |
| `subtotal` | non-negative `decimal(15,2)` value, represented as a decimal string | Yes | Supplied gross total compared by `TotalComputation`. |
| `vat_amount` | non-negative `decimal(15,2)` value, represented as a decimal string | Yes | Supplied VAT amount compared by `TotalComputation`. |
| `withholding_amount` | non-negative `decimal(15,2)` value, represented as a decimal string | Yes | Supplied withholding compared by `TotalComputation`. |
| `total` | non-negative `decimal(15,2)` value, represented as a decimal string | Yes | Supplied amount due compared by `TotalComputation`. |

The `validate` HTTP request carries only five Accounting selections: `payment_mode_id`, `payment_term_id`, `vat_type_id`, `sale_category`, and `is_government`. The service builds the canonical payload from the deal's `bitrix_client_ref` and `items`, those selections, amounts calculated server-side with `AccountingTotalsCalculator`, and `unpaid_balance_result` from Zentra data only (Open Item 6). Clients can never supply amounts. `TotalComputation` re-verifies those server-calculated amounts; the merged handlers and their canonical payload contract are unchanged.

The Accounting chain returns warnings separately from blocking failures. The unpaid-balance warning and the payment-term warning are non-blocking, are returned by `validate`, are not persisted, and are not recorded as `check.failed`. A blocking failure stops the chain as specified in Section 7 and does not create or update a `deal_reviews` row or persist any review fields. On successful validation, one review row is created or overwritten for the deal and `validated_by` / `validated_at` are set; re-validating before approval overwrites the review. Once approved, `validate` returns `409` and does not change the review. Passing validation does not merge validation and approval.

An Accounting approver may return an `in_progress` Accounting stage to be corrected. `POST /deals/{deal}/accounting/return` requires `tracking.stage.approve` against the deal's Accounting stage. The request body requires `reason` as a string with a maximum length of 1000 characters; missing or invalid reason values return `422`. The stage must be `in_progress`; an `approved` deal or an already `returned` stage returns `409` and makes no change. On success, one transaction sets Accounting to `returned`, updates an existing `deal_reviews` row by setting `return_reason` and clearing `validated_by` and `validated_at`, writes `stage_events` `review.returned` with payload `{ "reason", "deal_review_id" }` (`deal_review_id` is nullable), and leaves every Purchasing stage and field unchanged. The payload's `deal_review_id` is the existing review row ID, or `null` when no review row exists; the endpoint never creates a `deal_reviews` row. The stage event actor and timestamp identify `returned_by` and `returned_at` in the `200` response.

`validate` is allowed on a returned Accounting stage as an exception to the stage guard. A successful validation sets the Accounting stage back to `in_progress`, creates or overwrites the review and sets `validated_by` / `validated_at`, and clears `return_reason`. A blocking validation failure leaves the stage `returned` and makes no review change. `approve` after a return but before successful re-validation returns `422` because the return has cleared validation; missing, invalid or not-yet-revalidated approval is never a stage-status `403`.

**Class `DealReview`:** `dealId`, `terms`, `paymentMode`, `taxProfile`, `total`, `validatedBy`, `approvedBy`. **Behaviors:** `computeTotals()`, `validate()`, `approve()`, `returnDeal()`, `requestPo()`.

### Stage 3 - Purchasing (class `PurchaseOrder`)

**What happens**
- OT-PU-01: List the deal's items for the PO. (The employee mostly **confirms** that item quantities from the deal are correct.)
- OT-PU-02: Add items to the PO (including items beyond the deal's list if the client added more before the PO is finalized).
- OT-PU-03: Source status: `customer_order`, `restock` or `reserved` (stock allocation). iFixz currently uses mainly `customer_order` and `reserved`.
- OT-PU-04: Set a supplier if needed. iFixz issues POs even when stock exists, so a PO may exist without a purchase from a supplier.
- OT-PU-05: A PO shows which deal it is for.
- OT-PU-06: Preview, then generate the PO.
- OT-PU-07: A deal may have **several POs** (for example items from different suppliers). Confirmed by iFixz (Deal #52837 has four).
- OT-PU-08: A **generated PO is locked.** To change it, the employee creates a **re-PO**: a new PO copying the old one's items with `replaces_po_id` set. When the re-PO is generated, the old PO becomes `superseded`.
- OT-PU-09: `unit_cost` on a PO item is the supplier buying price. It is never the price shown to the client.
- OT-PU-10: A PO carries **supplier terms** (see the seeded supplier list); the deal carries **client terms**.
- OT-PU-11: The `PO #` in the Bitrix24 card is the company's PO to its supplier.
- OT-PU-12: Restocking without a deal is allowed only with manager approval and an Open Stock tag. All employees may use open stock.
- OT-PU-13: Employees must be notified when stock exists so they use it before ordering, unless the stock is reserved for another deal.
- OT-PU-14: Purchasing adds status labels or remarks to problem cards. Ace or Don Don fixes problem cards and is notified.
- OT-PU-15: Don Don approves staff edits and all adjustments when a card moves to Purchasing.
- OT-PU-16: Any adjustment after a PO exists requires Don Don's approval.

**v1.10 Purchasing slice**
- The implemented create, preview and generate actions are `POST /deals/{deal}/purchase-orders`, `GET /purchase-orders/{po}/preview`, and `POST /purchase-orders/{po}/generate`.
- Create accepts `po_number` (required, unique, maximum 100 characters), `source_type`, nullable `supplier_name`, nullable `payment_term_id`, and `items[]` with `deal_item_id`, `quantity`, and `unit_cost`. Laravel structural validation uses the framework's default `422` response shape.
- `po_number` is a unique typed number; no format is inferred or enforced.
- `payment_term_id`, when supplied, must identify an active supplier payment term.
- `product_name` is copied from the linked deal item; it is not accepted or supplied independently in the create request.
- A new PO starts as `draft`. Draft POs are not active POs: they do not block creating a second PO and do not satisfy generated-PO coverage or duplicate checks.
- Create requires `tracking.act` against the deal's Purchasing stage and then runs `DealApproved`, followed by the Purchasing stage guard and the remaining Purchasing CoR checks. The stage guard permits only Purchasing `in_progress` or `partial` and returns `403`; after Purchasing is `done`, create returns `403`.
- Create check order: `DealApproved`, `HasItems`, `ItemQuantity`, `SourceType`, `Supplier`, `ItemPrice`, and `DuplicatePo`. `DealLink` is satisfied because the PO is created from the resolved `{deal}` route and the requested item links are checked against that deal.
- `DealApproved` requires the deal review's `approved_at` to be set.
- `HasItems` requires at least one item.
- `ItemQuantity` requires every `deal_item_id` to belong to the resolved deal and every requested quantity to exactly equal that deal item's quantity.
- `SourceType` permits only `customer_order` or `reserved` in this historical slice. Manager-approved restocking without a deal is handled by the separate restock endpoint and does not use this deal-create action.
- `Supplier` requires `supplier_name` for `customer_order`; it does not require a supplier name for `reserved`.
- `ItemPrice` requires `unit_cost` to be present and greater than zero.
- `DuplicatePo` rejects a repeated `deal_item_id` in one create request or an item already present on a generated PO. A draft PO does not block duplicate checks.
- Each failed create check returns `{ "check_name", "reason" }`, writes `check.failed` against the Purchasing stage in the same transaction, and creates no PO.
- Success creates the PO and items and writes `po.drafted`; it returns `201` with status `draft`.
- Preview requires `tracking.view` against the deal and returns no data if the user is unauthorized.
- Generate requires `tracking.act` against the deal's Purchasing stage and permits a PO only from status `draft`; a generated PO fails `422` with `PoLocked` and makes no change. Generate also requires Purchasing `in_progress` or `partial` and re-runs `DuplicatePo`; a `DuplicatePo` failure returns `422`, writes `check.failed` against Purchasing, and makes no PO or stage change.
- Generate runs in one transaction with row locks on the Purchasing stage. It sets the PO to `generated`, sets Purchasing `done` if every deal item is covered by a generated PO, otherwise sets Purchasing `partial`, and writes `po.generated`.
- If Purchasing becomes `done`, Inventory becomes `in_progress`.
- Generate dispatches `TrackingActionCompleted` after commit and dispatches `DealStageCompleted` after commit when Purchasing becomes `done`.
- Create and preview return the preview shape: `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `payment_term_id`, `status`, `items[]`, and `total`. Each item contains `po_item_id`, `deal_item_id`, `product_name`, `quantity`, `unit_cost`, and `line_total`. Generate returns the same preview shape plus `stages: { "purchasing", "inventory" }`. Money values, including `unit_cost`, `line_total`, and `total`, are two-decimal strings.
- `po.drafted` and `po.generated` are `stage_events` timeline entries.
- The add-item endpoint, re-PO endpoint, item-edit `PoLocked` behavior, manager-approved restock endpoint and PO lookup endpoint remain deferred and are not implemented by this historical slice.

**v1.15 Purchasing read slice**
- `GET /deals/{deal}/purchase-orders` lists every purchase order belonging to the resolved deal, regardless of PO status.
- The result is ordered by `po_id` ascending and uses the existing PO preview shape: `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `payment_term_id`, `status`, `items[]`, and `total`.
- PO items use exactly `po_item_id`, `deal_item_id`, `product_name`, `quantity`, `unit_cost`, and `line_total`. Money values use two-decimal strings.
- A deal with no purchase orders returns `{"data": []}`.
- The endpoint requires `tracking.view` against the resolved deal. It returns `401` when unauthenticated, `403` when unauthorized, and `404` when the deal does not exist.
- The endpoint is read-only. It makes no stage/status change, writes no `stage_events`, and dispatches no Laravel events.

**CoR (stops at first failure)**
1. `DealApproved` - validated and approved in Accounting.
2. `HasItems` - at least one PO item.
3. `ItemQuantity` - above zero and matches the request (the deal's items and quantities).
4. `SourceType` - customer order, restock or reserved.
5. `DealLink` - required unless restock.
6. `Supplier` - set when buying.
7. `ItemPrice` - unit cost is set.
8. `DuplicatePo` - item not already on an **active** PO (active means `generated`, `partially_received`, or `received`; draft, superseded, and cancelled POs do not count).
9. `PoLocked` - applies when editing: a `generated` PO cannot be changed (the employee must create a re-PO).

**Class `PurchaseOrder`:** `poNumber`, `dealId`, `supplierId`, `items`, `sourceType`, `status`, `longDescription`. **Behaviors:** `addItem()`, `setSource()`, `preview()`, `generate()`. **Note:** "generate" must at least create the PO record and move the deal forward; document output is deferred.

### Stage 4 - Inventory (class `ReceivingReport`)

**What happens**
- OT-IN-01: Check item availability against the PO; mark the receipt complete or incomplete.
- OT-IN-02: Arrange delivered items and attach the **DR** (delivery receipt).
- OT-IN-03: Only confirmed PO items add stock. **No manual add item.**
- OT-IN-04: Entering a PO number autofills the RR.
- OT-IN-05: **Partial RR is allowed.**
- OT-IN-06: **Deferred:** RR preview is not implemented in this slice. Generate the RR directly.
- OT-IN-07: Item history with serial number (S/N) per deal and per PO.
- OT-IN-08: **Deferred:** reservation figures on the Inventory dashboard are not implemented in this slice.
- OT-IN-09: Ace or the Inventory Assistant enters serial numbers.
- OT-IN-10: The technician checks the item, serial number and specifications.
- OT-IN-11: A mismatch is reported to Ace or the Inventory Assistant.
- OT-IN-12: A standard unit takes about 30 minutes to assemble.
- OT-IN-13: At Inventory completion, a permitted user decides whether the deal proceeds through Technical; if not, Technical is `not_required` and the deal proceeds directly to Invoicing.

Active PO status is `generated`, `partially_received`, or `received`. `draft`, `superseded`, and `cancelled` POs are not active.

**v1.13 Inventory slice**
- `GET /purchase-orders/lookup/{po_number}` is a read-only lookup. Only an unknown PO number uses route-level `tracking.act`. A known PO lookup requires `tracking.act` against that deal's Inventory stage and has no Inventory stage-status guard, so received POs can be looked up.
- The lookup response contains `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `status`, and `items[]` with `po_item_id`, `product_name`, `quantity_ordered`, `quantity_received`, and `quantity_open`. No costs are returned.
- Lookup on `draft` returns `422 PoExists`. Lookup on `superseded`, `cancelled`, or another closed/non-active PO returns `422 PoOpen`. Lookup on `received` returns `200` with `quantity_open = 0`. Lookup never writes history.
- `POST /receiving-reports` requires `tracking.act` against the resolved deal's Inventory stage. The stage guard permits only Inventory `in_progress` or `partial`; a known PO also uses the PO/CoR checks below.
- Request fields are `po_number` required, nullable `dr_number` maximum 100, and required non-empty `items[]` containing `po_item_id`, `quantity`, and optional `serials[]`. A missing or non-integer `quantity` is Laravel structural validation `422`; it does not run a CoR check or write history.
- Laravel structural validation uses the default `422` shape for `po_number`, `dr_number`, `items[]`, and item structure. `po_number` and non-empty `items[]` are required.
- A success response is `201` with `rr_id`, `rr_number`, `po_id`, `po_number`, `deal_id`, `dr_number`, `status`, `items[]`, `po_status`, and `stages: { "inventory" }`.
- Response `items[]` contains exactly `rr_item_id`, `po_item_id`, `product_name`, `quantity_received`, and `serials[]`.
- `rr_number` is generated by the server and unique. `dr_number` is nullable. `SerialNumber` and `DeliveryReceipt` requiredness are deferred; no serialized-item or DR-required flag exists.
- `Completeness` never fails. It sets RR `complete` if nothing on the PO remains open, otherwise `partial`. The PO becomes `received` if fully received and `partially_received` otherwise.
- Inventory becomes `done` only when every non-draft, non-superseded, non-cancelled PO for the deal is fully received. In this slice, this means every active PO has status `received`; an open or partially received active PO leaves Inventory `partial`.
- Inventory `done` sets `completed_at` and dispatches `DealStageCompleted` after commit. Partial leaves `completed_at` null. Neither transition changes Technical or Invoicing.
- Receiving restock POs, which have no deal, is deferred. The cancellation endpoint and PO cancellation behavior remain in the v1.11 contract but are not added to this receiving slice.
- Role-specific serial entry in OT-IN-09, technician verification in OT-IN-10 and OT-IN-11, and the Technical route decision in OT-IN-13 are not enforced as CoR checks in this slice.

**CoR (stops at first failure)**
1. `PoExists` - the PO exists and is not draft.
2. `PoOpen` - the PO status is `generated` or `partially_received`.
3. `ItemOnPo` - every received item belongs to the resolved PO.
4. `Quantity` - every quantity is positive, not above the PO item's open quantity, and no `po_item_id` is repeated in the request.
5. `SerialUnique` - serials are unique within the request and within `item_serials`, and serial count does not exceed quantity.
6. `Completeness` - sets RR status and never fails.

An unknown PO number uses route-level `tracking.act` and returns `422 PoExists` with no history. Every check failure for a known PO, including `draft`, `superseded`, and `cancelled`, writes `check.failed` on that PO deal's Inventory stage in the same transaction. Known PO authorization is checked against the resolved deal and Inventory stage. An unknown PO writes no history. A structural 422 also writes no history.

**Class `ReceivingReport`:** `rrNumber`, `poNumber`, `drNumber`, `items`, `serialNumbers`, `status`, `longDescription`, `history`. **Behaviors:** `matchPo()`, `markComplete()`, `generate()`, `updateStock()`.

**Stage status:** `partial` while at least one PO item is still open, `done` when all PO items for the deal are received.

### Stage 5 - Technical (internal key `technical`; existing/proposed data: `DealStage`, `DealItem`, `deal_technician_assignments`)

**What happens**
- OT-TE-01: Technical is an optional stage between Inventory and Invoicing. Deals requiring technical work (mostly unit/PC assembly and repairs) pass through it; other deals go directly from Inventory to Invoicing.
- OT-TE-02: Technicians are assigned to assemble the units, and completion of the technical work is monitored. The proposed per-deal assignment representation is in Section 3; per-unit allocation and who may assign remain open.
- OT-TE-03: Users can view item information and the completed product with its serial. Ace or the Inventory Assistant enters the serial; the technician verifies the item, serial number and specifications.
- OT-TE-04: Users verify that sales PO information from Bitrix24 matches the purchasing PO created in Zentra. Bitrix24 has sales PO information but no sales PO document. The fields compared and whether a mismatch blocks are unconfirmed; do not implement `SalesPoMatch` until confirmed.
- OT-TE-05: Monitor how long a deal stays in Technical, derived from the Technical `deal_stages.started_at` and `completed_at` values (`completed_at - started_at`), from when the stage becomes `in_progress` until it becomes `done`. No duration field is added; the target duration remains open.
- OT-TE-06: Team assumption pending iFixz confirmation (Open Item 26): a permitted user decides after Inventory is `done` whether Technical is required, a skipped Technical stage has status `not_required`, and Technical ends with an approval like other stages.

**CoR (stops at first failure)**
1. `SalesPoMatch` - proposed check only; do not implement until the compared fields and whether a mismatch blocks are confirmed.
2. `AssemblyComplete` - confirm the required technical work is complete; exact fields/checks remain open.
3. `CompletedUnitSerial` - show/confirm the completed product's serial only after its source and recording workflow are confirmed; do not assume `item_serials` represents it or design a new field yet.

These check names and exact blocking behavior are provisional until the open company-record details are confirmed.

**Representation:** Use the existing Technical `deal_stages` row for status and start/completion timestamps, proposed `deal_technician_assignments` rows for per-deal technician allocation, `stage_assignments` with `stage = 'technical'` for stage access, and deal items for item information. The completed-unit serial representation remains open; do not assume the existing `item_serials` table covers newly assembled units or design a serial field yet.

**Ending (team assumption, Open Item 26):** approval using `tracking.stage.approve`, followed by Technical `done` and Invoicing `in_progress`.

**v1.17 Technical slice**

The route decision, skipped status and approval ending are team assumptions pending iFixz confirmation. This slice does not implement `SalesPoMatch`, `AssemblyComplete`, `CompletedUnitSerial`, technician assignments, `technical/verify` or any serial field, so it runs no CoR checks.

*Route decision* - `POST /deals/{deal}/inventory/route`
- Request: `technical_required`, a required boolean.
- Requires `tracking.act` against the deal's Inventory stage. This is an exception to the stage guard, because Inventory is already `done`.
- Inventory must be `done`; otherwise `422` with no change.
- A deal is routed once. If Technical or Invoicing is no longer `not_started`, the call returns `409` with no change.
- `true`: Technical becomes `in_progress` and `started_at` is set. Invoicing stays `not_started`.
- `false`: Technical becomes `not_required` with null `started_at` and `completed_at`. Invoicing becomes `in_progress` and `started_at` is set.
- Success is `200 { "deal_id", "technical_required", "stages": { "inventory", "technical", "invoice" } }`, where each stage value is its status.
- Writes `technical.routed` on the `inventory` stage with payload `{ "technical_required" }`. It dispatches `TrackingActionCompleted` after commit and no `DealStageCompleted`.
- Deals whose Inventory was completed before this slice are routed with the same call.

*Approval* - `POST /deals/{deal}/technical/approve`
- No body. Requires `tracking.stage.approve` against the deal's Technical stage.
- Technical `done` returns `409`. Any other status except `in_progress` returns `403` (stage guard). Neither changes anything.
- Sets Technical `done` and `completed_at`, sets Invoicing `in_progress` and `started_at`, and writes `technical.approved` on the `technical` stage with payload `{ "approved_by", "approved_at" }`.
- Success is `200 { "deal_id", "approved_by", "approved_at", "stages": { "technical", "invoice" } }`.
- Dispatches `TrackingActionCompleted` and `DealStageCompleted` for Technical after commit.

*Read* - `GET /deals/{deal}/technical`
- Requires `tracking.view` against the deal.
- Returns `200 { "deal_id", "deal_number", "status", "started_at", "completed_at", "duration_seconds", "items": [{ "deal_item_id", "product_name", "quantity" }] }`.
- `status` is the Technical stage status. `duration_seconds` is `completed_at - started_at` in whole seconds, and `null` until both are set. No prices or serials are returned.
- The read changes nothing, writes no history and dispatches no event.

Both actions lock the affected stage rows and write the stage changes and history in one transaction. The new `technical.*` events are not added to the timeline endpoint in this slice.

A migration adds `not_required` to `deal_stages.status` on MySQL and SQLite and leaves existing rows unchanged.

### Stage 6 - Invoicing (internal key `invoice`; class `SalesInvoice`)

**What happens**
- OT-IV-01: Validate payment type and terms.
- OT-IV-02: Apply the VAT type (inclusive, zero-rated, government) and withholding from the approved profile.
- OT-IV-03: Compute gross, VAT and net.
- OT-IV-04: Generate the sales invoice (SI) from the deal.
- OT-IV-05: **Partial:** an SI is not required before every release; a delivery or turnover may proceed with a DR and warranty certificate.
- OT-IV-06: The employee assigned to the Invoicing stage invoices. (iFixz's current invoicer is JD; no separate role.)
- OT-IV-07: The invoice uses the **selling price** from the deal (set by Sales, margin included), never the PO `unit_cost`.
- OT-IV-08: Gross profit (default, not yet confirmed) = selling-price total minus PO `unit_cost` total.

**CoR (stops at first failure)**
1. `DealApproved` - approval still valid.
2. `ItemsReceived` - covered by an RR or reserved.
3. `NotInvoiced` - no double invoicing.
4. `PaymentTerms` - confirmed.
5. `VatType` - same as the approved profile.
6. `Withholding` - same as the approved profile.
7. `TotalComputation` - gross, VAT, net add up.

**Class `SalesInvoice`:** `invoiceNumber`, `dealId`, `items`, `vatType`, `withholding`, `total`, `grossProfit`. **Behaviors:** `computeTax()`, `computeProfit()`, `preview()`, `issue()`.

**v1.18 Invoicing slice**

One sales invoice per deal, for all of its items. Partial invoicing (AC-12), DR-only delivery, invoice cancellation and editing, and printed documents are deferred.

*Amounts* (two-decimal strings in responses; the client never supplies them)
- `gross` is the approved review's `subtotal`; `vat_amount`, `withholding_amount` and `total` (amount due) are copied from the same review.
- `net` is `gross` minus `vat_amount`.
- `gross_profit` is `gross` minus the sum of `quantity * unit_cost` over the items of the deal's POs, excluding `draft`, `superseded` and `cancelled` POs. It may be negative. This formula is the team default (Open Item 11).

*Checks, in order, stopping at the first failure*
1. `DealApproved` - the deal has a review with `approved_at`.
2. `ItemsReceived` - the Inventory stage is `done`.
3. `NotInvoiced` - the deal has no sales invoice.
4. `TotalComputation` - the review amounts still match the amounts recomputed from the deal items and the approved VAT and withholding profile.

`PaymentTerms`, `VatType` and `Withholding` are not separate checks in this slice, because the profile is copied from the approved review.

*Permission and stage guard (both endpoints)* - `tracking.act` against the deal's Invoicing stage, otherwise `403`. The stage must be `in_progress` or `partial`, otherwise `403`. The one exception: when the deal already has an invoice, the call reaches the checks and fails `NotInvoiced` with `422`.

*Preview* - `POST /deals/{deal}/invoice/preview`
- No body.
- Success is `200 { "deal_id", "deal_number", "vat_type_id", "withholding_2307_rate_id", "gross", "vat_amount", "net", "withholding_amount", "total", "gross_profit", "items": [{ "deal_item_id", "product_name", "quantity", "unit_price", "line_total" }] }`.
- A failed check returns `422`. Preview writes nothing, including `check.failed`, and dispatches no event.

*Issue* - `POST /deals/{deal}/invoice/issue`
- Request: `invoice_number` (required string, max 100, unique) and `si_date` (required, `Y-m-d`). Invalid values return Laravel's default `422` and write nothing.
- A failed check returns `422` and writes `check.failed` on the `invoice` stage, following the Purchasing check-failure response and payload.
- Success, in one transaction with the stage rows locked: creates the `issued` invoice, sets Invoicing `done` and `completed_at`, sets Delivery `in_progress` and `started_at`, and writes `invoice.issued` on the `invoice` stage with payload `{ "invoice_id", "invoice_number", "si_date", "total" }`.
- Success is `201` with the preview fields plus `invoice_id`, `invoice_number`, `si_date`, `status` and `"stages": { "invoice", "delivery" }`.
- Dispatches `TrackingActionCompleted` and `DealStageCompleted` for Invoicing after commit.

The `invoice.issued` event is not added to the timeline endpoint in this slice.

### Stage 7 - Delivery (class `Delivery`)

**What happens**
- OT-DL-01: Validate the schedule: **AM or PM** slot (set by AM or PM, per the diagram).
- OT-DL-02: The delivery crew sees items, payment type and address.
- OT-DL-03: Confirm the delivery status of items (partial deliveries allowed, using the DR).
- OT-DL-04: **COD:** confirm the payment was collected. For other payment modes, follow what Accounting set.
- OT-DL-05: Walk-in and pick-up go through Delivery only if the client wants it; this is rare.
- OT-DL-06: Delivery dashboard.
- OT-DL-07: Before delivery or turnover, a DR and warranty certificate are required. An SI is not required before every release.
- OT-DL-08: Record the actual delivery date so Logistec knows when the item was delivered.

**CoR (stops at first failure)**
1. `InvoiceOptional` - an SI is not required before every release; do not block delivery solely for a missing SI.
2. `ItemsAvailable` - in stock for this deal.
3. `Schedule` - date and AM or PM set.
4. `Address` - delivery address present.
5. `Personnel` - delivery staff assigned.
6. `SerialMatch` - units match the record.
7. `CodAmount` - collected amount recorded if COD.
8. `ReleaseDocuments` - DR and warranty certificate exist before delivery or turnover.
9. `Confirmation` - delivered items marked and actual delivery date recorded.

**Class `Delivery`:** `deliveryId`, `invoiceNumber`, `scheduleDate`, `slot (AM/PM)`, `address`, `status`. **Behaviors:** `schedule()`, `confirm()`, `collectCod()`.

**v1.19 Delivery slice**

One delivery per deal, for all of its items. Partial delivery (`delivered_items[]` and the `partial` status), release documents (DR and warranty certificate), `ItemsAvailable`, `SerialMatch`, walk-in and pick-up handling and the Delivery dashboard are deferred. Of the checks listed above this slice implements only `CodAmount` and one new check, `NotScheduled`. `InvoiceOptional` is not implemented, because of Open Item 47.

*Permission and stage guard (both endpoints)* - `tracking.act` against the deal's Delivery stage, otherwise `403`. The stage must be `in_progress`, otherwise `403`. The one exception: when the deal already has a delivery, scheduling reaches its check and fails `NotScheduled` with `422`. Invoicing activates Delivery only when an invoice is issued, so this guard is what requires an invoice before Delivery (Open Item 47); no separate invoice check is added.

*Schedule* - `POST /deals/{deal}/deliveries`
- Request: `schedule_date` (required, `Y-m-d`), `slot` (required, `AM` or `PM`), `address` (required string, max 500) and `personnel` (required array of 1 to 10 non-empty strings, each max 100). Invalid values return Laravel's default `422` and write nothing. A rule against past dates is deferred.
- Checks, in order, stopping at the first failure: 1. `NotScheduled` - the deal has no delivery.
- A failed check returns `422` and writes `check.failed` on the `delivery` stage, following the Purchasing check-failure response and payload.
- Success, in one transaction with the stage rows locked: creates the `scheduled` delivery with the deal's `invoice_id`, leaves Delivery `in_progress`, and writes `delivery.scheduled` on the `delivery` stage with payload `{ "delivery_id", "schedule_date", "slot" }`.
- Success is `201 { "delivery_id", "deal_id", "invoice_id", "schedule_date", "slot", "address", "personnel", "cod_collected_amount": null, "delivered_at": null, "status": "scheduled" }`.
- Dispatches `TrackingActionCompleted` after commit. `DealStageCompleted` is not dispatched, because the stage is not complete.

*Confirm* - `POST /deliveries/{delivery}/confirm`
- Request: `cod_collected_amount` (nullable, numeric, at least 0, at most two decimals). Invalid values return Laravel's default `422` and write nothing. `delivered_items[]` is deferred.
- The deal is COD when the approved review's payment mode is named `COD` (the slice's migration adds that mode).
- Checks, in order, stopping at the first failure: 1. `CodAmount` - for a COD deal, `cod_collected_amount` is present (zero is accepted). For any other payment mode the field is ignored and stored as `null`.
- A failed check returns `422` and writes `check.failed` on the `delivery` stage.
- Success, in one transaction with the stage rows locked: sets the delivery `delivered`, sets `delivered_at` to the server time and stores `cod_collected_amount` (COD only), sets Delivery `done` and `completed_at`, sets Collection `in_progress` and `started_at`, and writes `delivery.confirmed` on the `delivery` stage with payload `{ "delivery_id", "delivered_at", "cod_collected_amount" }`.
- Success is `200` with the schedule response fields as updated plus `"stages": { "delivery", "collection" }`.
- In responses `schedule_date` is `Y-m-d`, `delivered_at` is `Y-m-d H:i:s` in the application timezone, and `cod_collected_amount` is a two-decimal string (or `null`).
- Dispatches `TrackingActionCompleted` and `DealStageCompleted` for Delivery after commit.

The `delivery.scheduled` and `delivery.confirmed` events are not added to the timeline endpoint in this slice.

### Stage 8 - Collection (class `Payment`)

**What happens**
- OT-CO-01: Multiple payments per deal; record the type, amount and date of each.
- OT-CO-02: Show latest payment date, due date and unpaid amount.
- OT-CO-03: Payment history is **hidden until opened** (collapsed in the UI).
- OT-CO-04: Show amount, paid and unpaid.
- OT-CO-05: Track 2307 certificate and applied taxes.
- OT-CO-06: Show salesman and credit terms.
- OT-CO-07: Collection dashboard.
- OT-CO-08: `closeDeal()` completes the deal when the balance is zero.
- OT-CO-09: Supported straight payments are cash, GCash and card. Supported terms are installment/PDC with 7, 15, 30, 45 or 60 days; COD is collected on arrival.
- OT-CO-10: A Complete button is available. Completeness is determined by the PO tagged to the deal.
- OT-CO-11: Notify on partial payment even after items have been released.
- OT-CO-12: Cheque numbers need not be unique.
- OT-CO-13: The cashier (currently RB) records payments.
- OT-CO-14: If the collected amount differs from the amount due, report it to the Delivery manager (Logistec head) so Sales can update the deal.
- OT-CO-15: The due date is counted from the SI date.
- OT-CO-16: Record the actual delivery date so it is available to Logistec.
- OT-CO-17: Send an SOA reminder to the client when the balance is overdue.
- OT-CO-18: Whether to hold or continue a new deal despite an overdue balance depends on payment terms and is decided in Accounting.
- OT-CO-19: The client gives 2307 after collection, with timing dependent on the client. Until confirmed, track only companies with 2307 not yet given; do not record real client names in this specification.

**CoR (stops at first failure)**
1. `InvoiceExists` - payment links to an SI.
2. `PaymentMode` - method is recorded.
3. `PaymentDetails` - amount and date present; cashier records the payment.
4. `Reference` - record cheque or transfer reference when applicable. Cheque numbers need not be unique.
5. `AmountLimit` - a difference from the amount due is reported to the Delivery manager, not silently accepted or rejected.
6. `Certificate2307` - record 2307 status and the companies where 2307 is not yet given.
7. `TermsDueDate` - due date is counted from the SI date; delivery date is recorded; overdue sends an SOA reminder.
8. `Verification` - payment is confirmed; notify on partial payment even after release.
9. `Completeness` - the Complete button is available; completeness is based on the PO tagged to the deal.

**Class `Payment`:** `paymentId`, `invoiceNumber`, `amount`, `method`, `paidAt`, `dueDate`, `has2307`, `paidAmount`, `unpaidAmount`, `latestPaymentDate`, `appliedTaxes`, `salesman`, `creditTerms`. **Behaviors:** `record()`, `verify()`, `getBalance()`, `closeDeal()`.

---

## 4. Roles, Permissions & Authorization

### Actors
Super Admin, Department Head and Department Employee (the three platform roles). Don Don validates and approves Accounting. Sir Kai only views and edits in operations and does not approve. Separate logins may exist; the system records `validated_by` and `approved_by` separately. Sales employees get a Zentra login to view progress.

### Actions (defined in `Auth/SPEC.md`, Sections 4 and 4A)

| Role | Action | Scope | Notes |
| --- | --- | --- | --- |
| `super_admin` | `tracking.view`, `tracking.act`, `tracking.stage.approve`, `tracking.approve_process`, `tracking.import.retry`, `tracking.assign` | `all` | Includes Sir Don / Sir Kai when they act as heads |
| `dept_head` | `tracking.view`, `tracking.act`, `tracking.stage.approve`, `tracking.approve_process`, `tracking.import.retry` | `all` | All stages; approves the whole process |
| `dept_head` | `tracking.assign` | `department` | Assigns stages to `employee` users in their own department |
| `employee` | `tracking.view` | `own` | Sales: only deals where `sales_owner_user_id` is the user. Anyone with at least one stage assignment views every deal, read-only |
| `employee` | `tracking.act`, `tracking.stage.approve` | `own` | Only the stage(s) the employee is assigned to in `stage_assignments`, including `technical` |

`Deal` and `DealStage` implement the `ScopeResolvable` contract from the Auth spec. Sales employees are ordinary `employee` users with no stage assignment.

### Guardrails
- **Stage guard:** an action on stage S is allowed only if the user has `tracking.act` for S (a row in `stage_assignments`, or a head/admin role) **and** the deal's stage S is `in_progress` or `partial`. A `not_required` stage cannot be acted on. Otherwise `403`. The one exception is `inventory/route`, which acts on Inventory after it is `done` (Stage 5).
- **Accounting return guard:** `return` requires `tracking.stage.approve` against the Accounting stage and is allowed only when Accounting is `in_progress`. Lack of permission returns `403`; an otherwise authorized call on `done`/`approved` or `returned` returns `409`, not `403`, and makes no change. `validate` is explicitly allowed on `returned`; successful re-validation makes it `in_progress`. `approve` on `returned` before re-validation returns `422`, not `403`; the general validate/approve stage-status guard remains open under Open Item 39.
- **Prior-stage guard:** a stage can start only when the previous required stage is `done` (or `partial` where the diagram allows partial flow, e.g. Inventory -> Invoicing by DR). For the Technical branch, Invoicing follows Technical; when Technical is skipped, Invoicing follows Inventory directly. Otherwise `422` with the failing check.
- **Read-only guard:** a user can view other stages' deals but never act on them.
- **Technician assignment guard:** proposed per-deal technician assignments do not grant access; technicians still need `stage_assignments` for Technical stage access. Who may assign technicians remains open.
- **Sales guard:** Sales employees (employees with no stage assignment) see only their own won deals and never pass an action check.
- **Approval guard:** Accounting `validate` and `approve` are separate calls; both are recorded with the user id and timestamp. Don Don performs both. Sir Kai has no operation approval authority. Don Don approves staff edits, adjustments made when moving to Purchasing, and adjustments after a PO exists. **Team assumption, pending iFixz confirmation:** staff edits are allowed in every stage and this Don Don edit-adjustment approval rule applies in every stage. Sir Kai otherwise only views and edits. Any stage approval requires `tracking.stage.approve` checked against that specific deal and stage.
- **Auth dependency (drafted):** `Auth/SPEC.md` Section 4A defines the `tracking.*` actions, the seeded matrix and how `own` scope is resolved for deals and stages. `stage_assignments` stays owned by this module. A route middleware check without a bound model passes any granted scope, so controllers must re-check with the `Deal` or `DealStage` as the target before acting.
- **Specific-target authorization:** every endpoint operating on a deal or stage must authorize against the resolved deal and relevant stage, not only the route-level permission or an unbound action. List endpoints must filter each result by the same deal/stage rules. Assignment endpoints must check the target employee and requested stage(s). An unauthorized request is refused (`403`); tests must prove a user authorized for one deal/stage cannot access or act on another.

- **Manual import in this slice:** `POST /api/v1/order-tracking/deals` requires `tracking.import.retry`; this permission is provisional pending iFixz confirmation.

---

## 5. API Endpoints & Contracts

Prefix `/api/v1/order-tracking`. All routes use `auth:sanctum`, `user.active` plus the gate shown. For every endpoint operating on a deal or stage, the controller resolves the target and checks permission against that specific deal and stage; route middleware alone is insufficient. Stage-action routes also run the stage guard in Section 4. Stage history, including `check.failed`, is written synchronously in the same database transaction as the action. After the transaction commits, the application dispatches Laravel events; listeners handle Bitrix24 write-back and notifications only.

| Method | Endpoint | Auth / Middleware | Request | Response |
| --- | --- | --- | --- | --- |
| `GET` | `/deals` | `can:tracking.view` | Query: `stage`, `status`, `q` (deal number), `page` | `200` paginated deals with per-stage status, scoped by role |
| `GET` | `/deals/{deal}` | `can:tracking.view,deal` | | `200` deal, items, `deal_stages`, derived overall status |
| `GET` | `/deals/{deal}/timeline` | `can:tracking.view,deal` | | `200` `stage_events` in order (history) |
| `GET` | `/deals/{deal}/purchase-orders` | `can:tracking.view,deal` | | `200` `{"data":[...]}`; every PO for the deal in every status, ordered by `po_id` ascending; each entry uses exactly the existing PO preview shape; `{"data":[]}` for a deal with no POs; `401` unauthenticated, `403` unauthorized, `404` unknown deal |
| `POST` | `/deals/{deal}/cancel` | `can:tracking.stage.approve,dealStage` + manager role | No body or required reason | `200` deal cancelled; release reserved stock not yet invoiced and cancel the PO if stock has not been received; `403` for non-managers |
| `POST` | `/deals/{deal}/accounting/validate` | `can:tracking.act` + stage guard; `returned` is explicitly allowed | Accounting selections listed in Stage 2; no alias keys | `200` validated review and non-persisted warnings; `422` blocking check failure; `409` if already approved |
| `POST` | `/deals/{deal}/accounting/approve` | `can:tracking.stage.approve` + stage guard | No body | `200` approved review and stage statuses; `422` if never validated or if not revalidated after return; `409` if already approved |
| `POST` | `/deals/{deal}/accounting/return` | `auth:sanctum` + `can:tracking.stage.approve,dealStage` | JSON `{ "reason": "required string, max 1000" }` | `200` `{ "deal_id", "stage": "accounting", "status": "returned", "reason", "returned_by", "returned_at" }`; `422` missing/invalid reason; `409` if Accounting is not `in_progress`; `403` missing permission; `401` unauthenticated |
| `POST` | `/deals/{deal}/purchase-orders` | `can:tracking.act` + stage guard | `po_number` (required, unique, max 100), `source_type`, nullable `supplier_name`, nullable `payment_term_id`, `items[]` `{deal_item_id, quantity, unit_cost}` | `201` draft PO preview; `422` `DealApproved`/`HasItems`/`ItemQuantity`/`SourceType`/`Supplier`/`ItemPrice`/`DuplicatePo` check failure; structural errors use Laravel's default `422`; `403` permission or Purchasing stage guard |
| `POST` | `/purchase-orders/{po}/items` | `can:tracking.act` | `product_name`, `quantity`, `unit_cost` | **Deferred (not in the v1.10 slice).** Existing contract: `200`, or `422` (`PoLocked`) if the PO is already `generated`; add-item and item-edit `PoLocked` behavior remain deferred. |
| `GET` | `/purchase-orders/{po}/preview` | `can:tracking.view` | | `200` the preview shape defined in Stage 3; `403` without deal-view authorization |
| `POST` | `/purchase-orders/{po}/generate` | `can:tracking.act` + stage guard | | `200` preview shape plus Purchasing/Inventory stages; PO `generated` and locked; `422` `PoLocked` for a generated PO or other generate-time check failure; `403` permission or Purchasing stage guard |
| `POST` | `/purchase-orders/{po}/re-po` | `can:tracking.act` + stage guard | | **Deferred (not in the v1.10 slice).** Existing contract retained: `201` new draft PO copying the items, with `replaces_po_id` set; `422` if the PO is not `generated` |
| `POST` | `/purchase-orders/restock` | `can:tracking.act` + manager approval | Open-stock restock details | `201` restock PO tagged `Open Stock`; stock visibility notification is sent to employees |
| `GET` | `/purchase-orders/lookup/{po_number}` | Unknown PO: route-level `tracking.act`; known PO: `tracking.act` on resolved Inventory stage, no stage-status guard | | `200` PO lookup with open-item quantities and no costs; `422 PoExists` for draft, `422 PoOpen` for superseded/cancelled/non-active, received lookup succeeds with zero open quantities; no history |
| `POST` | `/receiving-reports` | `can:tracking.act` against resolved Inventory stage + stage guard | `po_number` required; nullable `dr_number` max 100; required non-empty `items[]` `{po_item_id, quantity, serials[] optional}` | `201` `{rr_id, rr_number, po_id, po_number, deal_id, dr_number, status, items[], po_status, stages: {inventory}}`; Laravel structural `422`; known-PO CoR `422` with `check.failed`; unknown PO `422 PoExists` with no history |
| `POST` | `/deals/{deal}/inventory/route` | `can:tracking.act` against the Inventory stage; allowed after Inventory is `done` | `technical_required` (required boolean) | `200` route result; `422` invalid body or Inventory not `done`; `409` already routed |
| `GET` | `/deals/{deal}/technical` | `can:tracking.view,deal` | | `200` Technical status, timestamps, `duration_seconds` and items as defined in Stage 5; no serial in this slice |
| `POST` | `/deals/{deal}/technical/verify` | `can:tracking.act` + Technical stage guard | | Proposed only; do not implement the `SalesPoMatch` check until compared fields and whether mismatch blocks are confirmed |
| `POST` | `/deals/{deal}/technical/approve` | `can:tracking.stage.approve` + Technical stage guard | No body | `200` Technical `done`, Invoicing `in_progress`; `409` already `done`; `403` permission or stage guard |
| `POST` | `/deals/{deal}/technical/technicians` | Proposed: authorization against the specific deal and Technical stage; assignment permission/eligible role TBD | `user_ids[]` | Proposed: creates per-deal technician assignment rows; `assigned_by` is the actor and `assigned_at` is recorded |
| `POST` | `/deals/{deal}/invoice/preview` | `can:tracking.act` + stage guard | No body | `200` preview as defined in Stage 6; `422` check failure, nothing written; `403` permission or stage guard |
| `POST` | `/deals/{deal}/invoice/issue` | `can:tracking.act` + stage guard | `invoice_number`, `si_date` | `201` sales invoice; `422` invalid body or check failure; `403` permission or stage guard |
| `POST` | `/deals/{deal}/deliveries` | `can:tracking.act` + stage guard | `schedule_date`, `slot`, `address`, `personnel[]` | `201` the scheduled delivery (see the v1.19 Delivery slice) |
| `POST` | `/deliveries/{delivery}/confirm` | `can:tracking.act` + stage guard | `cod_collected_amount` (COD only); `delivered_items[]` is deferred | `200` the delivered delivery plus the Delivery and Collection stage statuses |
| `POST` | `/invoices/{invoice}/payments` | `can:tracking.act` + stage guard | `amount`, `method`, `paid_at`, `reference_no`, `has_2307` | `201`, or `422` |
| `POST` | `/deals/{deal}/complete` | `can:tracking.act` + Collection stage guard | | `200` if the PO tagged to the deal establishes completeness; otherwise `422` |
| `POST` | `/payments/{payment}/verify` | `can:tracking.act` | | `200` |
| `GET` | `/invoices/{invoice}/balance` | `can:tracking.view` | | `200` paid, unpaid, latest payment date, due date |
| `GET` | `/dashboards/{stage}` | `can:tracking.view` | `stage` in `inventory`, `delivery`, `collection` | `200` stage figures; Inventory reservation figures are deferred |
| `GET` | `/import-failures` | `can:tracking.import.retry` | Query: `status` | `200` |
| `POST` | `/import-failures/{failure}/retry` | `can:tracking.import.retry` | | `200` (re-runs Lead CRM checks) or `422` (fails again, notify); `503` if the deal source is unavailable, without changing the failure |
| `GET` | `/lookups/{type}` | `can:tracking.view` | `type` in `payment-modes`, `payment-terms`, `vat-types`, `withholding-rates`. For `payment-terms`, query `kind=supplier` or `kind=client` | `200` |
| `GET` | `/my-stages` | `can:tracking.view` | | `200` the stages assigned to the current user (the UI uses it to show or hide action buttons) |
| `GET` | `/stage-assignments` | `can:tracking.assign` | Query: `stage`, `user_id` | `200` assignments the actor may manage (department-limited for `dept_head`) |
| `PUT` | `/users/{user}/stage-assignments` | `can:tracking.assign,user` | `stages[]` (values from the `stage` enum) | `200` replaces the user's assigned stages; `422` if the user is not an `employee`; audited as `tracking.assignment.updated` |

**Authorization note:** route middleware without a bound model (for example `can:tracking.act`) returns `true` for any granted scope. Every deal/stage endpoint must resolve the deal and its relevant `DealStage`, then call `$user->hasAction($action, $dealStage)` before acting; where the operation is deal-wide, also check the deal target. This applies to PO, RR, Technical, invoice, delivery and payment routes. `tracking.stage.approve` is mandatory for approval actions. List endpoints filter their query by the same rules (see `Auth/SPEC.md`, Section 4A).

**Accounting API response contract**
- `validate` returns `200` with `{ "review": { "deal_review_id", "deal_id", "payment_mode_id", "payment_term_id", "vat_type_id", "sale_category", "is_government", "withholding_2307_rate_id", "subtotal", "vat_amount", "withholding_amount", "total", "validated_by", "validated_at", "approved_by", "approved_at" }, "warnings": [{ "code", "message" }] }`. Before approval, `approved_by` and `approved_at` are `null`. `subtotal`, VAT, withholding and amount due are server-calculated; `total` means amount due. `withholding_2307_rate_id` remains `null` until the `withholding_rates` mapping is confirmed (Open Item 30). `warnings` contains any unpaid-balance warning and a warning with message `payment-term check not enforced yet`. Warning contents are response-only and not stored on `deal_reviews`.
- `approve` returns `200` with `{ "deal_review_id", "deal_id", "approved_by", "approved_at", "stages": { "accounting": "done", "purchasing": "in_progress" } }`.
- `review.approved` is an Accounting `stage_events` entry. Its payload is `{ "deal_review_id", "validated_by", "approved_by", "approved_at" }`; the event's `actor_user_id` is the approving user.
- `return` returns `200` with `{ "deal_id", "stage", "status", "reason", "returned_by", "returned_at" }`. `stage` is always `accounting` and `status` is always `returned`. `returned_by` is the authenticated user ID and `returned_at` is the transaction timestamp. Missing or invalid `reason` returns `422`; an authorized call for a non-`in_progress` Accounting stage returns `409` with no changes. The route requires `tracking.stage.approve` checked against the resolved Accounting stage.
- `GET /deals/{deal}/timeline` includes `review.returned` among the ordered Accounting history. `review.returned` payload is `{ "reason", "deal_review_id" }`; `deal_review_id` is nullable. Only `review.returned` is specified to carry a `reason` field.

Manual and read contracts for this slice:

- `POST /deals` accepts the canonical Lead CRM JSON payload and calls `DealImportService::import()`; success is `201`, import-chain failures are `422`, and structural validation uses Laravel's default `422` shape. The request limits are `bitrix_deal_id` at 50 characters, `deal_number` at 100 characters, `bitrix_client_ref` at 100 characters, `items[].product_name` at 255 characters, `items[].quantity` at the unsigned-integer maximum `4294967295`, and `items[].unit_price` at `9999999999999.99` with at most 2 decimal places. Rejected structural values create no deal, import failure, or stage event.
- `GET /deals` uses the existing deal-stage and role visibility rules, with `stage`, `status`, `q`, `page`, `per_page`, and `sort` query parameters.
- `GET /deals/{deal}` returns the deal, items, ordered stage statuses, and Accounting review summary.
- `GET /deals/{deal}/timeline` returns deal-bound stage events in order (by creation time, then `event_id`). The returned event types are `deal.imported`, `check.failed`, `review.validated`, `review.approved`, `review.returned`, `po.drafted`, `po.generated`, and `rr.generated`; other event types are not returned until their slices are specified, and later-stage tables that do not exist yet do not add invented timeline events. Each returned event has exactly `event_id`, `type`, `stage`, `user_id`, and `occurred_at`; only `review.returned` adds `reason` and `deal_review_id`.
- `GET /lookups/{type}` and `GET /my-stages` return active lookup rows and the authenticated user's deduplicated stage assignments respectively.

### Laravel event contract
- Write the action's `stage_events` row synchronously in the same database transaction as the action; this includes `check.failed`. Rows remain append-only.
- A successful Accounting validation persists or overwrites the deal's single `deal_reviews` row, sets `validated_by` and `validated_at`, and writes `review.validated` in the same transaction. A failed validation writes no review data; its blocking `check.failed` history follows the CoR rule.
- Accounting approval writes `approved_by`, `approved_at`, Accounting `done`, Purchasing `in_progress`, and `review.approved` in one database transaction. A repeat approval or validation after approval makes no change and returns `409`.
- Successful Purchasing create writes the draft PO and `po.drafted` in one transaction. Successful Purchasing generate sets the PO and stage statuses and writes `po.generated` in one transaction; `check.failed` is written for a create/generate blocking check in the same transaction.
- Accounting return writes Accounting `returned`, updates only an existing `deal_reviews` row's `return_reason` and clears `validated_by` / `validated_at`, and writes `review.returned` with `{ "reason", "deal_review_id" }` in one transaction. It does not create a review row and does not change Purchasing. An otherwise authorized repeat return or return after approval is `409` with no change. Successful re-validation sets Accounting back to `in_progress` and clears `return_reason`; a blocking failure leaves it `returned`.
- A failed import with no deal writes `stage_events.deal_id = null` only for `stage = lead_crm` and `event_type = check.failed`; the payload identifies the Bitrix24 deal and failure.
- Dispatch `TrackingActionCompleted` only after the transaction commits; dispatch `DealStageCompleted` after the transaction commits when a stage transitions to `done`. Both carry the deal, stage, actor, event type and relevant payload.
- `WriteTrackingChangeToBitrix24` listens for applicable changes and queues the outbound write-back.
- `NotifyTrackingSubscribers` listens for configured Technical/stage notifications. Import-failure notifications are deferred.
- These are Laravel events and listeners using publish-subscribe; no external message broker is used. Listeners handle Bitrix24 write-back and notifications only, not history. Listener failure does not undo the committed action or history; failed listener work is logged and retried, including Bitrix24 write-back.

### Bitrix24 integration contract
- **Inbound:** automatic, read-only in this slice. Poll every 5 minutes; call `crm.stagehistory.list` with `entityTypeId=2`, `filter[STAGE_ID]=WON`, and `filter[>=CREATED_TIME]=...`, with no page-size parameter. Bitrix24 returns 50 records per page. Use the top-level `next` value as `start=<next>` on the next request and stop when `next` is absent. History `OWNER_ID` is the deal ID; history `ID` is only the stage-history record ID. Ignore won records before `BITRIX24_IMPORT_FROM`, read each remaining deal with `crm.deal.get`, read product rows with `crm.deal.productrows.get`, map the canonical payload, and run Lead CRM checks. The deal's current CRM stage is not consulted or required because it leaves Sale Process quickly. A silent duplicate means no failure row or event. Reflecting later edits in Bitrix24 as `bitrix.inbound_change` is deferred. The reader's HTTP code is covered only by fake HTTP responses and made-up data; no secret or real client data is used.
- **Outbound (write-back):** no write-back is implemented in this slice. Existing/future outbound contracts remain deferred and no inbound implementation may call a write-back endpoint or alter Bitrix24.
- **PO write-back:** generated POs are written to the Bitrix24 fields iFixz already uses: "Supplier PO Number" (holds several values), "PO Created Date" and "Supplier Name". The "TPC Amount" field is empty on Deal #52837 and its meaning is unconfirmed, so it is not written until iFixz explains it. Stage changes also appear in the Bitrix24 deal timeline today ("Stage changed: Purchasing -> Inventory"); write-back should keep the stage in step.
- **Conflicts:** Zentra's computed totals win. Polling is resolved for this slice: every 5 minutes with a 5-minute overlap and manual retry through `DealSource`; inbound webhook URL configuration remains in `BITRIX24_WEBHOOK_URL` (Open Item 16).

---

## 6. Implementation Plan

Build incrementally by layer, in this order of value (20/80): first make a deal move through the stages correctly, then dashboards and polish.

1. **Data Layer:** Migrations for the tables in Section 3, models, relationships, factories and seeders (lookup defaults, `stage_assignments` sample data). Include the proposed `deal_technician_assignments` table. Extend both stage enums with `technical`; retain `invoice` as the internal key. The `not_required` status is added in v1.17 (team assumption, Open Item 26).
2. **Application Layer:**
   - `DealImportService` (canonical payload, Lead CRM CoR, `import_failures`, retry). Retry reads the current payload through `DealSource`; the default binding reports `503` while Bitrix24 is disconnected.
   - A shared CoR base (`Handler` chain: each handler returns pass or `(check, reason)`), with one chain per stage (Section 3A).
   - Stage services: `AccountingService`, `PurchasingService`, `InventoryService`, `TechnicalService`, `InvoiceService`, `DeliveryService`, `CollectionService`.
   - `StageStatusService` (per-stage status and derived overall status).
   - Write `stage_events` synchronously in the same database transaction as each action, including `check.failed`.
   - Dispatch Laravel events `TrackingActionCompleted` and `DealStageCompleted` after commit; listeners `WriteTrackingChangeToBitrix24` and `NotifyTrackingSubscribers` handle side effects only. No external message broker; listener failures do not roll back committed actions/history and Bitrix24 write-back is retried.
   - `BitrixSyncService` (read-only inbound polling, deal/product reads, canonical mapping, duplicate suppression) and `DealSource` backed by the same reader for manual retry. Import-failure notifications are deferred. No write-back in this slice.
3. **Middleware & Authorization:** `tracking.*` actions in `App\Support\Action`, gates, policies, stage guard and prior-stage guard. `Deal` and `DealStage` implement the `ScopeResolvable` contract (`Auth/SPEC.md`, Section 4A). Stage assignment endpoints live in this module.
4. **Client / HTTP Layer:** FormRequests, API Resources, controllers, routes, per Section 5. Dashboards last.

**Laravel mapping notes**
- Per-stage checks live in the application layer, **not** in the ETL.
- File imports are cleaned in Laravel by the Module Registry importer. The separate Python ETL was removed.
- The Module Registry (`aggregate_record`) is not used for this workflow. Order Tracking is one built-in feature with the deal number as its aggregate identifier (confirm with the lead dev).

---

## 7. Rules & Methodology

- **20/80 Principle:** Keep the first version simple. A deal must move stage to stage correctly before anything else (document layouts, admin editors, PO duplicate edge cases are later).
- **SDD -> TDD Order:**
  1. Write and finalize this `SPEC.md` first.
  2. Write failing feature/unit tests matching the spec (use the requirement IDs `OT-*` and the CoR check names).
  3. Implement the code until all tests pass.
- **Sanitize before comparing.** Any Bitrix24 value used for matching or filtering (stage names such as "Deal won", payment terms, remarks) must first have invisible characters removed (zero-width characters `U+200B`-`U+200D`, `U+2060`, `U+FEFF`, non-breaking spaces), whitespace collapsed and trimmed, and be compared case-insensitively.
- **CoR rule:** checks run synchronously in the listed order. The first blocking failure stops the chain, returns the check name and reason, and writes a `check.failed` row synchronously in the same database transaction. Warning-only results are returned separately from failures, do not stop the chain, and are not written as `check.failed`. For Accounting, the unpaid-balance and payment-term warnings are warning-only. A failed Accounting validation writes no review data; passing validation persists the review. A successful validation, with payment-term fit explicitly not enforced yet, is the precondition for `approve`. CoR determines whether an action is allowed; events announce actions that have already happened.
- **Purchasing create/generate rule:** create requires `tracking.act` against the resolved deal's Purchasing stage and is allowed only when the Purchasing stage is `in_progress` or `partial`; missing permission or an unauthorized target returns `403`, and create after Purchasing is `done` also returns `403`. Create runs `DealApproved` before the create CoR. Create must then pass `HasItems`, `ItemQuantity`, `SourceType`, `Supplier`, `ItemPrice`, and `DuplicatePo` in that order. `DealLink` is satisfied by the route and the item-link check. A failed check returns `{ "check_name", "reason" }`, writes `check.failed` for the Purchasing stage synchronously, and creates no PO. Laravel structural validation failures use the framework's default `422` response. A successful create is `201` with status `draft` and writes `po.drafted`; stage statuses remain unchanged.
- **Draft PO rule:** draft POs are not active POs. A draft PO does not block item creation or generation coverage. It does not satisfy receiving or active-PO duplicate/coverage checks. Restock POs and PO item editing are deferred.
- **Active PO rule:** active PO status is `generated`, `partially_received`, or `received`. Purchasing `DuplicatePo` and coverage checks treat every active PO like a generated PO for item ownership and deal-item coverage. Draft, superseded, and cancelled POs do not claim items.
- **Inventory receiving rule:** lookup is read-only. Unknown PO numbers use route-level `tracking.act`; known PO lookup uses `tracking.act` against the resolved deal's Inventory stage without a stage-status guard. Draft lookup fails `422 PoExists`, superseded/cancelled lookup fails `422 PoOpen`, received lookup succeeds with zero open quantities, and lookup never writes history.
- **Receiving transaction rule:** receiving runs in one transaction with row locks on the resolved PO and Inventory stage. `po_number` and non-empty `items[]` are structural requirements; missing or non-integer `quantity` is Laravel structural `422` and writes no history. The known-PO CoR runs `PoExists`, `PoOpen`, `ItemOnPo`, `Quantity`, `SerialUnique`, and `Completeness` in order. Structural validation and unknown-PO `PoExists` create no receiving or stage data and unknown-PO `PoExists` writes no history.
- **Receiving failure rule:** every check failure for a known PO, including `PoExists` for draft, `PoOpen` for superseded/cancelled, `ItemOnPo`, `Quantity`, `SerialUnique`, and later chain failures, writes `check.failed` against the resolved deal's Inventory stage in the same transaction and creates no RR, RR item, or serial. It changes no PO or stage status. An unknown PO writes no history.
- **Receiving persistence rule:** success writes RR, RR items, and serial rows; sets RR `complete` or `partial`; sets PO `received` or `partially_received`; and updates Inventory `done` or `partial` in one transaction. Inventory `done` sets `completed_at`, writes `rr.generated`, and dispatches `TrackingActionCompleted` plus `DealStageCompleted` after commit. Partial leaves `completed_at` null and dispatches `TrackingActionCompleted` after commit for `rr.generated`. `check.failed` dispatches `TrackingActionCompleted` after commit. Technical and Invoicing remain unchanged.
- **Purchasing preview/generate rule:** preview requires `tracking.view` against the deal. Generate requires `tracking.act` against the deal and requires a `draft` PO; a generated PO fails `422 PoLocked` without changes. Generate requires Purchasing `in_progress` or `partial`, re-runs `DuplicatePo`, and then performs the PO/stage/history updates in one transaction with a row lock on the Purchasing stage. It sets Purchasing `done` only when every deal item is covered by a generated PO, otherwise `partial`; if Purchasing becomes `done`, Inventory becomes `in_progress`. `po.generated` is written in the same transaction and appears in the timeline. Dispatch `TrackingActionCompleted` after commit, and dispatch `DealStageCompleted` after commit when Purchasing becomes `done`.
- **Deal purchase-order list rule:** `GET /deals/{deal}/purchase-orders` is a read-only deal-wide read. It requires `tracking.view` against the resolved deal, returns `401` for an unauthenticated request, `403` for a deal-view authorization failure, and `404` for an unknown deal. It includes draft, generated, partially received, received, superseded, cancelled, and every other existing PO status without filtering. It orders POs by `po_id` ascending and returns `{"data": []}` when the deal has no POs. Each entry is exactly the existing PO preview shape, with two-decimal strings for `unit_cost`, `line_total`, and `total`. The endpoint does not change stages or PO status, write `stage_events`, or dispatch Laravel events.
- **Purchasing response and money rule:** create and preview return `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `payment_term_id`, `status`, `items[]`, and `total`. PO items contain `po_item_id`, `deal_item_id`, `product_name`, `quantity`, `unit_cost`, and `line_total`. Generate returns the preview shape plus `stages: { "purchasing", "inventory" }`. Unit cost, line totals and total are two-decimal strings.
- **Accounting return rule:** the Accounting stage must be `in_progress` for return. Return has no CoR chain and no stage guard `403` for a non-`in_progress` status: an authorized request returns `409` instead. Missing or invalid `reason` returns `422`. The stage update, existing-review update or unchanged no-review state, and append-only `review.returned` event commit as one transaction. Dispatch `TrackingActionCompleted` only after commit. Purchasing is unchanged.
- **Returned-stage validate/approve rule:** validate is allowed on a `returned` stage and does not use a successful-return state as approval. A successful validate transaction sets the stage to `in_progress`, persists or overwrites the review, sets validation fields, and clears `return_reason`; a blocking failure leaves it `returned` and makes no review change. Approve on `returned` before successful re-validation returns `422`, not `403`. This exception is explicit and does not resolve the general validate/approve stage-status guard deferred by Open Item 39.
- **Accounting amounts:** compute item gross total from deal-item quantity times unit price. For VAT-inclusive sales, VAT = gross total / 1.12 * 0.12 and net of VAT = gross total - VAT. For zero-rated sales, VAT = 0 and net of VAT = gross total. For VAT-inclusive non-government sales, 2307 withholding is 1% of net of VAT for products or 2% for services; for zero-rated non-government sales it is 1% of gross. For VAT-inclusive government products only, total withholding is 6% of net of VAT. Amount due (`total`) = gross total - withholding, without subtracting VAT again. Round computed amounts half-up to two decimals as an assumption pending iFixz confirmation; see Section 9. The server derives the 2307 rate from `sale_category`, the government flag and the VAT type; the request does not accept a rate ID. `withholding_2307_rate_id` remains null until the `withholding_rates` mapping is confirmed; the lookup currently contains only `none` (Open Items 30 and 36). Do not calculate unresolved VAT-exempt withholding, government zero-rated withholding or government-services withholding.
- **Import payload:** `DealImportService` allowlists only the canonical keys listed in Stage 1, so import API behavior does not change. `RequiredFields`, `DealStage` and `ItemLines` read canonical keys only. For direct callers, the `ItemLines` handler checks missing/blank `items[].product_name` after its existing quantity and price checks, using check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` `DealImportService` retains its own per-item `product_name` check to preserve import error precedence and results. The service's whole-number quantity check and its ordering remain unchanged. A unit price of zero passes `ItemLines` only when the complete deal total is above zero; an all-zero or negative deal is rejected. The free/bundle exception remains in Open Item 45 for lead-dev confirmation.
- **Bitrix24 inbound reader:** `BITRIX24_WEBHOOK_URL` supplies the inbound CRM API base and must exist only in `.env`; source code and logs must not contain or print it. Polling runs every 5 minutes and uses `crm.stagehistory.list` with `entityTypeId=2`, `filter[STAGE_ID]=WON`, and `filter[>=CREATED_TIME]=<sanitized lower bound>`. It sends no page-size parameter and follows top-level `next` values using `start=<next>` until `next` is absent. The history item is `{ID, TYPE_ID, OWNER_ID, CREATED_TIME, CATEGORY_ID, STAGE_ID}`; `OWNER_ID` is the deal ID and `ID` is only the history-record ID. `BITRIX24_IMPORT_FROM` is an ISO-8601 timestamp with a timezone offset (for example `2026-12-14T09:00:00+08:00`) and is required to include an offset. Bitrix24 timestamps such as `+03:00` and iFixz timestamps such as `+08:00` are parsed and compared as instants, not as wall-clock strings. Persist the last-successful polling time. On the first run, start at `BITRIX24_IMPORT_FROM`; on later runs, use the persisted last-successful time minus a 5-minute overlap. A poll is successful only after every history page and every discovered not-yet-imported deal and product-row read succeed; then persist the last-successful time and advance normally. If any history page or deal/product read fails, do not advance the last-successful time, and do not silently skip a won deal. The reader calls `crm.deal.get` and `crm.deal.productrows.get` for each not-yet-imported deal. Mapping uses `COMPANY_ID` before `CONTACT_ID`, and `client_exists` is derived from whether the selected reference is set. Read failures are failure records only when a deal enters the normal Lead CRM import chain; no failure is created for a silently skipped existing `bitrix_deal_id`. Import-failure notifications are deferred.
- **Retry source:** `DealSource` supplies the current payload for a `bitrix_deal_id` through the same Bitrix24 reader used for polling (`crm.deal.get` and `crm.deal.productrows.get`). The default implementation reports `503` while Bitrix24 is disconnected and leaves the failure unchanged. HTTP calls and fake test responses must use made-up data; no real webhook URL or public-repository secret is used in tests or source.
- **Event rule:** Laravel publish-subscribe events/listeners run without an external message broker. Dispatch `TrackingActionCompleted` after the action transaction commits and `DealStageCompleted` after the stage-completion transaction commits. Listeners handle Bitrix24 write-back and notifications only; history is already committed with the action. Listener failures do not undo the committed action/history; Bitrix24 write-back is retried.
- **Append-only history:** `stage_events` rows are never updated or deleted.
- **Authorization:** Every endpoint checks permission against its specific deal and relevant stage; approvals require `tracking.stage.approve`. Unauthorized access is refused and covered by tests. Bitrix24 keys and all other secrets live only in `.env`, never in source code or committed configuration.
- **Zentra totals win** over Bitrix24 totals.
- **Card/cancellation rule:** cards are Lead, Deal or JO. JO cards use the same stage process as deals. Managers may cancel at any stage; cancellation releases un-invoiced reservations and cancels supplier POs only when stock has not been received.
- **Problem-card rule:** Purchasing adds status labels or remarks. Ace or Don Don fixes problem cards and is notified.
- **Approval rule:** Don Don validates and approves Accounting. Sir Kai only views and edits and has no operations approval authority. Staff edits require Don Don approval when moving to Purchasing or when a PO exists; scope outside those stages remains open.
- **Serial and assembly rule:** Ace or the Inventory Assistant enters serial numbers. The technician checks the item, serial and specifications and reports mismatches to Ace or the Inventory Assistant. Standard unit assembly takes about 30 minutes.
- **Delivery-document rule:** SI is not required before every release. A DR and warranty certificate are required before delivery or turnover.
- **Restock rule:** restocking without a deal requires manager approval and an Open Stock tag. Employees are notified when stock exists and use it before ordering unless it is reserved for another deal.
- **Collection rule:** due date is counted from SI date; delivery date is recorded. Overdue balances trigger an SOA reminder. Partial payment triggers notification even after release. Cheque numbers need not be unique. The cashier records payments. Amount differences are reported to the Delivery manager for Sales to update the deal.
- **Lookup lists:** fixed defaults now (seeded); an admin editor is a later feature and both Super Admin and Dept Head are expected to use it.
- Any change to auth, roles or permissions must update `Auth/SPEC.md` first.

---

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [ ] Happy paths: a "Deal won" deal imports and reaches a closed deal through both routes: Inventory -> Technical -> Invoicing, and Inventory -> Invoicing when Technical is not required.
- [ ] Validation & error handling: each stage's CoR stops at the first failing check and returns its name.
- [ ] Authorization / role-scope boundaries verified (`401` / `403`); deal and stage endpoints check the specific target, and unauthorized users are refused.
- [ ] Accounting `validate` persists the review and sets `validated_by` / `validated_at` only after all blocking checks pass. A blocking failure writes no review data; re-validation before approval overwrites the review; validation after approval returns `409`.
- [ ] Accounting validation returns unpaid-balance and payment-term warnings separately; both are non-blocking and not persisted. Payment-term fit is not enforced.
- [ ] Accounting `approve` has no request body; it returns `422` if never validated and `409` on repeat approval. One transaction writes Accounting `done`, Purchasing `in_progress`, `approved_by`, `approved_at`, and `review.approved`.
- [ ] Accounting `return` requires `tracking.stage.approve` against the deal's Accounting stage, validates `reason` as required string max 1000, and permits it only from `in_progress`. Non-`in_progress` authorized calls return `409` with no changes; missing permission returns `403`.
- [ ] A successful Accounting return is one transaction that sets the stage `returned`, updates only an existing review's `return_reason`/validation fields, writes `review.returned` with nullable `deal_review_id`, leaves Purchasing unchanged, and dispatches `TrackingActionCompleted` after commit.
- [ ] `validate` is allowed on a returned Accounting stage. Success sets it `in_progress` and clears `return_reason`; blocking failure leaves it `returned` and makes no review change. `approve` on a returned stage before re-validation returns `422`, not `403`.
- [ ] `GET /deals/{deal}/timeline` includes `review.returned`, and only that event type carries a `reason` field.
- [ ] Approval actions require `tracking.stage.approve`; Don Don validates and approves Accounting. Sir Kai only views and edits and does not approve. `validated_by` and `approved_by` remain separate fields.
- [ ] History is append-only and every stage action, including a failed CoR check, writes its `stage_events` row synchronously in the same database transaction.
- [ ] Laravel events are dispatched after commit; listeners handle Bitrix24 write-back and applicable notifications only. Listener failures do not undo committed actions/history and failed Bitrix24 write-back is retried.
- [ ] Technical duration is derived from the existing stage timestamps, from `in_progress` until `done`; only the target duration is open and no duration field is added.
- [ ] The `validate` HTTP request carries only `payment_mode_id`, `payment_term_id`, `vat_type_id`, `sale_category`, and `is_government`. The service builds the canonical handler payload from deal details, those selections, `AccountingTotalsCalculator` amounts, and the unpaid-balance result from Zentra data only; clients cannot supply amounts and `TotalComputation` re-verifies the calculated amounts. `subtotal` is gross and `total` is amount due (gross less withholding, not gross less VAT and withholding).

**Given / When / Then**

| ID | Given | When | Then |
| --- | --- | --- | --- |
| AC-01 | A deal in Bitrix24 reaches `Deal won` with zero-width characters in the stage name | Import runs | The stage name is sanitized, the deal is imported |
| AC-02 | A deal whose number already exists | Import runs | Chain stops at `DuplicateDeal`, `import_failures` row `needs_fixing`; no notification is sent because notifications are deferred |
| AC-03 | A rejected deal fixed in Bitrix24 | Auto or manual retry runs | Deal imports and failure becomes `resolved`; if it fails again it stays `needs_fixing` |
| AC-03a | A failed import has no deal | Its failure transaction commits | `check.failed` is stored with `deal_id = null` only for `lead_crm`; payload identifies the Bitrix24 deal and failure |
| AC-03b | The Bitrix24 source is disconnected | A retry is requested | Response is `503`; failure status, attempts, and last-attempt time are unchanged |
| AC-03c | The same Bitrix24 deal fails again | An import attempt runs | The open failure row is updated, attempts increment, and another `check.failed` event is written |
| AC-04 | An item with quantity 0 | Import runs | Chain stops at `ItemLines` |
| AC-45 | Required fields are otherwise valid but `bitrix_client_ref` is absent and only `client_reference`, `clientReference` or `client_id` is supplied | `RequiredFields` runs | It rejects the alias-only reference with check name `RequiredFields` |
| AC-46 | The other canonical fields are valid but `stage_name` is absent and only `stageName` or `stage` is supplied | `DealStage` runs | It rejects the alias-only stage with check name `DealStage` |
| AC-47 | An item has a valid `product_name` and quantity but no `unit_price`; only `selling_price` or `price` is supplied | `ItemLines` runs | It rejects the alias-only price with check name `ItemLines` |
| AC-48 | An item has otherwise-valid quantity and price fields, but `product_name` is missing or blank | `ItemLines` runs after its existing quantity and price checks | It rejects with check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` |
| AC-49 | The alias-only and missing/blank `product_name` inputs above are sent through deal import | `DealImportService` allowlists canonical keys and performs its existing whole-number quantity check | Import results remain unchanged: aliases are not accepted, and missing/blank product names fail as `ItemLines` with the same reason |
| AC-05 | Zentra data indicates the deal has an unpaid balance | Accounting validation runs | The unpaid-balance warning is returned separately, does not block validation, is not persisted, and does not create `check.failed`; which Zentra field supplies the result remains open (Open Item 6) |
| AC-06 | The validate request has the five Accounting selections; deal details and items are available, and Zentra supplies the unpaid-balance result | The service builds the canonical payload with `AccountingTotalsCalculator` amounts, and unchanged handlers run `Withholding2307`, `Government` and `TotalComputation` in order | Clients supply no amounts; `TotalComputation` re-verifies the server-calculated amounts. VAT-inclusive products at 112.00 produce VAT 12.00, net 100.00, withholding 1.00 and amount due (`total`) 111.00; services at 112.00 produce withholding 2.00 and due 110.00; zero-rated non-government gross 1,000.00 produces VAT 0, withholding 10.00 and due 990.00; VAT-inclusive government products gross 112.00 produce withholding 6.00 and due 106.00 |
| AC-07 | Validation done, not approved | Purchasing tries to create a PO | `422`, chain stops at `DealApproved` |
| AC-08 | A deal has a successfully validated review | Approve is called | In one transaction, Accounting becomes `done`, Purchasing becomes `in_progress`, `approved_by` / `approved_at` are set, and `review.approved` is recorded with payload `{deal_review_id, validated_by, approved_by, approved_at}`; response contains the approved review identifiers and stage statuses |
| AC-09 | A deal with items from two suppliers | Two POs are created | Both POs are linked to the deal; a deal item cannot be repeated on a generated PO, and an existing draft PO does not block it |
| AC-10 | A PO with 10 units | An RR receives 4 units | RR is `partial`, Inventory `partial`, PO `partially_received`; receiving more than the open 6 stops at `Quantity` |
| AC-11 | A serialized item | Same serial recorded twice | Second stops at `SerialUnique` |
| AC-12 | Inventory partially received | Invoicing employee issues an invoice | Allowed only for items covered by an RR or reserved (`ItemsReceived`) |
| AC-13 | An invoice already issued for the deal's items | Issue is called again | Stops at `NotInvoiced` |
| AC-14 | Invoice VAT type differs from the approved profile | Issue is called | Stops at `VatType` |
| AC-15 | COD delivery | Confirm without a collected amount | Stops at `CodAmount` |
| AC-16 | An invoice with balance 1,000 | Payment of 1,200 is recorded | Stops at `AmountLimit` |
| AC-17 | Several payments on a deal | The last one clears the balance | Collection `done` and deal `completed` (`closeDeal()`) |
| AC-18 | A user not assigned to Purchasing | Calls a Purchasing action | `403`; the same user can still `GET` the deal |
| AC-19 | A Sales employee | Lists deals | Only deals where they are `sales_owner_user_id`, and every action endpoint returns `403` |
| AC-20 | Any stage action | Completed | A `stage_events` row exists and cannot be updated or deleted |
| AC-21 | A `generated` PO | Someone adds or edits an item on it | `422` `PoLocked`; the PO is unchanged |
| AC-22 | A `generated` PO | `re-PO` is called and the new PO is generated | The new PO has `replaces_po_id`, the old PO becomes `superseded`, and the same items no longer trigger `DuplicatePo` |
| AC-23 | An invoice for a deal whose PO `unit_cost` is 8,000 and selling price is 10,000 | Invoice previews | The invoice uses 10,000; gross profit is 2,000 |
| AC-24 | The seeded lookups | `GET /lookups/payment-terms?kind=supplier` and `kind=client` | Each returns only its own list (7 supplier terms, 6 client terms) |
| AC-25 | A `dept_head` and an `employee` in the same department | `PUT /users/{user}/stage-assignments` with `["purchasing"]` | `200`; the employee can now act on Purchasing and cannot act on Accounting |
| AC-26 | A Sales `employee` who then receives one stage assignment | Lists deals | Now sees every deal, read-only; action endpoints for other stages still return `403` |
| AC-27 | An `employee` | Calls `PUT /users/{user}/stage-assignments` | `403` |
| AC-28 | Inventory is `done` and the deal requires technical work | The deal is routed with `technical_required: true` and Technical is later approved | Technical is the active stage after routing; Invoicing becomes active after approval (team assumption) |
| AC-29 | Inventory is `done` and the deal does not require Technical | The deal is routed with `technical_required: false` | Technical is `not_required` and Invoicing becomes active (team assumption) |
| AC-30 | A deal's Technical stage becomes `in_progress` and later `done` | Stage timestamps are recorded | Duration is derived as `completed_at - started_at` from `deal_stages`; only the target duration remains open and no duration field is stored |
| AC-31 | A user views the Technical details for a deal with a completed unit and the serial source/recording workflow has been confirmed | Technical details are returned | Item data and the completed unit's serial are shown; the spec does not assume the serial is in `item_serials` or define a new field |
| AC-32 | A user is authorized for one deal/stage but not the requested deal/stage | Calls any protected deal/stage endpoint for the unauthorized target | Request is refused with `403`; authorization is checked against the resolved deal and stage |
| AC-33 | A user has `tracking.act` but lacks `tracking.stage.approve` for a stage | Attempts to approve that stage | Request is refused with `403` |
| AC-34 | A stage action or failed CoR check occurs | The database transaction commits and Laravel events are dispatched after commit when applicable | Its `stage_events` row was written synchronously in the same transaction; listeners handle only Bitrix24 write-back and notifications; history remains append-only |
| AC-35 | A listener fails after a stage action is committed | Listener handling/retry runs | The action and history remain committed; failed Bitrix24 write-back is retried |
| AC-36 | A stage assignment is made for `technical` | The assignment is saved | The assigned employee can act on Technical and not on unassigned stages, subject to deal/stage authorization |
| AC-37 | A caller is authorized against a specific deal and its Technical stage and assigns multiple technicians | The proposed technician-assignment endpoint is called | Each technician is recorded against the deal with `assigned_by` and `assigned_at`; per-unit allocation is not inferred, and stage access still requires `stage_assignments` |
| AC-38 | One or more blocking Accounting checks fail | `validate` is called | No `deal_reviews` row or review field is created or changed; the failed check is returned and recorded as `check.failed` |
| AC-39 | A review has validated but is not approved | `validate` is called again with valid selections | The existing single review row is overwritten with the new selections and computed values, and `validated_by` / `validated_at` reflect the latest validation |
| AC-40 | A deal has been approved | `validate` is called | Response is `409`; the approved review is unchanged |
| AC-41 | An Accounting review has never been validated | `approve` is called with no body | Response is `422`; no stage, review approval fields or `review.approved` event is written |
| AC-42 | An Accounting review has already been approved | `approve` is called again with no body | Response is `409`; no fields, stages or history are changed |
| AC-43 | A payment term is absent or does not fit the selected payment mode | Accounting validation runs | The payment-term check is not enforced; response includes `payment-term check not enforced yet` as a non-blocking, non-persisted warning |
| AC-44 | Don Don validates and approves a deal | Each Accounting action is called separately | Both actions are recorded with `validated_by` and `approved_by`; Sir Kai cannot approve |
| AC-50 | An authenticated user lacks `tracking.stage.approve` for Accounting on a deal | Calls the Accounting return endpoint | `403`; no stage, review or history change |
| AC-51 | The caller is unauthenticated | Calls the Accounting return endpoint | `401`; no stage, review or history change |
| AC-52 | An authorized Accounting approver calls return with missing or invalid `reason` | The request has no `reason`, is not a string, or exceeds 1000 characters | `422`; no stage, review or history change |
| AC-53 | Accounting is `in_progress` and a deal review row exists | An authorized return is called with valid reason | One transaction sets Accounting `returned`, sets `return_reason`, clears `validated_by` / `validated_at`, writes `review.returned` with `{ "reason", "deal_review_id" }`, and returns `200` with the exact returned response fields |
| AC-54 | Accounting is `in_progress` and no deal review row exists | An authorized return is called | Accounting becomes `returned`; no review row is created; `review.returned` payload has `deal_review_id = null` |
| AC-55 | Accounting is `done`/approved | An authorized return is called | `409`; no stage, review, Purchasing or history change |
| AC-56 | Accounting is already `returned` | An authorized return is called again | `409`; no stage, review, Purchasing or history change |
| AC-57 | Accounting is returned and the deal's Purchasing stage is unchanged | Return succeeds | Purchasing status and fields remain unchanged |
| AC-58 | A successful Accounting return commits | After-commit dispatch runs | `TrackingActionCompleted` is dispatched once with Accounting stage, actor and `review.returned` payload; no dispatch before commit |
| AC-59 | Accounting is returned | `validate` is called successfully | Accounting becomes `in_progress`, the review is created or overwritten, validation fields are set, `return_reason` is cleared, and validation succeeds |
| AC-60 | Accounting is returned | `validate` has a blocking failure | Accounting remains `returned`; no review row or review field is created or changed |
| AC-61 | Accounting is returned after validation data was cleared | `approve` is called before re-validation | `422`; no stage or approval fields change and no `review.approved` event is written |
| AC-62 | The timeline for a returned and revalidated deal is requested | `GET /deals/{deal}/timeline` runs | `review.returned` is included in order with payload containing `reason` and nullable `deal_review_id`; no other event type is specified to carry `reason` |
| AC-63 | An authorized Accounting return succeeds with `reason` containing 1000 characters | The request is returned | `200`; reason is preserved and the 1000-character maximum is accepted |
| AC-64 | A user is authorized for Accounting on another deal but not the target deal | Calls the target's Accounting return | `403`; no target changes |
| AC-65 | An unauthorized user has `tracking.act` but lacks `tracking.stage.approve` | Calls return or approve | Return/approve is refused with `403` for permission; on a returned stage, approve with permission but without re-validation is `422` |
| AC-66 | A deal has no approved Accounting review or `approved_at` is null | Purchasing creates a PO | `422` `DealApproved`, `check.failed` is recorded against Purchasing, and no PO is created |
| AC-67 | A deal is approved and valid Purchasing data is submitted | Create is called | `201`, the PO is `draft`, deal-item names are copied to PO items, `po.drafted` is recorded, and Purchasing remains unchanged |
| AC-68 | An approved deal receives a create request with no items | Create is called | `422` `HasItems`, `check.failed` is recorded, and no PO is created |
| AC-69 | An approved deal receives wrong item quantities or an item belonging to another deal | Create is called | `422` `ItemQuantity`, `check.failed` is recorded, and no PO is created |
| AC-70 | A deal-create request receives `source_type = restock` | Create is called | `422` `SourceType`; restocking without a deal uses the separately authorized restock endpoint |
| AC-71 | An approved deal creates a customer-order PO without `supplier_name`, then reserves an item without a supplier | Customer-order create and reserved create are called | Customer order returns `422` `Supplier`; reserved returns `201` |
| AC-72 | A create request omits `unit_cost` or supplies zero | Create is called | `422` `ItemPrice`, `check.failed` is recorded, and no PO is created |
| AC-73 | A deal item is already on a generated PO, or is repeated in a create request | Another create or duplicate create is attempted | `422` `DuplicatePo`; a draft PO containing the item does not block creating or generating a later draft |
| AC-74 | A valid draft PO is previewed and generated, covering every deal item | Preview and generate run | Preview returns exact totals and two-decimal money strings; generate returns `200` with the preview shape plus stages, sets Purchasing `done`, Inventory `in_progress`, and records `po.generated` in the timeline |
| AC-75 | A deal has items split across two POs | The first PO is generated, then the second PO is generated | First generate leaves Purchasing `partial`; second generate sets Purchasing `done` and Inventory `in_progress` |
| AC-76 | A PO is already `generated` | Generate is called again | `422` `PoLocked`; PO, stage statuses and history make no change |
| AC-77 | A caller is unauthenticated or lacks Purchasing assignment | Create or generate is called | Unauthenticated requests return `401`; authorized authentication without Purchasing assignment returns `403` on create and generate; create after Purchasing is `done` returns `403` |
| AC-78 | A manager cancels a card at any stage | Cancel is called | The deal/card is cancelled; an un-invoiced reservation is released; a PO is cancelled only if it exists and stock has not been received |
| AC-79 | A JO card is imported | It follows the deal process | It moves through Accounting, Purchasing, optional Technical, Invoicing, Delivery and Collection; Purchasing processes it after Accounting |
| AC-80 | A Lead, Deal or JO card is viewed | Card details are shown | The card clearly identifies its type and Purchasing status/remarks are visible |
| AC-81 | Don Don validates and approves Accounting | Validation and approval are submitted | Validation records payment status/terms and GP where applicable in remarks/comments; approval is recorded separately |
| AC-82 | A returned deal is corrected | A credentialed user edits or adjusts it | The deal is not invalidated and the correction is appended as history; it normally returns to Don Don |
| AC-83 | Stock is restocked without a deal | A manager approves a restock | The restock PO is tagged Open Stock and employees are notified when stock is available |
| AC-84 | Available stock is reserved for another deal | An employee checks before ordering | It is not used for a new order; the employee receives the reservation status |
| AC-85 | Ace or the Inventory Assistant enters a serial | The technician verifies the unit | A matching item, serial and specification passes; mismatch is reported to Ace or the Inventory Assistant |
| AC-86 | A standard unit is assembled | Technical completion is recorded | The recorded target duration is about 30 minutes, with actual timing derived from stage timestamps |
| AC-87 | Delivery or turnover is requested | Release is prepared | A DR and warranty certificate are required; a missing SI does not by itself block release |
| AC-88 | Walk-in or pick-up is requested | Delivery is considered | Delivery is used only if the client wants it |
| AC-89 | The cashier records a straight or term payment | Payment is submitted | Cash, GCash, card, installment, COD or PDC is accepted as applicable; partial payment notifies even after release |
| AC-90 | A cheque payment uses a previously used cheque number | Payment is submitted | The payment is accepted; cheque numbers are not unique |
| AC-91 | Collected amount differs from amount due | Collection records it | The difference is reported to the Delivery manager for Sales to update the deal |
| AC-92 | An SI has a date and credit terms | Collection calculates due date and overdue status | Due date is counted from SI date; delivery date is recorded; overdue sends an SOA reminder |
| AC-93 | A deal has an overdue balance | A new deal is considered | Accounting decides whether to hold or continue based on payment terms |
| AC-94 | A Complete button is used | The PO tagged to the deal is checked | Completeness reflects that PO; a partial PO/payment is marked partial |
| AC-95 | A client has not given a 2307 after collection | Collection status is recorded | The company is tracked as a 2307 not-yet-given item; no withholding rule or real client name is inferred |
| AC-96 | `POST /deals` receives a value over a MySQL-compatible field limit, or receives a string value exactly at its maximum length | The request is submitted | Over-limit `bitrix_deal_id`, `deal_number`, `bitrix_client_ref`, `items[].product_name`, `items[].quantity`, or `items[].unit_price` values return Laravel's default `422` with that field in `errors` and create no deal, import failure, deal stage, or stage event; exactly 50, 100, 100, and 255 characters respectively for the string fields are accepted |
| AC-97 | An active generated or partially received PO is looked up | `GET /purchase-orders/lookup/{po_number}` is called with Inventory-stage `tracking.act` | `200` returns the PO and open-item quantities in the specified lookup shape without cost fields or history |
| AC-98 | A received PO is looked up while Inventory is not `in_progress` or `partial` | Lookup is called by a user authorized for the deal's Inventory stage | `200` succeeds and returns `quantity_open = 0`; the lookup stage-status guard does not apply |
| AC-99 | An unknown PO number is looked up or submitted for receiving | Route-level lookup or receiving authorization is checked | Unknown receiving/lookup `PoExists` returns `422`; route-level `tracking.act` is used and no `stage_events` history is written |
| AC-100 | A known draft PO is submitted for lookup or receiving | Lookup or receiving runs | Lookup returns `422 PoExists`; receiving runs `PoExists`, writes `check.failed` on Inventory, and creates no receiving data |
| AC-101 | A known superseded or cancelled PO is submitted for lookup or receiving | Lookup or receiving runs | Lookup and receiving return `422 PoOpen`; receiving writes `check.failed` on Inventory and creates no receiving data |
| AC-102 | Receiving request quantity is missing or non-integer | Laravel structural validation runs | `422` uses Laravel's default response; no CoR check and no history are written |
| AC-103 | Receiving quantity is zero, negative, above open quantity, or repeats a `po_item_id` | CoR runs | `422 Quantity`, `check.failed` is written for the known PO, and no receiving or state data changes |
| AC-104 | An item does not belong to the resolved PO | CoR runs | `422 ItemOnPo`, `check.failed` is written for the known PO, and no receiving data or state changes |
| AC-105 | Serial is repeated in the request or exists in `item_serials`, or serial count exceeds quantity | CoR runs | `422 SerialUnique`, `check.failed` is written for the known PO, and no receiving or state data changes |
| AC-106 | A partial receipt leaves open PO quantity | Receiving succeeds | RR is `partial`, PO is `partially_received`, Inventory remains `partial`, `completed_at` stays null, and `rr.generated` dispatches `TrackingActionCompleted` |
| AC-107 | A receipt completes the final active PO for a deal | Receiving succeeds | RR is `complete`, PO is `received`, Inventory becomes `done`, `completed_at` is set, and `rr.generated`/Inventory completion dispatch after commit |
| AC-108 | Receiving completes an inventory PO but other active POs remain open | Receiving succeeds | Inventory remains `partial`, `completed_at` stays null, and Technical/Invoicing do not change |
| AC-109 | Inventory is completed | After-commit events dispatch | `TrackingActionCompleted` is dispatched for `rr.generated` and `DealStageCompleted` is dispatched for Inventory |
| AC-110 | Inventory receiving fails for a known PO at a CoR check | A known-PO check failure rejects it | The synchronous `check.failed` is written on Inventory; no RR, RR item, serial, PO change, or stage change occurs |
| AC-111 | Receiving response is built | A successful receipt commits | `items[]` contains exactly `rr_item_id`, `po_item_id`, `product_name`, `quantity_received`, and `serials[]`; top-level fields match the v1.13 response |
| AC-112 | A successful receipt has a nullable DR number | Receiving completes | `dr_number` is preserved as submitted or `null`; no DR-required check is inferred |
| AC-113 | Serial count is lower than quantity | Receiving succeeds | No serial-count completeness failure is imposed; serial count above quantity fails `SerialUnique` |
| AC-114 | Any active PO status is tested for Purchasing duplicate or coverage logic | Duplicate or coverage runs | `generated`, `partially_received`, and `received` claim items like a generated PO; draft, superseded, and cancelled POs do not |
| AC-115 | Known PO lookup lacks Inventory-stage `tracking.act` | Lookup is called | `403`; no history or receiving data is written |
| AC-116 | Known PO receiving lacks Inventory-stage `tracking.act` or the stage guard fails | Receiving is called | `403`; no check.failed history or receiving/PO/stage changes are written |
| AC-117 | PO status enum migration runs on MySQL or SQLite | Migration and rollback are tested | Existing statuses plus `partially_received`, `received`, and `cancelled` work on both engines without data loss |
| AC-118 | Restock receiving or PO cancellation is requested in this slice | The request is considered | Restock receiving remains deferred; PO cancellation uses the existing v1.11 cancellation contract and is not implemented as receiving behavior |
| AC-119 | The polling scheduler is due | The 5-minute poll runs | `crm.stagehistory.list` is called with `entityTypeId=2`, `filter[STAGE_ID]=WON`, `filter[>=CREATED_TIME]=...`, and no page-size parameter; top-level `next` values paginate with `start=<next>`, and absence of `next` ends the last page |
| AC-120 | Stage history returns a won deal older than `BITRIX24_IMPORT_FROM` or before the overlap/cutoff window | Polling filters results | The deal is not read or imported and creates no import failure or event |
| AC-121 | A discovered won deal no longer has Sale Process stage `"Deal won"` | Polling imports it | Import succeeds based on stage-history discovery and Lead CRM data; current stage is not required |
| AC-122 | The same won deal appears in an overlapping poll or duplicate stage-history page | Polling runs | The existing `bitrix_deal_id` is silently skipped; no failure, stage event, or second deal is created |
| AC-123 | A fake HTTP deal response contains `ID`, `TITLE`, `COMPANY_ID`, and `CONTACT_ID`, and product rows contain `PRODUCT_NAME`, `QUANTITY`, and `PRICE` | The reader maps a made-up deal | The canonical payload matches the mapped values; `COMPANY_ID` wins over `CONTACT_ID`; selected-reference truth sets `client_exists` |
| AC-124 | A fake HTTP deal has no `COMPANY_ID` but has `CONTACT_ID` | The reader maps it | `CONTACT_ID` becomes `bitrix_client_ref` and `client_exists = true` |
| AC-125 | A fake HTTP deal has neither `COMPANY_ID` nor `CONTACT_ID` | The reader maps it | `bitrix_client_ref` is unset/blank and `client_exists = false`; `RequiredFields` or `ClientRecord` fails without creating a deal |
| AC-126 | Product data contains a zero `PRICE` and the deal total is above zero | Lead CRM import runs | The free/bundle item is accepted and no rejection is based only on the zero price |
| AC-127 | Product data contains only zero or negative prices | Lead CRM import runs | `ItemLines` rejects and no deal or stages are created |
| AC-128 | Manual retry is requested for an open import failure | `DealSource` reads through the fake/same reader | The retry uses the latest deal and product data, with normal failure-update/retry behavior and no write-back |
| AC-129 | An inbound poll or manual retry runs | HTTP configuration and logs are inspected | `BITRIX24_WEBHOOK_URL` exists only in `.env`; it is absent from source, test fixtures, logs, and public payloads |
| AC-130 | The public repository test suite is inspected | HTTP tests run | Tests use fake HTTP responses and made-up companies, deals, contacts, titles and products; no real webhook URL or client data appears |
| AC-131 | Polling or inbound retry is asked to perform write-back | The action is considered | No outbound CRM change is made; this slice records no `bitrix.write_back` event for inbound import |
| AC-132 | A poll completes some history pages or deal/product reads but one read fails | Poll completion is checked | The last-successful polling time is not advanced; the first run restarts at `BITRIX24_IMPORT_FROM`, and every later run resumes from the persisted last-successful time minus overlap, so no won deal is skipped |
| AC-133 | `BITRIX24_IMPORT_FROM` includes `+08:00` and Bitrix24 returns `CREATED_TIME` with `+03:00` | Polling compares the timestamps | Both timestamps are parsed as offsets and compared as instants; no offset or wall-clock comparison causes an on-time won deal to be skipped |
| AC-134 | A deal has POs in mixed statuses, including draft | `GET /deals/{deal}/purchase-orders` is called by a user with deal-view authorization | `200 {"data":[...]}` includes every PO status, including draft, and orders entries by ascending `po_id` |
| AC-135 | A deal has no POs | The deal purchase-order list endpoint is called | `200 {"data":[]}` |
| AC-136 | PO previews are collected for the deal list | A list response is built | Every entry exactly matches the existing PO preview shape: `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `payment_term_id`, `status`, `items[]`, and `total`; items contain exactly `po_item_id`, `deal_item_id`, `product_name`, `quantity`, `unit_cost`, and `line_total`; `unit_cost`, `line_total`, and `total` are two-decimal strings |
| AC-137 | The deal purchase-order list endpoint is requested | Authentication or deal-view authorization is checked | Unauthenticated requests return `401`; authenticated requests without `tracking.view` against the deal return `403`; an unknown deal route resolves to `404` |
| AC-138 | The deal purchase-order list endpoint is requested successfully | The read completes | No PO or deal stage/status changes, no `stage_events` row is written, and no Laravel event is dispatched |
| AC-139 | A receipt has succeeded on a deal | `GET /deals/{deal}/timeline` is called by a user with deal-view authorization | The timeline includes the `rr.generated` event with `stage` `inventory`, the receiving user's `user_id`, and `occurred_at`; it carries no `reason` or `deal_review_id` field |
| AC-140 | A deal has Purchasing and Inventory events, including `po.drafted`, `po.generated`, and `rr.generated` | The timeline is requested | The events are returned in chronological order (creation time, then `event_id`), and only `review.returned` carries a `reason` field |
| AC-141 | Inventory is `done` and the deal is not routed | `inventory/route` is called with `technical_required: true` | `200`; Technical is `in_progress` with `started_at`; Invoicing stays `not_started`; one `technical.routed` event is written |
| AC-142 | Inventory is `done` and the deal is not routed | `inventory/route` is called with `technical_required: false` | `200`; Technical is `not_required` with null timestamps; Invoicing is `in_progress` with `started_at`; one `technical.routed` event is written |
| AC-143 | Inventory is not `done` | `inventory/route` is called | `422`; no stage or history change |
| AC-144 | The deal is already routed | `inventory/route` is called again with either value | `409`; no stage or history change |
| AC-145 | A caller is unauthenticated, lacks `tracking.act` for Inventory, or omits a boolean `technical_required` | `inventory/route` is called | `401`, `403` and `422` respectively; no change |
| AC-146 | Technical is `in_progress` | A user with `tracking.stage.approve` for Technical approves it | `200`; Technical is `done` with `completed_at`; Invoicing is `in_progress` with `started_at`; `technical.approved` is written; `DealStageCompleted` is dispatched for Technical after commit |
| AC-147 | Technical is `done`, `not_started` or `not_required` | `technical/approve` is called | `409` for `done` and `403` otherwise; no change |
| AC-148 | A caller is unauthenticated or lacks `tracking.stage.approve` for Technical | `technical/approve` is called | `401` or `403`; no change |
| AC-149 | A deal with items is viewed before, during and after Technical | `GET /deals/{deal}/technical` is called by a user with deal-view authorization | `200` with the Stage 5 shape; `duration_seconds` is null until Technical is `done`; nothing changes |
| AC-150 | The `not_required` migration runs on a database with existing deal stages | Migrations complete on MySQL and SQLite | `not_required` can be stored and existing rows are unchanged |
| AC-151 | An approved deal has Inventory `done` and Invoicing `in_progress` | Preview is called by an Invoicing employee | `200` with the Stage 6 shape; no invoice row, stage change, history row or event |
| AC-152 | The approved review is VAT-inclusive and generated POs exist | Preview is called | `gross`, `vat_amount`, `withholding_amount` and `total` equal the review; `net` is `gross` minus VAT; `gross_profit` is `gross` minus PO cost, excluding draft, superseded and cancelled POs |
| AC-153 | All checks pass | Issue is called with a new `invoice_number` and a valid `si_date` | `201`; one `issued` row; Invoicing `done`; Delivery `in_progress`; `invoice.issued` written; both Laravel events dispatched |
| AC-154 | The review is missing or not approved | Issue is called | `422` `DealApproved`; `check.failed` written; no invoice or stage change |
| AC-155 | Inventory is not `done` | Issue is called | `422` `ItemsReceived`; `check.failed` written; no invoice or stage change |
| AC-156 | The deal already has an invoice | Issue is called again | `422` `NotInvoiced`; no second row or stage change |
| AC-157 | A deal item quantity or price changed after approval | Issue is called | `422` `TotalComputation`; `check.failed` written; no invoice or stage change |
| AC-158 | `invoice_number` or `si_date` is missing or invalid, or the number is already used | Issue is called | Laravel `422`; nothing written |
| AC-159 | The caller is unauthenticated, lacks Invoicing access, or the stage is not active and no invoice exists | Preview or issue is called | `401`, `403` or `403` respectively; nothing written |
| AC-160 | A check fails | Preview is called | `422`; no invoice, stage change, history row or event |
| AC-161 | The deal's Delivery stage is `in_progress` and the deal has an invoice | Schedule is called with a valid `schedule_date`, `slot`, `address` and `personnel` | `201`; one `scheduled` delivery linked to the deal and its invoice; Delivery stays `in_progress`; `delivery.scheduled` written; `TrackingActionCompleted` dispatched after commit |
| AC-162 | `schedule_date`, `slot`, `address` or `personnel` is missing or invalid | Schedule is called | Laravel's default `422`; no delivery, stage change, history row or event |
| AC-163 | The deal already has a delivery | Schedule is called again | `422` `NotScheduled`; `check.failed` written; no second delivery |
| AC-164 | The caller is unauthenticated, lacks Delivery access for the deal, or the Delivery stage is not `in_progress` | Schedule or confirm is called | `401` or `403`; nothing is written. The one exception is a second schedule request on an active Delivery stage (AC-163) |
| AC-165 | A scheduled delivery on a deal whose payment mode is not COD | Confirm is called with no body | `200`; delivery `delivered` with `delivered_at` set; `cod_collected_amount` is `null`; Delivery `done` with `completed_at`; Collection `in_progress` with `started_at`; `delivery.confirmed` written; both events dispatched after commit |
| AC-166 | A scheduled delivery on a COD deal | Confirm is called with `cod_collected_amount` (zero is accepted) | `200`; the amount is stored as sent and appears in the `delivery.confirmed` payload |
| AC-167 | A scheduled delivery on a COD deal | Confirm is called without `cod_collected_amount` | `422` `CodAmount`; `check.failed` written; the delivery stays `scheduled`; no stage change or event (see AC-15) |
| AC-168 | `cod_collected_amount` is negative, not numeric or has more than two decimals | Confirm is called | Laravel's default `422`; nothing is written |
| AC-169 | The delivery is already confirmed and Delivery is `done` | Confirm is called again | `403`; nothing changes |
| AC-170 | A scheduled delivery on a non-COD deal | Confirm is called with `cod_collected_amount` | `200`; the amount is ignored and stored as `null` |

Manual import and read-contract verification for this slice:
- [ ] Synthetic JSON deals import through `POST /deals` and business-invalid values create `import_failures` with `422` responses.
- [ ] Deal list/detail/timeline, lookup, and my-stage endpoints enforce deal visibility and return the documented JSON shapes.
- [ ] Bitrix24 stage-history polling uses 5-minute cadence, top-level `next` pagination with `start=<next>`, a 5-minute overlap, `entityTypeId=2`, `filter[STAGE_ID]=WON`, `filter[>=CREATED_TIME]=...`, and `BITRIX24_IMPORT_FROM`; no page-size parameter is sent.
- [ ] `BITRIX24_IMPORT_FROM` includes a timezone offset, and cutoff/timestamp comparisons use instant/offset semantics.
- [ ] The poll persists last-successful time and advances it only after every history page and deal/product read succeeds.
- [ ] Fake HTTP tests cover `crm.stagehistory.list`, `crm.deal.get`, and `crm.deal.productrows.get` with made-up data and no real secret.
- [ ] Duplicate polling discoveries are silent; explicit/manual duplicates retain `DuplicateDeal` failure behavior.
- [ ] Free/bundle zero unit prices are accepted only with a positive deal total.

### Existing Test Suites to extend
- `tests/Feature/IAM/UserAuthorizationTest.php` (new `tracking.*` actions)
- `tests/Feature/IAM/TrackingScopeTest.php` (specific Technical stage/deal authorization)

### New Test Suites (proposed)
- `tests/Feature/OrderTracking/DealImportTest.php`
- `tests/Feature/OrderTracking/AccountingStageTest.php`
- `tests/Feature/OrderTracking/PurchasingStageTest.php`
- `tests/Feature/OrderTracking/InventoryStageTest.php`
- `tests/Feature/OrderTracking/TechnicalStageTest.php`
- `tests/Feature/OrderTracking/InvoiceStageTest.php`
- `tests/Feature/OrderTracking/DeliveryStageTest.php`
- `tests/Feature/OrderTracking/CollectionStageTest.php`
- `tests/Feature/OrderTracking/TrackingAuthorizationTest.php`
- `tests/Unit/OrderTracking/ChainOfResponsibilityTest.php`
- `tests/Unit/OrderTracking/SanitizeTest.php`

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).
- If tests fail or behavior drifts from the spec, loop back, diagnose root causes efficiently, and re-verify.

---

## 9. Open Items

Not blockers. The full question list for iFixz (split by stage and by employee/head) is kept separately. Items marked **Resolved** were answered by iFixz in Dec 2026; items marked **Waiting** have been asked and not yet answered. The Technical defaults below are explicitly **unconfirmed** and are not settled requirements.

| # | Item | Default for dev | Who decides |
| --- | --- | --- | --- |
| 1 | Official module name (replacing "BAM") | `Order Tracking` | Team |
| 2 | **Drafted:** Auth changes (`tracking.*`, scope resolution, `tracking.assign`) are in `Auth/SPEC.md` Section 4A and need lead dev approval. Still open: per-user module limits beyond stage assignments | `stage_assignments` as in Section 3 | Lead dev |
| 3 | **Resolved:** separate logins and validation/approval authority | Don Don validates and approves; Sir Kai does not approve in operations and only views and edits; keep separate recorded fields | iFixz |
| 4 | How Zentra knows the Sales employee who won the deal (Bitrix24 assigned person matched to a Zentra user) | Match by `sales_owner_user_id` set at import; unmatched = no Sales visibility | Lead dev |
| 5 | Malformed or missing deal title (not `Deal # n`) and duplicate titles. See also [Open Item 27](#open-item-27) for JO# repair-job scope | Reject at `RequiredFields` / `DuplicateDeal` | iFixz |
| 6 | Which Bitrix24 field holds the client's unpaid balance | Warn from Zentra data only until confirmed | iFixz (friend) |
| 7 | **Resolved:** returned deals | The deal is not invalidated and is edited or adjusted by someone with credentials; the correction usually goes to Don Don depending on the concern | iFixz |
| 8 | **Partly resolved:** editing items after approval | New items use a PO process; generated POs are locked and changed by re-PO; Don Don approves adjustments moving to Purchasing or after a PO exists | iFixz |
| 9 | Who generates the PO number (old system today). Observed format is `PO` + 8 digits | Accept a typed PO number; unique per PO; do not hard-enforce the pattern | iFixz / Lead dev |
| 10 | **Resolved:** restock POs and stock allocation | Restock POs require manager approval and the Open Stock tag; reserved stock is not available for another deal | iFixz |
| 11 | **Resolved:** `unit_cost` is the supplier buying price; the invoice uses the selling price from Sales (margin included). The gross profit formula itself was not stated | Gross profit = selling-price total minus `unit_cost` total | Team |
| 12 | **Resolved:** PO cancellation and generated-PO changes | A cancelled deal releases un-invoiced reservations and cancels POs before receipt; a generated PO remains locked and changes require re-PO | Team / iFixz |
| 13 | **Resolved:** Delivery release documents | SI is not required before every release; DR and warranty certificate are required before delivery or turnover | iFixz |
| 14 | **Resolved:** walk-in and pick-up handling | Delivery is used only if the client wants it; this is rare | iFixz |
| 15 | **Partly resolved:** payment terms and modes are confirmed; withholding rules and rounding remain pending | Seed cash, GCash, card, installment, COD and PDC; terms 7/15/30/45/60 and COD; keep withholding/rates pending | iFixz |
| 16 | **Resolved for v1.14:** Bitrix24 inbound trigger, polling interval and overlap | Poll every 5 minutes using stage history, overlap the previous window by 5 minutes, use `BITRIX24_IMPORT_FROM`, and retry manually through `DealSource`; one retry at a time. `BITRIX24_WEBHOOK_URL` is stored only in `.env` and never logged or committed. | Lead dev |
| 17 | **Resolved:** Python ETL vs Laravel for the ETL | Laravel. The Python ETL was removed; Order Tracking never depended on it | Lead dev |
| 18 | **Resolved:** the Bitrix24 "PO #" field | It is the company's PO to its supplier; supplier POs continue to use "Supplier PO Number" fields | iFixz |
| 19 | Is the rule one PO per supplier, or one PO per group of items? iFixz pointed to Deal #52837 (four PO numbers) rather than stating a rule | Allow several POs per deal and enforce no rule beyond `DuplicatePo` | iFixz |
| 20 | For Technical, which Bitrix24 sales PO / Zentra purchasing PO fields are compared and whether a mismatch blocks | Do not implement `SalesPoMatch` until fields and blocking behavior are confirmed; do not assume a resolution workflow | iFixz |
| 21 | Who may assign technicians and whether technicians are allocated per unit (including whether a unit can have several) | Proposed per-deal assignment table is in Section 3; per-unit allocation and assignment authority remain undecided. `stage_assignments` continues to control stage access | iFixz / Lead dev |
| 22 | **Resolved:** assembled-unit serial entry | Ace or the Inventory Assistant enters the serial; the technician checks item, serial and specifications and reports mismatch | iFixz |
| 23 | **Partly resolved:** Technical target duration | Stage duration is derived from timestamps. A standard unit takes about 30 minutes to assemble; overall Technical deal duration targets remain open | iFixz / Lead dev |
| 24 | **Resolved:** JO repair routing | JO cards follow the deal stage process and do not skip the stages that are required for the order | iFixz |
| 25 | Which Technical fields/checks are required and which values are confirmed against company records | Do not invent fields or checks beyond the workflow descriptions; confirm company records and CoR behavior | iFixz |
| 26 | Technical route decision, skipped-stage status and Technical completion approval | **Team assumption, pending iFixz confirmation (built in v1.17):** a user with `tracking.act` for Inventory decides after Inventory is `done` whether Technical is required; skipped Technical is `not_required`; Technical ends with an approval like other stages | iFixz / Lead dev |
| <a id="open-item-27"></a>27 | **Resolved:** JO repair cards | JO cards are in scope and follow the same process as deals | iFixz |
| 28 | Rounding each computed amount to two decimals using half-up rounding | **Assumption pending iFixz confirmation:** round each computed amount half-up to 2 decimals | iFixz |
| 29 | Canonical Accounting payload key names and requiredness for sale category and government flag | **Assumption pending iFixz confirmation:** required `sale_category` string enum (`products` or `services`) and required `is_government` boolean; no alias keys | iFixz |
| 30 | Fixed rates in the spec now and admin-editable rates later; how the calculated rate maps to `withholding_rates` | **Proposed:** server-side rules in Section 3A select the rate; the request does not accept a rate ID. `deal_reviews.withholding_2307_rate_id` remains null until the lookup rows/ID mapping is confirmed, then records the rate used. The lookup currently contains only `none`; confirm its mapping and whether admin-editable rates drive the calculation | iFixz / Lead dev |
| 31 | Whether VAT-exempt transactions have withholding and, if so, the applicable base/rate | Unresolved; do not infer a withholding rule | iFixz |
| 32 | Withholding for government transactions with zero-rated VAT | Unresolved; do not infer a withholding rule | iFixz |
| 33 | Withholding for government transactions that are services | Unresolved; do not infer a rule | iFixz |
| 34 | `ON DELETE` behavior for the foreign keys on `deal_reviews` | Unspecified; do not assume cascade, restrict, or null-on-delete behavior until confirmed | Lead dev / iFixz |
| 35 | **Partly resolved:** client term values and payment-mode fit | 7/15/30/45/60 apply to installment/PDC; COD is on arrival; cash, GCash and card are straight. Confirm remaining requiredness or compatibility exceptions | iFixz |
| 36 | Whether Accounting needs to manually override the server-derived 2307 rate | Proposed: derive the rate server-side from sale category, government flag and VAT type; the rate ID remains null until the mapping in Open Item 30 is confirmed. No manual override is in this contract; revisit if iFixz requires one | iFixz |
| 37 | Manual deal-import permission | **Provisional:** use `tracking.import.retry` for `POST /deals` until iFixz confirms a separate permission or role policy | iFixz / Lead dev |
| 38 | Sales owner for manually/JSON-imported deals | Manual/JSON import does not set `sales_owner_user_id`; confirm how synthetic and real manual imports assign Sales ownership | iFixz / Lead dev |
| 39 | Accounting stage-status guard enforcement | The Accounting validate/approve guard for `in_progress` or `partial` stages is deferred; route authorization remains required | iFixz / Lead dev |
| 40 | **Team assumption, pending iFixz confirmation:** Don Don's validation and approval are performed and recorded in the system, each with the user and time. Confirm with iFixz. | Implement system-recorded validation and approval with `validated_by`/`validated_at` and `approved_by`/`approved_at` | iFixz |
| 41 | **Team assumption, pending iFixz confirmation:** staff edits can happen in every stage, and Don Don approves staff edits, all adjustments when moving to Purchasing, and any adjustment once a PO exists. Confirm with iFixz. | Apply the edit-adjustment approval rule in every stage | iFixz |
| 42 | **Deferred in v1.13:** RR preview and Inventory reservation figures. The Technical route is built in v1.17 as a team assumption (Open Item 26) | Do not implement RR preview or reservation calculations | iFixz / Lead dev |
| 43 | **Deferred in v1.13:** receiving restock POs and PO cancellation as receiving behavior | Receiving remains for deal-backed POs only; cancellation continues under the v1.11 card/PO cancellation contract and is not implemented as receiving | iFixz / Lead dev |
| 44 | **Deferred in v1.13:** role-specific serial entry and technician verification | OT-IN-09 through OT-IN-11 remain workflow descriptions, but this receiving slice does not enforce Ace/Inventory Assistant entry or technician verification as CoR checks | iFixz / Lead dev |
| 45 | **Pending lead-dev confirmation in v1.14:** whether a zero `unit_price` is permanently allowed for free/bundle items | Accept zero only when the complete deal total is above zero; negative and all-zero deals remain invalid | Lead dev / iFixz |
| 46 | **Deferred in v1.14:** backfill/import of won deals older than `BITRIX24_IMPORT_FROM` | Polling ignores older deals and manual retry still uses the current reader; no historical-backfill workflow is implemented in this slice | Lead dev / iFixz |
| 47 | iFixz said some deliveries have only a DR and no invoice. Which deals are these, and who decides? | **Team assumption, pending iFixz confirmation:** v1.18 requires an issued invoice before Delivery; v1.19 enforces it because Delivery becomes active only after an invoice is issued | iFixz |
| 48 | How are the DR and the warranty certificate recorded before delivery or turnover (number, file or checkbox), and who attaches them? | **Team default:** not enforced in v1.19; `ReleaseDocuments` stays deferred | iFixz |
| 49 | Should the delivery date be the confirmation time or a date the crew enters? | **Team default:** the server time at confirmation | iFixz |
