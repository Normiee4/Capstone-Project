# Order Tracking Specification

- **Status:** `Draft`
- **Version:** `v7.4` (modified: stage dashboards on the workspace Overview; see Revision History)
- **Module / Domain:** `OrderTracking` (working name; formerly "BAM" / "Business Stage Activity Monitoring". The official name is not final.)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

> **Reading guide.** Sections 1-8 follow `backend/spec/TEMPLATE.md`. Section 3A (**Stage Specifications**) is an addition to the template: one block per stage, taken from the team's Deal-to-Cash diagram. Every item in the diagram is a **requirement**, not a note. Items not yet answered by iFixz are in Section 9 (**Open Items**) with a default for dev to build against.


**Files.** This index holds the header, revision history and Sections 1, 2, 4, 6 and 7. The other sections are in:

- [data-model.md](data-model.md) - Section 3, Data Model & Schema
- [stages-1-4.md](stages-1-4.md) - Section 3A, moving a deal and Stages 1 to 4
- [stages-5-8.md](stages-5-8.md) - Section 3A, Stages 5 to 8
- [cross-cutting.md](cross-cutting.md) - Section 3A, features used by every stage (v7.0)
- [bitrix-mirror.md](bitrix-mirror.md) - Section 3A, Bitrix24 stage mirror (v7.1, slice H)
- [department-access.md](department-access.md) - Section 3A, department access and head sign-off (v7.2, slice I)
- [dashboards.md](dashboards.md) - Section 3A, stage dashboards (v7.4, slice J)
- [api.md](api.md) - Section 5, API Endpoints & Contracts
- [acceptance-criteria.md](acceptance-criteria.md) - Section 8, Verification & Test Cases
- [open-items.md](open-items.md) - Section 9, Open Items

---

## Revision History

| Version | Change | Sections |
| --- | --- | --- |
| v7.4 | **Modified (2026-12-26).** Slice J, **stage dashboards** (`dashboards.md`). The workspace Overview shows department heads and employees at most 4 KPIs and a list of up to 5 deals for their department's stage, from `GET /order-tracking/dashboard`, instead of counts of imported registry records. Additive: no field is removed or renamed. Two dashboard targets are added to `config/order_tracking.php`. Open Item 89 and AC-331 to AC-340 are added. | 3A, 5, 8, 9 |
| v7.3 | **Modified (2026-12-22).** Names next to user ids, so the deal page shows people instead of "User #8". (1) Each timeline event adds `user_name` after `user_id` (`null` for system events). (2) The review shape adds `validated_by_name`, `approved_by_name` and `held_by_name` after their ids. Additive: no field is removed or renamed. | 5 |
| v7.2 | **Modified (2026-12-21). Breaking.** Slice I, **department access and head sign-off** (`department-access.md`). Each department owns one stage (`departments.stage`). Employees work only on their own department's stage once assigned; the department head alone approves and moves a deal on from their stage (new action `tracking.stage.move`); super admins are read-only in Order Tracking. Collection gets a head-pressed **Close deal**: full payment makes Collection `ready` instead of completing the deal. New assignment endpoints let heads assign their employees. **Breaking changes:** (1) `dept_head` loses scope `all` on `tracking.act` and `tracking.stage.approve` and gets `department`; (2) `employee` loses `tracking.stage.approve`; (3) `super_admin` loses `tracking.act`, `tracking.stage.approve` and `tracking.approve_process` (it keeps `tracking.import.retry`, as importing deals is registry work), and restock POs become the Purchasing head's; (4) `POST /deals/{deal}/stages/{stage}/move` checks `tracking.stage.move`, and accepts `collection`; (5) a fully paid invoice leaves Collection `ready`; (6) `GET /my-stages` returns per-stage `can_act`, `can_approve` and `can_move`. The Bitrix24 mirror is exempt. An audit confirmed a `ready` stage cannot go stale, so `StageReady` is unchanged. Open Item 77 is resolved; Open Item 88 is added. AC-314 to AC-330 are added. Event pattern: Laravel events (Observer) as before; `ARCHITECTURE.md` is corrected to match. | 3, 3A, 5, 7, 8, 9 |
| v7.1 | **Modified (2026-12-21).** Slice H, the **Bitrix24 stage mirror**. Bitrix24 calls `POST /bitrix24/events` on `ONCRMDEALUPDATE`; a queued job reads the deal with `crm.deal.get` and moves the Zentra deal forward to the matching Operation Process (category `1`) stage. Inbound and one way: Zentra never writes to Bitrix24. Only deals Zentra already imported. Mirrored moves skip all checks, set skipped stages `done`, write `stage.mirrored`, and never move a deal backwards. A title containing "cancel" cancels the deal. Mirroring Bitrix24 "Done" completes a deal even with no payments recorded in Zentra. The endpoint checks `BITRIX24_APP_TOKEN` and is rate limited. This reverses the v5.0 rule that the deal's current CRM stage is not consulted. The "Move to next stage" checklist item is restated. Open Items 84 to 87 are added. | 3, 3A, 5, 7, 8, 9 |
| v7.0 | **Modified (2026-12-21). Breaking.** The spec for the last three slices, written together as the reference for building. (1) **Delivery board (E)**, replacing the Google Sheet with one tab per day: box count, vehicle type and remarks on a schedule; the daily board (`GET /deliveries?date=`); box stickers numbered `n/N`; and a required proof-of-delivery photo on confirm. (2) **Collection (F):** payments per invoice with collection receipt, mode and card or cheque details; 2307 tracking; the paid, partial and unpaid status; due date and aging; automatic completion when paid; and the unpaid report. (3) **Cross-cutting (G):** comments per stage with mentions of assigned staff, CSV downloads of the board and the unpaid report, and supplier cheques with a printable cheque. **Breaking changes:** (1) `deliveries/{delivery}/confirm` requires `proof_photo` and is sent as `multipart/form-data`; (2) `deliveries` gains `box_count`, `vehicle_type`, `remarks` and `proof_photo_path`; (3) the planned `payments` table, payment endpoints and balance endpoint are replaced by the v7.0 Collection contract, and payment verification and the Complete button are dropped; (4) `sales_invoices` gains `cert_2307_received_on`. AC-17, AC-94, AC-165, AC-166 and AC-170 are restated. Open Item 6 is updated. Non-deal ("gift giving") deliveries stay out of scope (Open Item 74). | 3, 3A, 5, 8, 9 |
| v6.0 | **Modified (2026-12-21). Breaking.** Two changes. (1) **Move to next stage**, asked for by the team: finishing a stage's work makes the stage `ready` instead of `done`, and the deal moves on only when a user presses "Move to next stage" (`POST /deals/{deal}/stages/{stage}/move`). The move runs a `StageReady` check, so a deal never moves before its stage's work is finished. Accounting approve, PO generate, receiving, Technical approve, invoice issue and delivery confirm no longer start the next stage, and `DealStageCompleted` is dispatched by the move. Inventory picks the Technical route when it moves. (2) **Invoicing documents (D2):** Invoicing issues either a sales invoice with a delivery receipt, or a warranty receipt; DR and WR numbers are generated; the SI, DR and WR can be read as printable documents. **Breaking changes:** (1) the new stage status `ready`; (2) the six actions above return `ready` for their stage and leave the next stage unchanged; (3) `sales_invoices` gains `document_type`. AC-08, AC-28, AC-29, AC-55, AC-74, AC-75, AC-77, AC-107, AC-146, AC-147, AC-153, AC-165, AC-169, AC-198, AC-200 and AC-202 are restated. The GP report layout is recorded in Open Item 62; its import stays deferred. | 1, 3, 3A, 4, 5, 7, 8, 9 |
| v5.0 | **Modified (2026-12-21). Breaking.** Lead CRM import rework, approved by the lead dev. Bitrix24 and CSV data go through Laravel cleaning into Module Registry records, and Order Tracking creates deals from those records. **Breaking changes:** (1) `order-tracking:poll-bitrix` and `BITRIX24_WEBHOOK_URL` are removed, and the URL lives encrypted on a registry module; (2) nothing is imported until a module has "Create Order Tracking deals" turned on. Also added: a fixed copy of the client details and sales agent on the deal, search by client name, catalog product suggestions, and a sync history. Copying the client PO file is deferred (Open Item 68). | 1, 3, 3A, 5, 6, 7, 8, 9 |
| v4.0 | **Modified (2026-12-20). Breaking.** Inventory rework. A receiving report is `active` while items are being counted, and `partial` or `posted` once it is final. Posting adds stock, and confirming a delivery removes it. **Breaking changes:** (1) RR status `complete` is renamed `posted`, and `active` is added; (2) the PO lookup returns `unit_cost`, `item_code`, `is_serialized` and `active_report`; (3) RR responses have the v4.0 shape. Also added: the supplier invoice number and unit cost on an RR, the supplier cost warning, saving and editing an RR before posting, the RR list of a deal, the unit list of a product, `quantity_available` on products, and generating and receiving restock POs. AC-97, AC-107, AC-111 and AC-118 are restated. Resolves Open Item 43 except PO cancellation. | 3, 3A, 4, 5, 7, 8, 9 |
| v3.0 | **Modified (2026-12-20). Breaking.** Accounting rework. Accounting only checks the client's unpaid deals and decides whether a deal goes through or is held; Invoicing now owns payment mode, client terms, VAT type, withholding and all invoice amounts. **Breaking changes:** (1) `accounting/validate` takes only an optional `remarks`, and the review response has no tax or amount fields; (2) `deal_reviews` loses its tax and amount columns and gains `remarks`, `service_only` and the hold fields; (3) `invoice/preview` and `invoice/issue` require the tax selections, and `sales_invoices` stores them; (4) Delivery reads COD from the invoice. Also added: `accounting/hold`, `accounting/release`, `accounting/unpaid-deals`, the service-only route from Accounting to Invoicing, and the flat 6% government withholding for services. AC-06, AC-14, AC-43, AC-151, AC-152 and AC-157 are restated for the move. Resolves Open Items 6 (team default) and 33. | 1, 3, 3A, 4, 5, 6, 7, 8, 9 |
| v2.1 | **Modified (2026-12-20).** Clarified v2.0 before building it: a restock PO is approved by the manager who creates it (team default, Open Item 60), the stock visibility notice is sent when restocked items are received and not when the PO is created, and amounts too large to store are refused. | 3A, 4, 5, 9 |
| v2.0 | **Modified (2026-12-20). Breaking.** Catalog, suppliers and Purchasing rework. Added `brands`, `categories`, `products` and `suppliers`, server-generated item and supplier codes, the catalog endpoints, restock PO fields, editable supplier terms and EWT per PO, the PREPAID supplier term, and stock allocation as a concept separate from PO types. **Breaking changes:** (1) `source_type` is only `customer_order` or `restock`; `reserved` is removed; (2) `supplier_id` replaces the free-text `supplier_name` on purchase orders and is required for both PO types; (3) PO items reference a product (`product_id`), and `product_name`, `quantity` and `line_total` become `description`, `quantity_ordered` and `total`; (4) creating a customer-order PO requires `salesperson_name` and `deal_remark`; (5) the PO preview shape changes. `ItemQuantity` and `DuplicatePo` are unchanged. Open Item 19 is resolved; Open Items 50-59 are added. | 1, 2, 3, 3A, 4, 5, 6, 7, 8, 9 |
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
| Workflow stages: Lead CRM (import), Accounting, Purchasing, Inventory, optional Technical, Invoicing, Delivery, Collection | Client records (Zentra keeps the Bitrix24 client reference and a fixed copy of the client details on each deal) |
| Per-stage CoR checks, per-stage status, append-only history | Bitrix24 columns outside this workflow (RMA, Sales & Tech Fee, etc.) |
| Automatic read-only import from Bitrix24, through the Module Registry (v5.0), and the read-only Bitrix24 stage mirror (v7.1) | Bitrix24 write-back and PO document layout/what "generate" outputs (deferred; stage movement comes first) |
| Role/stage-based access, including Sales read-only progress view | Admin editor for lookup lists (later; fixed defaults ship first) |
| Dashboards per stage (Inventory, Delivery, Collection) | Bulk file imports (handled by the Module Registry importer) |

### Architecture Decisions (settled)

- **Per-stage CoR runs in the application layer (Laravel)** when a user submits a stage form. It is **not** part of the ETL. The Module Registry importer (`backend/spec/ModuleRegistry/SPEC.md`) handles bulk file imports and migrations, and "Laravel remains the source of truth".
- **Unit tracked:** `deal_number` identifies a deal and everything attached to it (PO, RR, DR, SI, payments). Inventory records received-item serials in `item_serials`. Whether that table can represent a newly assembled unit's serial is open (Section 9).
- **Per-stage status:** every stage keeps its own status. The deal's overall status is **derived** from the stage statuses (not a single "current stage"). Technical is optional; a skipped stage is `not_required` (team assumption, Section 9).
- **Append-only history:** history rows are never edited or deleted. A correction is a new event. Stage history, including `check.failed`, is written synchronously in the same database transaction as the action.
- **Zentra wins on totals.** Zentra computes totals automatically. If a figure in Bitrix24 differs, Zentra's value is the correct one.
- **Deals enter through the Module Registry (v5.0, confirmed by the lead dev).** Bitrix24 or CSV -> Laravel cleaning -> Module Registry record -> Order Tracking deal. The registry owns the connection and the raw record. Order Tracking owns the Lead CRM checks and the deal.
- **Behavior and data rules are technology-neutral;** section 6 notes how they map onto Laravel.
- `prototype/document.md` is outdated for this module; where it says Zentra must not write back to an external source system, **this spec overrides it**.

### Confirmed by iFixz (answers received Dec 2026)

- **Payment terms come in two lists:** supplier terms (used on POs) and client terms (used on the sales invoice). Exact values are in Section 3 (lookup tables).
- **One PO is for one supplier.** The same item bought from two suppliers means two POs. A deal has one PO per supplier.
- **A deal can have several POs.** Example: Deal #52837 carries four supplier PO numbers (`PO00022108`, `PO00022109`, `PO00022177`, `PO00022237`) in one Bitrix24 "Supplier PO Number" field, next to "PO Created Date" and "Supplier Name".
- **A generated (approved) PO cannot be changed.** To change it, Purchasing issues a new PO (a "re-PO") that replaces it.
- **Unit cost is what iFixz paid the supplier.** Sales gives the selling price, with the margin already included, and **the selling price is what goes on the invoice**.
- **Cards are explicitly typed:** each card is a Lead, Deal or JO.
- **JO cards use the same stage process as deals:** JO follows Lead CRM -> Accounting -> Purchasing -> Inventory -> Technical when required -> Invoicing -> Delivery -> Collection.
- **Accounting is a check, not tax work (v3.0).** Don Don looks at whether the client still has unpaid deals, looks at GP when the deal is a TPC deal, and decides whether the deal goes through or is held. Supplier terms belong to Purchasing; taxes, client terms and payment mode belong to Invoicing; payments belong to Collection.
- **Don Don both validates and approves in Accounting.** Sir Kai only views and edits in operations and does not approve.
- **Cancellation is available to managers at any stage.** Allocated stock that is not yet invoiced is released; an existing PO is cancelled when the stock has not been received.
- **Accepted payment modes are:** cash, GCash, card, installment, COD and PDC.
- **Client terms are:** 7, 15, 30, 45 and 60 days for installment/PDC; COD is collected on arrival.
- **Restocking without a deal is allowed** only with manager approval and an Open Stock tag.
- **Serial entry is performed by Ace or the Inventory Assistant;** the technician checks the item, serial and specifications.
- **SI is not required before every release.** DR and warranty certificate are required before delivery or turnover.
- **Collection records payment amounts and terms, and the cashier currently responsible is RB.**
- Sample-invoice rules (used by Invoicing since v3.0): VAT-inclusive VAT is gross total / 1.12 * 0.12, and net of VAT is gross total minus VAT. Zero-rated VAT is 0. For VAT-inclusive withholding, products use 1% of net of VAT and services use 2%; zero-rated withholding is 1% of gross. For VAT-inclusive government sales, withholding is a flat 6% of net of VAT (1% + 5%), whether products or services. Amount due is gross total minus withholding; VAT is not subtracted again. Amounts are expressed to two decimal places. Open Items record the remaining assumptions and unresolved combinations.

---

## 2. User Stories

1. As a **Sales employee**, I want to see the progress of the deals I won while Operations processes them so that I can answer clients without asking Operations.
2. As a **stage employee** (Accounting, Purchasing, Inventory, Technical, Invoicing, Delivery or Collection), I want to work on deals in my assigned stage and only view deals in other stages so that responsibility stays clear.
3. As a **stage employee**, I want the system to run my stage's CoR checks and stop at the first failure with a clear reason so that wrong data never moves to the next stage.
4. As an **Accounting employee**, I want to see the client's unpaid deals next to the deal I am checking so that I can decide whether it goes through or is held.
5. As an **approver**, I want a validate-then-approve step in Accounting, and a way to hold a deal with a reason and release it later, so that no deal moves on unapproved.
6. As a **Purchasing employee**, I want to turn a deal's items into one PO per supplier, using catalog products and supplier records, so that each PO shows which deal it belongs to and I do not retype supplier and item details.
7. As an **Inventory employee**, I want to enter a PO number and have the receiving report autofilled, receive items partially, and record serial numbers so that stock and history stay accurate per deal and PO.
8. As a **Technical employee**, I want technicians to assemble required units, view item and completed-unit information with its serial, and verify Bitrix24 sales PO information against the system's purchasing PO so that the completed product and orders are checked before Invoicing.
9. As a **Technical employee**, I want the time a deal spends in Technical recorded so that stage duration can be monitored.
10. As an **Invoicing employee**, I want to choose the payment mode, client terms and tax treatment and have gross, VAT, withholding and amount due computed for me so that I stop computing them by hand.
11. As a **Delivery employee / crew**, I want to schedule an AM or PM slot, see items, payment type and address, and confirm delivery (including COD collection) so that deliveries are tracked per deal.
12. As a **Collection employee**, I want to record multiple payments per deal and see paid, unpaid, due date and 2307 status so that a deal is closed only when fully paid.
13. As a **department head**, I want to see tracking for all stages and approve the whole process so that I can supervise Operations.
14. As **Operations staff, a department head or a super admin**, I want failed imports to remain visible for manual investigation and retry. Import-failure notifications are deferred.
15. As a **super admin / dept head**, I want to see who validated, approved or changed what and when so that the process is auditable.

---

## 3. Data Model & Schema

Moved to [data-model.md](data-model.md).

---

## 3A. Stage Specifications (addition to the template)

Moved to [stages-1-4.md](stages-1-4.md) (moving a deal to the next stage, Stages 1 to 4), [stages-5-8.md](stages-5-8.md) (Stages 5 to 8) and [cross-cutting.md](cross-cutting.md) (features used by every stage).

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
- **Stage guard:** an action on stage S is allowed only if the user has `tracking.act` for S (a row in `stage_assignments`, or a head/admin role) **and** the deal's stage S is `in_progress` or `partial`. A `not_required` stage cannot be acted on. Otherwise `403`. The exceptions are `inventory/route`, which acts on Inventory after it is `done` (Stage 5), and "Move to next stage" (v6.0), which acts on a `ready` stage and answers a wrong status with `409` or `422 StageReady` instead of `403`.
- **Accounting return guard:** `return` requires `tracking.stage.approve` against the Accounting stage and is allowed only when Accounting is `in_progress`. Lack of permission returns `403`; an otherwise authorized call on `done`/`approved`, `returned` or a deal on hold returns `409`, not `403`, and makes no change. `validate` is explicitly allowed on `returned`; successful re-validation makes it `in_progress`. `approve` on `returned` before re-validation returns `422`, not `403`; the general validate/approve stage-status guard remains open under Open Item 39.
- **Accounting hold guard (v3.0):** `hold` and `release` require `tracking.stage.approve` against the deal's Accounting stage; lack of permission returns `403`. A wrong state returns `409`, as for `return`. While a deal is on hold, `validate`, `approve` and `return` return `409`.
- **Move guard (v6.0):** "Move to next stage" requires `tracking.act` against the deal's stage being moved; no separate permission is added. A user who can work a stage can move it on.
- **Prior-stage guard:** a stage can start only when the previous required stage is `done` (or `partial` where the diagram allows partial flow, e.g. Inventory -> Invoicing by DR). For the Technical branch, Invoicing follows Technical; when Technical is skipped, Invoicing follows Inventory directly. On a service-only deal, Invoicing follows Accounting directly (v3.0). Otherwise `422` with the failing check.
- **Read-only guard:** a user can view other stages' deals but never act on them.
- **Technician assignment guard:** proposed per-deal technician assignments do not grant access; technicians still need `stage_assignments` for Technical stage access. Who may assign technicians remains open.
- **Sales guard:** Sales employees (employees with no stage assignment) see only their own won deals and never pass an action check.
- **Approval guard:** Accounting `validate` and `approve` are separate calls; both are recorded with the user id and timestamp. Don Don performs both. Sir Kai has no operation approval authority. Don Don approves staff edits, adjustments made when moving to Purchasing, and adjustments after a PO exists. **Team assumption, pending iFixz confirmation:** staff edits are allowed in every stage and this Don Don edit-adjustment approval rule applies in every stage. Sir Kai otherwise only views and edits. Any stage approval requires `tracking.stage.approve` checked against that specific deal and stage.
- **Auth dependency (drafted):** `Auth/SPEC.md` Section 4A defines the `tracking.*` actions, the seeded matrix and how `own` scope is resolved for deals and stages. `stage_assignments` stays owned by this module. A route middleware check without a bound model passes any granted scope, so controllers must re-check with the `Deal` or `DealStage` as the target before acting.
- **Specific-target authorization:** every endpoint operating on a deal or stage must authorize against the resolved deal and relevant stage, not only the route-level permission or an unbound action. List endpoints must filter each result by the same deal/stage rules. Assignment endpoints must check the target employee and requested stage(s). An unauthorized request is refused (`403`); tests must prove a user authorized for one deal/stage cannot access or act on another.

- **Catalog guard (v2.0):** products and suppliers belong to no deal, so there is no deal target or stage-status guard. Creating or editing them requires `tracking.act` for the Purchasing stage: a `super_admin` or `dept_head`, or an `employee` with a `purchasing` row in `stage_assignments`. Reading them requires `tracking.view` and either a head/admin role or at least one stage assignment, so Sales employees cannot see supplier records or costs. Controllers must check this themselves, because route middleware without a bound model passes any granted scope.
- **Restock guard (v2.0):** a restock PO requires the catalog guard's Purchasing permission plus manager approval (v1.11): the caller must be a `super_admin` or `dept_head`. There is no deal stage to check. The same guard applies to generating one (v4.0). Receiving one needs `tracking.act` for the Inventory stage.
- **Manual import in this slice:** `POST /api/v1/order-tracking/deals` requires `tracking.import.retry`; this permission is provisional pending iFixz confirmation.

---

## 5. API Endpoints & Contracts

Moved to [api.md](api.md).

---

## 6. Implementation Plan

Build incrementally by layer, in this order of value (20/80): first make a deal move through the stages correctly, then dashboards and polish.

1. **Data Layer:** Migrations for the tables in Section 3, models, relationships, factories and seeders (lookup defaults, `stage_assignments` sample data). Include the proposed `deal_technician_assignments` table. Extend both stage enums with `technical`; retain `invoice` as the internal key. The `not_required` status is added in v1.17 (team assumption, Open Item 26).
2. **Application Layer:**
   - `DealImportService` (canonical payload, Lead CRM CoR, `import_failures`, retry). Retry reads the current payload through `DealSource`, bound to `RegistryDealSource`. `RegistryImportService` turns registry records into deals.
   - A shared CoR base (`Handler` chain: each handler returns pass or `(check, reason)`), with one chain per stage (Section 3A).
   - Catalog services (v2.0): product creation with item-code generation and the similar-product warning, and supplier creation with supplier-code generation. Code generation runs inside the creating transaction.
   - Stage services: `AccountingService`, `PurchasingService`, `InventoryService`, `TechnicalService`, `InvoiceService`, `DeliveryService`, `CollectionService`.
   - `StageStatusService` (per-stage status and derived overall status).
   - Write `stage_events` synchronously in the same database transaction as each action, including `check.failed`.
   - Dispatch Laravel events `TrackingActionCompleted` and `DealStageCompleted` after commit; listeners `WriteTrackingChangeToBitrix24` and `NotifyTrackingSubscribers` handle side effects only. No external message broker; listener failures do not roll back committed actions/history and Bitrix24 write-back is retried.
3. **Middleware & Authorization:** `tracking.*` actions in `App\Support\Action`, gates, policies, stage guard and prior-stage guard. `Deal` and `DealStage` implement the `ScopeResolvable` contract (`Auth/SPEC.md`, Section 4A). Stage assignment endpoints live in this module.
4. **Client / HTTP Layer:** FormRequests, API Resources, controllers, routes, per Section 5. Dashboards last.

**Laravel mapping notes**
- Per-stage checks live in the application layer, **not** in the ETL.
- File imports are cleaned in Laravel by the Module Registry importer. The separate Python ETL was removed.
- Order Tracking reads its deals from Module Registry records (v5.0), and keeps its own tables, checks and history. The deal number is its aggregate identifier.

---

## 7. Rules & Methodology

- **20/80 Principle:** Keep the first version simple. A deal must move stage to stage correctly before anything else (document layouts, admin editors, PO duplicate edge cases are later).
- **SDD -> TDD Order:**
  1. Write and finalize this `SPEC.md` first.
  2. Write failing feature/unit tests matching the spec (use the requirement IDs `OT-*` and the CoR check names).
  3. Implement the code until all tests pass.
- **Sanitize before comparing.** Any Bitrix24 value used for matching or filtering (stage names such as "Deal won", payment terms, remarks) must first have invisible characters removed (zero-width characters `U+200B`-`U+200D`, `U+2060`, `U+FEFF`, non-breaking spaces), whitespace collapsed and trimmed, and be compared case-insensitively.
- **CoR rule:** checks run synchronously in the listed order. The first blocking failure stops the chain, returns the check name and reason, and writes a `check.failed` row synchronously in the same database transaction. Warning-only results are returned separately from failures, do not stop the chain, and are not written as `check.failed`. For Accounting, the unpaid-balance check is warning-only. A failed Accounting validation writes no review data; passing validation persists the review. A successful validation is the precondition for `approve`. CoR determines whether an action is allowed; events announce actions that have already happened.
- **Purchasing create/generate rule:** create requires `tracking.act` against the resolved deal's Purchasing stage and is allowed only when the Purchasing stage is `in_progress` or `partial`; missing permission or an unauthorized target returns `403`, and create after Purchasing is `ready` or `done` also returns `403`. Create runs `DealApproved` before the create CoR. Create must then pass `HasItems`, `ItemQuantity`, `SourceType`, `Supplier`, `ItemPrice`, and `DuplicatePo` in that order. `DealLink` is satisfied by the route and the item-link check. A failed check returns `{ "check_name", "reason" }`, writes `check.failed` for the Purchasing stage synchronously, and creates no PO. Laravel structural validation failures use the framework's default `422` response. A successful create is `201` with status `draft` and writes `po.drafted`; stage statuses remain unchanged.
- **Draft PO rule:** draft POs are not active POs. A draft PO does not block item creation or generation coverage. It does not satisfy receiving or active-PO duplicate/coverage checks. Terms and EWT can be edited on a draft (v2.0); PO item editing is deferred.
- **Active PO rule:** active PO status is `generated`, `partially_received`, or `received`. Purchasing `DuplicatePo` and coverage checks treat every active PO like a generated PO for item ownership and deal-item coverage. Draft, superseded, and cancelled POs do not claim items.
- **Inventory receiving rule:** lookup is read-only. Unknown PO numbers use route-level `tracking.act`; known PO lookup uses `tracking.act` against the resolved deal's Inventory stage without a stage-status guard. Draft lookup fails `422 PoExists`, superseded/cancelled lookup fails `422 PoOpen`, received lookup succeeds with zero open quantities, and lookup never writes history.
- **Receiving transaction rule:** receiving runs in one transaction with row locks on the resolved PO and Inventory stage. `po_number` and non-empty `items[]` are structural requirements; missing or non-integer `quantity` is Laravel structural `422` and writes no history. The known-PO CoR runs `PoExists`, `PoOpen`, `NoActiveReport`, `ItemOnPo`, `Quantity`, `SerialUnique`, and `Completeness` in order. Structural validation and unknown-PO `PoExists` create no receiving or stage data and unknown-PO `PoExists` writes no history.
- **Receiving failure rule:** every check failure for a known PO, including `PoExists` for draft, `PoOpen` for superseded/cancelled, `ItemOnPo`, `Quantity`, `SerialUnique`, and later chain failures, writes `check.failed` against the resolved deal's Inventory stage in the same transaction and creates no RR, RR item, or serial. It changes no PO or stage status. An unknown PO writes no history.
- **Receiving persistence rule:** posting writes RR, RR items, and serial rows; sets RR `posted` or `partial`; adds stock (v4.0); sets PO `received` or `partially_received`; and updates Inventory `ready` (v6.0) or `partial` in one transaction. Both leave `completed_at` null, write `rr.generated`, and dispatch `TrackingActionCompleted` after commit; the move sets `completed_at` and dispatches `DealStageCompleted`. `check.failed` dispatches `TrackingActionCompleted` after commit. Technical and Invoicing remain unchanged.
- **Stock rule (v4.0):** `quantity_on_hand` is changed only by making an RR final and by confirming a delivery, each in its own transaction with the product rows locked in `product_id` order.
- **Purchasing preview/generate rule:** preview requires `tracking.view` against the deal. Generate requires `tracking.act` against the deal and requires a `draft` PO; a generated PO fails `422 PoLocked` without changes. Generate requires Purchasing `in_progress` or `partial`, re-runs `DuplicatePo`, and then performs the PO/stage/history updates in one transaction with a row lock on the Purchasing stage. It sets Purchasing `ready` (v6.0) only when every deal item is covered by a generated PO, otherwise `partial`; Inventory does not change until the move. `po.generated` is written in the same transaction and appears in the timeline. Dispatch `TrackingActionCompleted` after commit.
- **Deal purchase-order list rule:** `GET /deals/{deal}/purchase-orders` is a read-only deal-wide read. It requires `tracking.view` against the resolved deal, returns `401` for an unauthenticated request, `403` for a deal-view authorization failure, and `404` for an unknown deal. It includes draft, generated, partially received, received, superseded, cancelled, and every other existing PO status without filtering. It orders POs by `po_id` ascending and returns `{"data": []}` when the deal has no POs. Each entry is exactly the PO preview shape defined in Stage 3 (v2.0), with two-decimal strings for money values. The endpoint does not change stages or PO status, write `stage_events`, or dispatch Laravel events.
- **Purchasing response and money rule:** create, edit and preview return the PO preview shape defined in Stage 3 (v2.0). Generate returns the preview shape plus `stages: { "purchasing", "inventory" }`. Unit cost, item totals and the PO total are two-decimal strings.
- **Catalog code rule (v2.0):** item codes and supplier codes are generated by the server from the highest number ever used, are never accepted from a request, never change and are never reused. Brand and category codes come from their tables, never from the letters of a name.
- **Supplier rule (v2.0):** one PO is for one supplier, and a deal has one PO per supplier. Terms and EWT are copied from the supplier when the PO is created and belong to the PO after that.
- **Accounting return rule:** the Accounting stage must be `in_progress` for return. Return has no CoR chain and no stage guard `403` for a non-`in_progress` status: an authorized request returns `409` instead. Missing or invalid `reason` returns `422`. The stage update, existing-review update or unchanged no-review state, and append-only `review.returned` event commit as one transaction. Dispatch `TrackingActionCompleted` only after commit. Purchasing is unchanged.
- **Returned-stage validate/approve rule:** validate is allowed on a `returned` stage and does not use a successful-return state as approval. A successful validate transaction sets the stage to `in_progress`, persists or overwrites the review, sets validation fields, and clears `return_reason`; a blocking failure leaves it `returned` and makes no review change. Approve on `returned` before successful re-validation returns `422`, not `403`. This exception is explicit and does not resolve the general validate/approve stage-status guard deferred by Open Item 39.
- **Accounting hold rule (v3.0):** hold keeps the Accounting stage `in_progress` and marks the review with a reason, the user and the time. Only release clears it. A deal on hold cannot be validated, approved or returned.
- **Service-only rule (v3.0):** approving with `service_only: true` marks Purchasing, Inventory and Technical `not_required` and starts Invoicing when Accounting is moved on (v6.0). Mixed deals go through every stage.
- **Move rule (v6.0):** finishing a stage's work makes it `ready`; only "Move to next stage" makes it `done` and starts the next stage. The move runs `StageReady` first, so a stage whose work is not finished never moves.
- **Invoice amounts (moved from Accounting in v3.0):** compute item gross total from deal-item quantity times unit price. For VAT-inclusive sales, VAT = gross total / 1.12 * 0.12 and net of VAT = gross total - VAT. For zero-rated sales, VAT = 0 and net of VAT = gross total. For VAT-inclusive non-government sales, 2307 withholding is 1% of net of VAT for products or 2% for services; for zero-rated non-government sales it is 1% of gross. For VAT-inclusive government sales, total withholding is a flat 6% of net of VAT, for products and services. Amount due (`total`) = gross total - withholding, without subtracting VAT again. Round each amount half-up to two decimals; iFixz sample invoices agree (Open Item 28). The server derives the 2307 rate from `sale_category`, the government flag and the VAT type; the request does not accept a rate ID. `withholding_2307_rate_id` remains null until the `withholding_rates` mapping is confirmed; the lookup currently contains only `none` (Open Items 30 and 36). Do not calculate unresolved VAT-exempt withholding or government zero-rated withholding.
- **Import payload:** `DealImportService` allowlists only the canonical keys listed in Stage 1, so import API behavior does not change. `RequiredFields`, `DealStage` and `ItemLines` read canonical keys only. For direct callers, the `ItemLines` handler checks missing/blank `items[].product_name` after its existing quantity and price checks, using check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` `DealImportService` retains its own per-item `product_name` check to preserve import error precedence and results. The service's whole-number quantity check and its ordering remain unchanged. A unit price of zero passes `ItemLines` only when the complete deal total is above zero; an all-zero or negative deal is rejected. The free/bundle exception remains in Open Item 45 for lead-dev confirmation.
- **Bitrix24 inbound reader (v5.0: in the Module Registry):** the URL comes from the module's encrypted `connection_config`. `BITRIX24_IMPORT_FROM` stays in `.env`: an ISO-8601 timestamp with a timezone offset (for example `2026-12-14T09:00:00+08:00`). Bitrix24 timestamps such as `+03:00` and iFixz timestamps such as `+08:00` are compared as instants, not as wall-clock strings. The first sync starts at `BITRIX24_IMPORT_FROM`; later ones start at the last successful sync minus `BITRIX24_OVERLAP_MINUTES` (5). A sync is successful only when every history page, deal and product-row read succeeded and the module accepted every new deal. Otherwise the start point does not move, so no won deal is skipped.
- **Bitrix24 stage mirror (v7.1):** `BITRIX24_APP_TOKEN` in `.env` holds the application token Bitrix24 sends with its events; it is a secret, compared in constant time, and never logged. The mirror reads with `crm.deal.get` only, through the deal's registry module connection, and never writes to Bitrix24. Mirrored moves skip CoR checks and only move forward (`bitrix-mirror.md`).
- **Retry source:** `DealSource` supplies the current payload for a `bitrix_deal_id` from its registry record, refreshed from Bitrix24 when it came from there. It reports `503` when there is no record or Bitrix24 cannot be read, and leaves the failure unchanged. HTTP calls and fake test responses must use made-up data; no real webhook URL or public-repository secret is used in tests or source.
- **Event rule:** Laravel publish-subscribe events/listeners run without an external message broker. Dispatch `TrackingActionCompleted` after the action transaction commits and `DealStageCompleted` after the stage-completion transaction commits. Listeners handle Bitrix24 write-back and notifications only; history is already committed with the action. Listener failures do not undo the committed action/history; Bitrix24 write-back is retried.
- **Append-only history:** `stage_events` rows are never updated or deleted.
- **Authorization:** Every endpoint checks permission against its specific deal and relevant stage; approvals require `tracking.stage.approve`. Unauthorized access is refused and covered by tests. Secrets live only in `.env` or, for module connections, encrypted in the database. They are never in source code or committed configuration.
- **Zentra totals win** over Bitrix24 totals.
- **Card/cancellation rule:** cards are Lead, Deal or JO. JO cards use the same stage process as deals. Managers may cancel at any stage; cancellation releases un-invoiced stock allocations and cancels supplier POs only when stock has not been received.
- **Problem-card rule:** Purchasing adds status labels or remarks. Ace or Don Don fixes problem cards and is notified.
- **Approval rule:** Don Don validates and approves Accounting. Sir Kai only views and edits and has no operations approval authority. Staff edits require Don Don approval when moving to Purchasing or when a PO exists; scope outside those stages remains open.
- **Serial and assembly rule:** Ace or the Inventory Assistant enters serial numbers. The technician checks the item, serial and specifications and reports mismatches to Ace or the Inventory Assistant. Standard unit assembly takes about 30 minutes.
- **Delivery-document rule:** SI is not required before every release. A DR and warranty certificate are required before delivery or turnover.
- **Restock rule:** restocking without a deal requires manager approval and an Open Stock tag. Employees are notified when stock exists and use it before ordering unless it is allocated to another deal.
- **Collection rule:** due date is counted from SI date; delivery date is recorded. Overdue balances trigger an SOA reminder. Partial payment triggers notification even after release. Cheque numbers need not be unique. The cashier records payments. Amount differences are reported to the Delivery manager for Sales to update the deal.
- **Lookup lists:** fixed defaults now (seeded); an admin editor is a later feature and both Super Admin and Dept Head are expected to use it.
- Any change to auth, roles or permissions must update `Auth/SPEC.md` first.

---

## 8. Verification & Test Cases

Moved to [acceptance-criteria.md](acceptance-criteria.md).

---

## 9. Open Items

Moved to [open-items.md](open-items.md).
