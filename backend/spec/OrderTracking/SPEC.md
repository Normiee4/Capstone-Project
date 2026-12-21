# Order Tracking Specification

- **Status:** `Draft`
- **Version:** `v6.0` (modified, breaking: finishing a stage's work no longer moves the deal; a "Move to next stage" action does; see Revision History)
- **Module / Domain:** `OrderTracking` (working name; formerly "BAM" / "Business Stage Activity Monitoring". The official name is not final.)
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

> **Reading guide.** Sections 1-8 follow `backend/spec/TEMPLATE.md`. Section 3A (**Stage Specifications**) is an addition to the template: one block per stage, taken from the team's Deal-to-Cash diagram. Every item in the diagram is a **requirement**, not a note. Items not yet answered by iFixz are in Section 9 (**Open Items**) with a default for dev to build against.

---

## Revision History

| Version | Change | Sections |
| --- | --- | --- |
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
| Automatic read-only import from Bitrix24, through the Module Registry (v5.0) | Bitrix24 write-back and PO document layout/what "generate" outputs (deferred; stage movement comes first) |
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

Types follow the existing specs (`bigint` PKs, `foreignId`, `enum`). Money columns are `decimal(15,2)`. All tables have `timestamps` unless stated otherwise. All text compared against Bitrix24 values must be **sanitized** first (see Rules).

### Entities / Tables

#### `deals`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `deal_id` | `bigint` | PK, auto-increment | |
| `deal_number` | `string(100)` | unique | Bitrix24 deal title, usually `Deal # <n>`. A won lead creates a deal titled like `Lead #1999`. |
| `card_type` | `enum('lead','deal','jo')` | required | Card type must be clearly displayed as Lead, Deal or JO. |
| `bitrix_deal_id` | `string(50)` | unique, nullable | Bitrix24 internal id (for write-back) |
| `bitrix_client_ref` | `string(100)` | | Bitrix24 company ID, or the contact ID when there is no company |
| `client_name` | `string(255)` | nullable | Copied from the registry record when the deal is created (v5.0). Never changed afterwards. Longer text is cut to fit |
| `client_contact`, `client_phone`, `client_email` | `string(255)` | nullable | Same rule as `client_name` |
| `client_address` | `string(500)` | nullable | Same rule as `client_name` |
| `sales_agent` | `string(255)` | nullable | Name of the responsible person in Bitrix24. It gives no access; see Open Item 4 |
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
| `status` | `enum('not_started','in_progress','partial','ready','done','returned','not_required')` | default `'not_started'` | `partial` = some items/amounts processed; `ready` = the stage's work is finished and the deal waits for "Move to next stage" (v6.0); `done` = the deal was moved on; `not_required` marks a skipped stage and bypasses it in stage progression: Technical when it is not needed (team assumption, Open Item 26), and Purchasing, Inventory and Technical on a service-only deal (v3.0) |
| `started_at`, `completed_at` | `timestamp` | nullable | |

Technical duration is derived from the Technical `deal_stages.started_at` and `completed_at` timestamps (`completed_at - started_at`), where `started_at` is set when the stage becomes `in_progress` and `completed_at` when it becomes `done`. No duration column is added. Since v6.0 `completed_at` is set when the deal is moved on, so the time a stage waits as `ready` counts towards its duration.

On successful import, `lead_crm` is `done`, `accounting` is `in_progress`, and every other stage—including `technical`—is `not_started`. The Accounting `started_at` and Lead CRM `completed_at` timestamps are set at import.

#### `stage_events` (append-only history)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `event_id` | `bigint` | PK | No updates or deletes; each action's history, including `check.failed`, is written synchronously in the same database transaction as that action |
| `deal_id` | `foreignId` | nullable FK -> `deals.deal_id` | `null` is valid only for a failed Lead CRM import (`stage = lead_crm`, `event_type = check.failed`) before a deal exists |
| `stage` | `string(30)` | | |
| `event_type` | `string(60)` | | e.g. `deal.imported`, `check.failed`, `review.validated`, `review.approved`, `review.returned`, `review.held`, `review.released`, `po.drafted`, `po.terms_updated`, `po.generated`, `rr.started`, `rr.generated`, `rr.cost_mismatch`, `technical.routed`, `technical.completed`, `technical.approved`, `stage.moved` (v6.0), `invoice.issued`, `delivery.scheduled`, `delivery.confirmed`, `payment.recorded`, `bitrix.write_back` (request recorded with the action), `bitrix.inbound_change` |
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
| `remarks` | `text` | nullable | What Don Don noted, for example payment status and GP on a TPC deal (OT-AC-04) |
| `service_only` | `boolean` | default `false` | Set on approval; `true` sends the deal straight to Invoicing |
| `validated_by`, `approved_by` | `foreignId` | nullable, FK -> `users.id` | Separate fields; Don Don validates and approves |
| `validated_at`, `approved_at` | `timestamp` | nullable | |
| `hold_reason` | `text` | nullable | |
| `held_by` | `foreignId` | nullable, FK -> `users.id` | |
| `held_at` | `timestamp` | nullable | The deal is on hold while this is set. Releasing clears all three hold fields; `stage_events` keeps the history |
| `return_reason` | `text` | nullable | |

v3.0 removes `payment_mode_id`, `payment_term_id`, `vat_type_id`, `sale_category`, `is_government`, `withholding_2307_rate_id`, `subtotal`, `vat_amount`, `withholding_amount` and `total` from this table. The migration first copies the selections to the deal's sales invoice when one exists. When none exists, it writes them as one line of text in `remarks`, so that the Invoicing employee can still see what Accounting chose.

All `deal_reviews` foreign keys reference the tables shown above. Their `ON DELETE` behavior is unspecified; no cascade, restrict, or null-on-delete behavior is assumed (Open Item 34). There are no other unique constraints on `deal_reviews`.

#### `brands` and `categories` (v2.0)
| Table | Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- | --- |
| `brands` | `brand_id` | `bigint` | PK | |
| `brands` | `name` | `string(100)` | required, **not** unique | Some brands have two codes, so the same name may appear twice |
| `brands` | `code` | `string(3)` | unique, uppercase | Assigned in this table, never derived from the name |
| `categories` | `category_id` | `bigint` | PK | |
| `categories` | `name` | `string(100)` | required | |
| `categories` | `code` | `string(3)` | unique, uppercase | Assigned in this table, never derived from the name |

Both also have `is_active` (default `true`), like the other lookup tables.

#### `products` (v2.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `product_id` | `bigint` | PK | |
| `item_code` | `string(20)` | unique, server-generated, never changes | See the item code rule in Stage 3 |
| `brand_id` | `foreignId` | FK -> `brands`, restrict on delete | Cannot change after creation, because it is part of the item code |
| `category_id` | `foreignId` | FK -> `categories`, restrict on delete | Cannot change after creation, because it is part of the item code |
| `description` | `string(255)` | required | |
| `cost_type` | `string(50)` | nullable | Allowed values are unconfirmed (Open Item 58) |
| `is_serialized` | `boolean` | default `false` | Units have serial numbers |
| `is_bundle` | `boolean` | default `false` | Selects the bundle item code format; cannot change after creation |
| `reorder_limit` | `unsignedInteger` | default `0` | |
| `default_selling_price` | `decimal(15,2)` | nullable, >= 0 | Price to the client. Never used as a PO unit cost |
| `quantity_on_hand` | `unsignedInteger` | default `0` | Never accepted from a request. Posting an RR adds to it and confirming a delivery subtracts from it (v4.0) |

Products are never hard-deleted, so a used item code is never issued again.

#### `suppliers` (v2.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `supplier_id` | `bigint` | PK | |
| `supplier_code` | `string(10)` | unique, server-generated, never changes | `SU` + 8 digits, e.g. `SU00000001` |
| `name` | `string(255)` | required | |
| `address_1`, `address_2` | `string(255)` | nullable | |
| `phone`, `mobile` | `string(50)` | nullable | |
| `contact_person_1`, `contact_person_2` | `string(255)` | nullable | |
| `email` | `string(255)` | nullable | |
| `tin` | `string(50)` | nullable | |
| `default_payment_term_id` | `foreignId` | nullable, FK -> `payment_terms` (type `supplier`) | Default for new POs |
| `default_ewt` | `boolean` | default `false` | Default EWT / NO EWT flag for new POs |

Suppliers are never hard-deleted.

#### `purchase_orders` and `purchase_order_items`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `po_id` | `bigint` | PK | |
| `po_number` | `string(100)` | unique | Generated in the old system today; who generates it in Zentra is open. Observed format: `PO` + 8 digits (e.g. `PO00022108`); do not hard-enforce it |
| `deal_id` | `foreignId` | nullable, FK -> `deals.deal_id` | Required for `customer_order`; always `null` for `restock` |
| `supplier_id` | `foreignId` | FK -> `suppliers`, restrict on delete | Required for both PO types. Replaces `supplier_name` (v2.0). The column is nullable only for POs created before v2.0 (Open Item 52) |
| `source_type` | `enum('customer_order','restock')` | | v2.0 removed `reserved`; see Stock allocation in Stage 3 |
| `status` | `enum('draft','generated','partially_received','received','superseded','cancelled')` | default `'draft'` | A `generated` PO is locked: no edits. `superseded` = replaced by a re-PO; `cancelled` = cancelled because stock was not received |
| `payment_term_id` | `foreignId` | nullable, FK -> `payment_terms` (type `supplier`) | Supplier terms, e.g. "30 DAYS PDC". Copied from the supplier's default, then editable on the PO |
| `ewt` | `boolean` | default `false` | Copied from the supplier's default, then editable on the PO. Its effect on amounts is open (Open Item 56) |
| `request_date` | `date` | default: the creation date | |
| `encoded_by` | `foreignId` | nullable, FK -> `users.id` | Set by the server to the user who created the PO. `null` only for POs created before v2.0 |
| `delivery_days` | `unsignedInteger` | nullable | Days the supplier needs to deliver |
| `ship_to` | `text` | default: the iFixz Makati office address | The default address is configuration, not a hard-coded value |
| `po_paid` | `boolean` | default `false` | Shown only. Paying the supplier is deferred, so v2.0 has no endpoint that changes it |
| `salesperson_name` | `string(255)` | nullable | Required for `customer_order`; `null` for `restock` |
| `deal_remark` | `text` | nullable | Remark of the connected deal. Required for `customer_order`; `null` for `restock` |
| `replaces_po_id` | `foreignId` | nullable, FK -> `purchase_orders.po_id` | Set on a re-PO; points to the PO it replaces |
| `long_description` | `text` | nullable | |

`purchase_order_items`:

| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `po_item_id` | `bigint` | PK | |
| `po_id` | `foreignId` | FK -> `purchase_orders.po_id` | |
| `deal_item_id` | `foreignId` | nullable, FK -> `deal_items` | Required for `customer_order`; `null` for `restock` |
| `product_id` | `foreignId` | FK -> `products`, restrict on delete | Required. The column is nullable only for items created before v2.0 (Open Item 52) |
| `description` | `string(255)` | required | Copied from the product when the PO is created. Replaces `product_name` (v2.0) |
| `quantity_ordered` | `unsignedInteger` | > 0 | Replaces `quantity` (v2.0) |
| `unit_cost` | `decimal(15,2)` | > 0 | The **price paid to the supplier**, not the selling price. Autopopulated, editable |
| `total` | `decimal(15,2)` | computed by the server | `quantity_ordered` x `unit_cost` |
| `quantity_received` | `unsignedInteger` | default `0` | Sum of received quantities. Updated only by receiving, in the same transaction as the RR |

Several POs per deal are allowed (confirmed by iFixz), one per supplier.

**v2.0 migrations** must run on MySQL and SQLite, keep every existing PO, PO item and receiving row, and fill `total` and `quantity_received` for existing PO items. Converting existing `reserved` POs and free-text supplier names follows Open Item 52.

#### `receiving_reports`, `receiving_report_items`, `item_serials`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `rr_id` | `bigint` | PK | |
| `rr_number` | `string(100)` | unique | |
| `po_id` | `foreignId` | FK -> `purchase_orders.po_id` | PO number entered by user autofills the RR |
| `dr_number` | `string(100)` | nullable | Delivery receipt; required when marked "if needed" |
| `status` | `enum('active','partial','posted')` | | `active` = still being counted; `partial` = final, but the PO still has open quantities; `posted` = final, and nothing on the PO is open. Before v4.0 `posted` was called `complete` |
| `supplier_invoice_number` | `string(100)` | nullable | The supplier's SI for this delivery. A PO delivered in parts has one RR, and so one supplier SI, per delivery |
| `posted_by` | `foreignId` | nullable, FK -> `users`, null on delete | Who posted the RR; `null` while `active` and on RRs made before v4.0 |
| `posted_at` | `timestamp` | nullable | `null` while `active` |
| `long_description` | `text` | nullable | |

`receiving_report_items`: `rr_item_id`, `rr_id`, `po_item_id`, `quantity_received` (cannot exceed the open quantity on the PO item), `unit_cost` (`decimal(15,2)`, the cost on the supplier's SI) and `total` (`decimal(15,2)`, quantity times unit cost). Only RRs that are not `active` count as received.
`item_serials`: `serial_id`, `serial_number` (**unique**), `rr_item_id`, `deal_id` (the deal the unit is attached to; `null` for restock since v4.0), `po_id`. Item history per deal/PO is built from this table plus `stage_events`. No manual "add item" in Inventory: only confirmed PO items add stock.

**v1.13 migrations**
- Add migrations for `receiving_reports`, `receiving_report_items`, and `item_serials`.
- `receiving_reports.rr_id` is the primary key; `rr_number` is `string(100)` and unique; `po_id` is a required foreign key to `purchase_orders.po_id`; `dr_number` is nullable `string(100)`; `status` is `enum('partial','complete')`; `timestamps` are included.
- `receiving_report_items.rr_item_id` is the primary key; `rr_id` and `po_item_id` are required foreign keys; `quantity_received` is an unsigned integer. `rr_id` uses cascade deletion, and `po_item_id` uses restrict behavior unless another existing project convention applies.
- `item_serials.serial_id` is the primary key; `serial_number` is `string(255)` and unique; `rr_item_id`, `deal_id`, and `po_id` are required foreign keys. `rr_item_id` and `deal_id` use cascade deletion where the parent is deleted; `po_id` uses the established foreign-key convention for PO references.
- Add `partially_received`, `received`, and `cancelled` to `purchase_orders.status`. The migration must work on MySQL and SQLite. It must not use an unsupported MySQL-only enum `ALTER` or an SQLite-incompatible enum change. It may convert/rebuild the column and must preserve `draft`, `generated`, `superseded`, `partially_received`, `received`, and `cancelled`. A cancelled PO is not active and remains non-receivable.

**v4.0 migration**
- Must run on MySQL and SQLite and keep every RR, RR item and serial. Status `complete` becomes `posted`, `posted_at` is filled from `created_at`, and RR item `unit_cost` is copied from the PO item.
- Stock for goods received before v4.0 is added to `quantity_on_hand`, except for deals whose Delivery stage is already `done`. PO items without a product (made before v2.0) have no stock to update.
- Rolling back deletes `active` RRs, because the old schema would count them as received, and sets stock back to `0`. It is refused while restock serials exist.

#### `sales_invoices`
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `invoice_id` | `bigint` | PK | |
| `invoice_number` | `string(100)` | unique, required | Entered by the employee for a sales invoice (pre-printed BIR series). Generated by the server for a warranty receipt (v6.0) |
| `document_type` | `enum('si','wr')` | default `'si'` | v6.0. `si` = sales invoice, always issued with a delivery receipt; `wr` = warranty receipt, issued instead of an SI and DR. Existing rows are `si` |
| `deal_id` | `foreignId` | unique, FK -> `deals.deal_id` | One sales invoice or warranty receipt per deal |
| `si_date` | `date` | required | Entered by the employee; due-date start date for credit terms |
| `payment_mode_id` | `foreignId` | nullable, FK -> `payment_modes.id` | v3.0. Required on new invoices; `null` only on an old row that had no review |
| `payment_term_id` | `foreignId` | nullable, FK -> `payment_terms.id` | v3.0. Client term |
| `vat_type_id` | `foreignId` | FK -> `vat_types.id` | Chosen in Invoicing (v3.0) |
| `sale_category` | `enum('products','services')` | nullable | v3.0. Required on new invoices |
| `is_government` | `boolean` | default `false` | v3.0 |
| `withholding_2307_rate_id` | `foreignId` | nullable, FK -> `withholding_rates.id` | `null` until the rate mapping is confirmed (Open Item 30) |
| `gross`, `vat_amount`, `net`, `withholding_amount`, `total`, `gross_profit` | `decimal(15,2)` | | Computed by the server; see Stage 6 |
| `status` | `enum('draft','issued')` | default `'draft'` | v1.18 only creates `issued` rows |

An SI is not required before every release (OT-IV-05). The v1.18 slice still requires one before Delivery (Open Item 47). Since v6.0 a warranty receipt (`document_type = wr`) counts as the deal's invoice for Delivery, Collection and the unpaid-deals list.

#### `delivery_receipts` (v6.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `dr_id` | `bigint` | PK | |
| `dr_number` | `string(20)` | unique, server-generated, never changes | `DR-` + 7 digits, e.g. `DR-0021265` |
| `deal_id` | `foreignId` | unique, FK -> `deals.deal_id` | One DR per deal |
| `invoice_id` | `foreignId` | unique, FK -> `sales_invoices.invoice_id` | The SI it was issued with. A warranty receipt has no DR |

A DR has no prices. It is created in the same transaction as its SI and is never edited or deleted. This is Zentra's own DR to the client; `receiving_reports.dr_number` is the supplier's DR and is unrelated.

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
`payment_modes`, `payment_terms`, `vat_types`, `withholding_rates`, each with `id`, `name`, `is_active`. `payment_terms` also has `type` (`supplier` or `client`) and `days` (nullable integer, used to compute due dates; `null` for COD, PREPAID and split terms).

**Seed `payment_terms` (confirmed by iFixz):**

| Supplier terms (`type = supplier`, used on POs) | Client terms (`type = client`, used on sales invoices) |
| --- | --- |
| COD | CASH/COD |
| 7 DAYS PDC | 7 DAYS TERMS |
| 15 DAYS PDC | 15 DAYS TERMS |
| 30 DAYS PDC | 30 DAYS TERMS |
| 30 DAYS TERMS | 45 DAYS TERMS |
| 50% CASH | 60 DAYS TERMS |
| 50% - 30DAYS | |
| PREPAID (v2.0) | |

(PDC = post-dated check.) Seed `payment_modes` as cash, GCash, card, installment, COD and PDC. Use VAT types inclusive, zero-rated and exempt, and keep withholding rules/rates pending. Client terms use 7, 15, 30, 45 and 60 days for installment/PDC; COD is collected on arrival. Cash and GCash are straight payment; card is also straight payment. The Invoicing calculation (Stage 6) uses the fixed rules confirmed from iFixz sample invoices.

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
- `PurchaseOrder` belongsTo `Deal` (nullable), `Supplier` and the encoding `User`; hasMany `PurchaseOrderItem`, `ReceivingReport`.
- `PurchaseOrderItem` belongsTo `Product` and `DealItem` (nullable).
- `Product` belongsTo `Brand` and `Category`. `Supplier` belongsTo `PaymentTerm` (default term, nullable).
- `ReceivingReport` hasMany `ReceivingReportItem`; `ReceivingReportItem` hasMany `ItemSerial`.
- `SalesInvoice` belongsTo `Deal`; hasMany `Payment`, `Delivery`; hasOne `DeliveryReceipt` (v6.0). `DeliveryReceipt` belongsTo `Deal` and `SalesInvoice`.
- `User` belongsToMany stages through `StageAssignment`.
- `Deal` hasMany proposed `DealTechnicianAssignment`; each assignment belongsTo `Deal` and the assigned `User`, and records the assigning `User`.

---

## 3A. Stage Specifications (addition to the template)

Each stage has **What happens** (behavior), **CoR checks** (run synchronously in order; stop at the first failure and return that check's name and reason) and a **class** (attributes and behaviors). IDs are `OT-<stage>-<n>` so tests can reference them. Moving to the next stage means the stage's status becomes `done` and the next required stage becomes `in_progress`. Since v6.0 this happens only through "Move to next stage" below; finishing a stage's work makes it `ready`.

### Moving a deal to the next stage (v6.0)

- OT-MV-01: Finishing a stage's work does not move the deal. The stage becomes `ready` and the next stage is unchanged.
- OT-MV-02: Each stage from Accounting to Delivery has a "Move to next stage" action. It moves the deal only when the stage is `ready`, so a deal never moves before its stage's work is finished.
- OT-MV-03: Lead CRM has no move action: an import makes it `done` and starts Accounting, as before, because nobody works in Lead CRM. Collection is the last stage and has no move action; closing a deal belongs to the Collection slice.

*When a stage is `ready`*

| Stage | Becomes `ready` when | While `partial` or `in_progress` |
| --- | --- | --- |
| Accounting | `approve` succeeds | Not approved yet, or on hold |
| Purchasing | a generated PO covers every deal item (`generate`) | Some deal items have no generated PO |
| Inventory | a final RR leaves every active PO of the deal `received` | An active PO still has open quantities |
| Technical | `technical/approve` succeeds | Not approved yet |
| Invoicing | `invoice/issue` succeeds | No invoice yet |
| Delivery | `deliveries/{delivery}/confirm` succeeds | Not delivered yet |

These actions keep their stage guard: they still need the stage `in_progress` or `partial`, so a `ready` stage takes no more work. They set no `completed_at` and dispatch `TrackingActionCompleted` only; `DealStageCompleted` is dispatched by the move.

*Move* - `POST /deals/{deal}/stages/{stage}/move`
- `{stage}` is `accounting`, `purchasing`, `inventory`, `technical`, `invoice` or `delivery`. Any other value returns `404`.
- Requires `tracking.act` against the deal's `{stage}` row, checked in the controller; otherwise `403`. `401` when unauthenticated.
- Request: no body, except Inventory, which requires `technical_required` (boolean). A missing or invalid value returns Laravel's default `422` and writes nothing.
- A deal that is not `active` returns `409`. A stage that is already `done` or `not_required` returns `409`. Neither writes anything.
- Checks, stopping at the first failure: 1. `StageReady` - the stage is `ready`. A failure returns `422 { "check_name": "StageReady", "reason" }`, writes `check.failed` on `{stage}` in the same transaction and dispatches `TrackingActionCompleted` after commit. Reasons:

| Stage | Reason |
| --- | --- |
| `accounting` | Approve the deal before moving it. |
| `purchasing` | Generate POs for every deal item before moving the deal. |
| `inventory` | Receive every PO in full before moving the deal. |
| `technical` | Approve the technical work before moving the deal. |
| `invoice` | Issue the invoice before moving the deal. |
| `delivery` | Confirm the delivery before moving the deal. |

- Success, in one transaction with the deal's stage rows locked: `{stage}` becomes `done` with `completed_at`, and the next stage becomes `in_progress` with `started_at` (kept when already set):

| `{stage}` | Next |
| --- | --- |
| `accounting` | Purchasing. On a service-only approval (`service_only = true` on the review), Purchasing, Inventory and Technical become `not_required` with null timestamps and Invoicing starts instead |
| `purchasing` | Inventory |
| `inventory` | `technical_required: true`: Technical. `false`: Technical becomes `not_required` with null timestamps and Invoicing starts. This replaces `inventory/route` for deals that reach `ready` |
| `technical` | Invoicing |
| `invoice` | Delivery |
| `delivery` | Collection |

- Writes `stage.moved` on `{stage}` with payload `{ "stage", "next_stage" }`, where `next_stage` is the stage that started; Inventory adds `technical_required`.
- Success is `200 { "deal_id", "stage", "next_stage", "stages": { "<stage key>": "<status>" } }`, where `stages` has all eight stages.
- Dispatches `TrackingActionCompleted` and `DealStageCompleted` for `{stage}` after commit, with event type `stage.moved`.

**Deals already in progress at v6.0:** stages that are `done` stay `done`; nothing is migrated. A deal whose Inventory was `done` but not routed is still routed with `inventory/route`.

**Stage flow:** Lead CRM -> Accounting -> Purchasing -> Inventory -> (Technical -> Invoicing, when Technical is required; otherwise Inventory -> Invoicing) -> Delivery -> Collection. `invoice` remains the internal key; its display and Bitrix24 stage name is **Invoicing**. Technical's internal key is `technical`.

### Stage 1 - Lead CRM (class `Deal`)

**What happens**
- OT-LC-01: The deal comes from the Bitrix24 **Deal CRM**. A won lead in the Lead CRM creates a deal titled like `Lead #1999`, and Zentra imports it as any other deal.
- OT-LC-02: The deal number (Bitrix24 title) is how every deal, PO, item, RR and document is tied together.
- OT-LC-03: A deal has many items (product name, quantity, manually typed selling price).
- OT-LC-04: Sales employees can view progress of the deals **they won** that Operations is processing.
- OT-LC-05: Import is **automatic**, through the Module Registry, when the deal reaches the Bitrix24 stage **"Deal won"**. The stage name is compared after sanitizing (see Rules).
- OT-LC-06: Every card must clearly show whether it is a Lead, Deal or JO.
- OT-LC-07: JO cards follow the same process as deals. After Accounting, Purchasing processes the JO order; if stock exists, it is invoiced and delivered.
- OT-LC-08: Purchasing adds status labels or remarks to cards.
- OT-LC-09: Ace or Don Don fixes problem cards and is notified.
- OT-LC-10: A manager may cancel a Lead, Deal or JO card at any stage. Cancellation stops the workflow.
- OT-LC-11: On cancellation, release allocated stock only if it has been allocated and is not yet invoiced.
- OT-LC-12: On cancellation, cancel the supplier PO if it exists and stock has not been received.
- OT-LC-13: Deals come from Module Registry records (v5.0). Only an `active` module with `creates_deals = true` supplies deals. Its Bitrix24 URL is stored encrypted on the module. The URL is a secret: it must never be committed, logged or returned by the API.
- OT-LC-14: On the module's own sync interval, the registry finds recently won deals with `crm.stagehistory.list` using `entityTypeId=2`, `filter[STAGE_ID]=WON`, a `filter[>=CREATED_TIME]` filter, and no page-size parameter. Bitrix24 returns 50 records per page; pagination follows the top-level `next` value with `start=<next>` and stops when `next` is absent from the last response. Each history item's `OWNER_ID` is the deal ID, while `ID` identifies the history record.
- OT-LC-15: Deals leave the Sale Process within about a minute, so Lead CRM discovery and duplicate/import checks do not require the deal's current stage to remain `"Deal won"`.
- OT-LC-16: The sync finds only deals won on or after `BITRIX24_IMPORT_FROM`. `BITRIX24_IMPORT_FROM` must include a timezone offset. Compare it and Bitrix24 timestamps by instant, not local wall-clock text. Older won deals can be added by importing a CSV into the same module.
- OT-LC-17: The sync window overlaps the last successful sync by 5 minutes to tolerate a late stage-history record. A `bitrix_deal_id` that already has a deal is silently skipped with no import-failure record.
- OT-LC-18: Stage history discovery uses each item's `OWNER_ID` as the deal ID and ignores the history-record `ID`. For a won deal, the registry saves these record fields: `id` (deal `ID`), `title` (`TITLE`), `stage` (`"Deal won"`), `client_id` (`COMPANY_ID` if set, otherwise `CONTACT_ID`), `items` (`PRODUCT_NAME`, `QUANTITY`, `PRICE`), and the client details and sales agent. Order Tracking maps them to `bitrix_deal_id`, `deal_number`, `stage_name`, `bitrix_client_ref` and `items[]`. `client_exists` is true only when `client_id` is set.
- OT-LC-19: `unit_price = 0` is accepted only when the current deal total is above zero and the item is a free item in a bundle. Negative or all-zero deal prices are not accepted.
- OT-LC-20: `order-tracking:import-records` runs every minute, after the registry sync. It tries each record of a supplying module once: the record is not archived, its `stage` is "Deal won" after sanitizing, and no deal has its `bitrix_deal_id`. A record that failed is tried again only after it changes, or by manual retry.
- OT-LC-21: A record in any other stage is left in the registry. It creates no deal and no import failure, and becomes a deal once its stage is "Deal won".
- OT-LC-22: A CSV or manual record in a supplying module follows the same checks as a Bitrix24 record. Its `id` must be the Bitrix24 deal ID, so the same deal cannot enter twice.
- OT-LC-23: The client details and sales agent are copied to the deal once. Later changes to the record never change the deal, its items or its client details. A deal imported before v5.0 gets its empty client details filled once.
- OT-LC-24: Each deal item can suggest a catalog product: the product used in the latest PO for a deal item with the same name, otherwise the only product whose description equals the item name (case and spacing ignored). With no match or several matches, nothing is suggested. The employee still confirms the product on the PO.

**CoR (stops at first failure)**
1. `RequiredFields` - deal number, client reference and items present.
2. `DuplicateDeal` - the deal is not already imported.
3. `DealStage` - the deal reached the agreed CRM stage ("Deal won").
4. `ClientRecord` - the client exists **in Bitrix24** (Zentra keeps the reference and a copy of the details; it does not create clients).
5. `ItemLines` - quantity is above zero and price is non-negative; after those checks, each item's `product_name` is present and nonblank. Zero unit price is allowed only for a free/bundle item when the complete deal total is above zero and remains pending lead-dev confirmation.

**Class `Deal`:** `dealId`, `dealNumber`, `clientId`, `items`, `status`. **Behaviors:** `receive()`, `validate()`, `reject()`.

**Rejection handling:**
- A deal that fails a check is stored in `import_failures` with `status = needs_fixing`.
- `check.failed` is stored in `stage_events` in the same transaction as the failure record. For this event only, `deal_id` is `null`; its payload contains `bitrix_deal_id`, `deal_number`, and `import_failure_id`.
- A later failed attempt for the same `bitrix_deal_id` updates the open `needs_fixing` row, increments `attempts`, and writes another `check.failed` event.
- Manual retry reads the deal through `DealSource`, which uses its registry record. A record that came from Bitrix24 is refreshed from Bitrix24 first, so a retry sees the latest data. If it fails again, the failure remains `needs_fixing` and is updated as described above. Import-failure notifications are deferred.

`RequiredFields`, `DealStage` and `ItemLines` read canonical keys only and do not accept aliases: `client_reference`, `clientReference` or `client_id` for `bitrix_client_ref`; `stageName` or `stage` for `stage_name`; and `selling_price` or `price` for `unit_price`. `DealImportService` allowlists only these canonical payload keys: `bitrix_deal_id`, `deal_number`, `bitrix_client_ref`, `stage_name`, `client_exists`, and `items[]` with `product_name`, `quantity`, and `unit_price`, so import API behavior does not change. Since v5.0 the optional keys `client_name`, `client_contact`, `client_phone`, `client_email`, `client_address` and `sales_agent` are also allowed. `RequiredFields` also fails when the deal number or client reference is longer than 100 characters. The `ItemLines` handler checks each item's `product_name` for direct callers after its existing quantity and price checks; a missing or blank name fails with check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` `DealImportService` retains its own per-item `product_name` check to preserve import error precedence and results. Its whole-number quantity check and ordering remain unchanged. A duplicate Bitrix24 deal id submitted manually or through an explicit import fails `DuplicateDeal`, including a collision caught by the database unique constraint. During polling, a discovered deal whose `bitrix_deal_id` already exists is silently skipped before the CoR and creates no failure, event, or notification. Inbound client existence is represented by `client_exists` from the selected reference; the reader does not create a Zentra client. Real verification of client data in Bitrix24 remains out of scope.

For employee testing while Bitrix24 is disconnected, `POST /api/v1/order-tracking/deals` accepts the canonical JSON payload above and calls `DealImportService::import()` directly. Laravel validation checks structure only; Lead CRM business-value failures remain in the import chain and are returned as `422` responses with an `import_failures` record.

### Stage 2 - Accounting (class `DealReview`)

Accounting looks and decides. It does not compute taxes or choose terms (v3.0); those belong to Invoicing (Stage 6).

**What happens**
- OT-AC-01: Validate deal details.
- OT-AC-02: Check the client's unpaid deals, using Zentra data only. The warning is non-blocking and is not persisted. The approver decides.
- OT-AC-03: (Moved to Stage 6 in v3.0: computing amounts and taxes.)
- OT-AC-04: Record payment status or terms for the company's unpaid items, and GP when the client has a TPC, in `remarks`. Importing GP from a CSV file is deferred (Open Item 62).
- OT-AC-04a: (Moved to Stage 6 in v3.0: assigning withholding, payment terms and payment mode.)
- OT-AC-05: **Validation is not verbal.** Don Don validates in Accounting and also approves. Sir Kai does not approve in operations and only views and edits.
- OT-AC-05a: Validation and approval are separate recorded steps (`validated_by`, `approved_by`), but both belong to Don Don.
- OT-AC-05b: **Team assumption, pending iFixz confirmation:** Don Don's validation and approval are performed and recorded in the system. Validation records the validating user and time; approval records the approving user and time.
- OT-AC-06: "Request PO" means **moving the deal to Purchasing**. Since v6.0 approval makes Accounting `ready`, and "Move to next stage" moves the deal to Purchasing.
- OT-AC-07: Items can be added to a deal after approval (client orders more). Editing and adjustment require Don Don's approval when it moves to Purchasing or when a PO already exists.
- OT-AC-07a: A returned deal is never invalidated. Someone with the right credentials edits or adjusts it and it usually returns to Don Don, depending on the concern.
- OT-AC-07b: **Team assumption, pending iFixz confirmation:** staff edits can happen in every stage. In every stage, Don Don approves staff edits, all adjustments when moving to Purchasing, and any adjustment once a PO exists.
- OT-AC-08: Don Don can put a deal **on hold** with a reason and release it later (v3.0).
- OT-AC-09: A deal that has only services may go straight from Accounting to Invoicing (v3.0). A deal that mixes products and services may not.

**CoR (stops at first blocking failure)**
1. `DealDetails` - client, items and prices complete.
2. `UnpaidBalance` - previous unpaid deals: **warning only**.

The handler payload is built by the service. `DealDetails` reads `bitrix_client_ref` (non-empty string) and `items[]`, each with exactly `product_name` (non-empty string), `quantity` (positive integer) and `unit_price` (decimal string). `UnpaidBalance` reads `unpaid_balance_result` (boolean).

*Unpaid deals* - `GET /deals/{deal}/accounting/unpaid-deals`
- **Team default (Open Item 6):** another deal of the same client (`bitrix_client_ref`) is unpaid when it has an issued sales invoice, its status is not `completed` or `cancelled`, and its Collection stage is not `done`. Payments are recorded only from the Collection slice on, so until then every invoiced deal counts as unpaid.
- Requires `tracking.act` against the deal's Accounting stage, because it shows other deals' amounts. It has no stage-status guard and writes nothing.
- Success is `200 { "data": [{ "deal_id", "deal_number", "invoice_number", "si_date", "total" }] }`, oldest `si_date` first. `total` is the invoice's amount due as a two-decimal string. No unpaid deals gives an empty list.

*Validate* - `POST /deals/{deal}/accounting/validate`
- Request: `remarks` (nullable string, max 1000). Invalid values return Laravel's default `422` and write nothing. Other fields are ignored.
- `unpaid_balance_result` is `true` when the list above is not empty. `validate` then returns the warning `{ "code": "UnpaidBalance", "message": "The client has previous unpaid deals." }`. Warnings are not persisted and are not recorded as `check.failed`.
- A blocking failure stops the chain as specified in Section 7 and does not create or change a `deal_reviews` row. On success one review row is created or overwritten for the deal, including `remarks`, and `validated_by` / `validated_at` are set. Validating again before approval overwrites the review.
- Once approved, or while the deal is on hold, `validate` returns `409` and changes nothing.

*Approve* - `POST /deals/{deal}/accounting/approve`
- Request: `service_only` (optional boolean, default `false`). An invalid value returns Laravel's default `422`.
- Never validated, or returned and not validated again: `422`. Already approved or on hold: `409`. Neither changes anything.
- Accounting becomes `ready` (v6.0) and the review stores `service_only`. No other stage changes. The move then starts Purchasing, or with `service_only: true` marks Purchasing, Inventory and Technical `not_required` and starts Invoicing (see "Moving a deal to the next stage"). The approver is responsible for confirming that the deal has no products, because deal items do not say whether they are products or services (Open Item 61).

*Hold and release* - `POST /deals/{deal}/accounting/hold` and `POST /deals/{deal}/accounting/release`
- Both require `tracking.stage.approve` against the deal's Accounting stage.
- Hold takes `reason` (required string, max 1000; otherwise `422`). The Accounting stage must be `in_progress` and the deal not approved or already on hold; otherwise `409`. Validation is not needed first.
- Hold creates the review row when there is none, sets `hold_reason`, `held_by` and `held_at`, keeps any validation, and writes `review.held` with payload `{ "reason", "deal_review_id" }`. The Accounting stage stays `in_progress`.
- Release takes no body, returns `409` when the deal is not on hold, clears the three hold fields and writes `review.released` with payload `{ "deal_review_id" }`. A validation made before the hold is still valid after the release.
- Success for both is `200 { "review" }` with the review shape in Section 5. `TrackingActionCompleted` is dispatched after commit.
- While a deal is on hold, `validate`, `approve` and `return` return `409`.

*Return* - `POST /deals/{deal}/accounting/return`

An Accounting approver may return an `in_progress` Accounting stage to be corrected. `POST /deals/{deal}/accounting/return` requires `tracking.stage.approve` against the deal's Accounting stage. The request body requires `reason` as a string with a maximum length of 1000 characters; missing or invalid reason values return `422`. The stage must be `in_progress`; an `approved` deal, a deal on hold or an already `returned` stage returns `409` and makes no change. On success, one transaction sets Accounting to `returned`, updates an existing `deal_reviews` row by setting `return_reason` and clearing `validated_by` and `validated_at`, writes `stage_events` `review.returned` with payload `{ "reason", "deal_review_id" }` (`deal_review_id` is nullable), and leaves every Purchasing stage and field unchanged. The payload's `deal_review_id` is the existing review row ID, or `null` when no review row exists; the endpoint never creates a `deal_reviews` row. The stage event actor and timestamp identify `returned_by` and `returned_at` in the `200` response.

`validate` is allowed on a returned Accounting stage as an exception to the stage guard. A successful validation sets the Accounting stage back to `in_progress`, creates or overwrites the review and sets `validated_by` / `validated_at`, and clears `return_reason`. A blocking validation failure leaves the stage `returned` and makes no review change. `approve` after a return but before successful re-validation returns `422` because the return has cleared validation; missing, invalid or not-yet-revalidated approval is never a stage-status `403`.

**Class `DealReview`:** `dealId`, `remarks`, `serviceOnly`, `holdReason`, `validatedBy`, `approvedBy`. **Behaviors:** `validate()`, `approve()`, `hold()`, `release()`, `returnDeal()`, `requestPo()`.

### Stage 3 - Purchasing (class `PurchaseOrder`)

**What happens**
- OT-PU-01: List the deal's items for the PO. (The employee mostly **confirms** that item quantities from the deal are correct.)
- OT-PU-02: Add items to the PO (including items beyond the deal's list if the client added more before the PO is finalized).
- OT-PU-03: There are two PO types: `customer_order` (for a deal) and `restock` (buying stock, not connected to a deal). (v2.0: `reserved` is superseded and is no longer a PO type; see OT-PU-20.)
- OT-PU-04: Every PO has exactly one supplier, chosen by Purchasing.
- OT-PU-05: A PO shows which deal it is for.
- OT-PU-06: Preview, then generate the PO.
- OT-PU-07: A deal may have **several POs**, one per supplier. Confirmed by iFixz (Deal #52837 has four). One PO holds items of one supplier only; the same item from two suppliers means two POs.
- OT-PU-08: A **generated PO is locked.** To change it, the employee creates a **re-PO**: a new PO copying the old one's items with `replaces_po_id` set. When the re-PO is generated, the old PO becomes `superseded`.
- OT-PU-09: `unit_cost` on a PO item is the supplier buying price. It is never the price shown to the client.
- OT-PU-10: A PO carries **supplier terms** (see the seeded supplier list); the sales invoice carries **client terms** (v3.0).
- OT-PU-11: The `PO #` in the Bitrix24 card is the company's PO to its supplier.
- OT-PU-12: Restocking without a deal is allowed only with manager approval and an Open Stock tag. All employees may use open stock.
- OT-PU-13: Employees must be notified when stock exists so they use it before ordering, unless the stock is allocated to another deal.
- OT-PU-14: Purchasing adds status labels or remarks to problem cards. Ace or Don Don fixes problem cards and is notified.
- OT-PU-15: Don Don approves staff edits and all adjustments when a card moves to Purchasing.
- OT-PU-16: Any adjustment after a PO exists requires Don Don's approval.
- OT-PU-17: Purchasing creates products and suppliers. The server generates the item code and the supplier code.
- OT-PU-18: Supplier terms and the EWT flag are Purchasing's. They start from the supplier's defaults, and Purchasing may change them on each PO because a supplier may change what it declares.
- OT-PU-19: `unit_cost` is autopopulated and stays editable.
- OT-PU-20: **Stock allocation** is separate from PO types. Purchasing may allocate stock on hand to a deal item instead of buying it. Details, including whether a PO is still issued, are deferred (Open Item 50). v2.0 adds no allocation table, endpoint or check.

**v2.0 catalog and Purchasing rework**

This block replaces the v1.10 and v1.15 contracts below wherever they differ. Contracts not mentioned here are unchanged.

*Item code rule*
- The server generates `item_code` when Purchasing creates a product, not when a PO is created. A request can never supply it.
- Format: `BBBCCC-NNNN` - brand code, category code, dash, 4-digit zero-padded running number, e.g. `KINRAM-0042`.
- Brand and category codes come only from the `brands` and `categories` tables. They are never taken from the first three letters of a name: known names clash (two brands start with "TRA", two with "COO").
- The running number is counted per brand + category pair. The next number is the **highest number ever used** for that pair plus one; gaps are not filled. The first number is `0001`.
- Bundles (`is_bundle = true`) use a `B` prefix on the number and three digits, e.g. `BDLACC-B004`. Bundles and normal items of the same pair are counted separately (Open Item 59).
- Two products created at the same time must get different codes. When the digits run out (above `9999`, or `B999` for bundles), creation returns `422` and creates nothing.
- If a similar product already exists, the product is still created and the response carries a warning. The matching rule is in Open Item 54.
- A new product has `quantity_on_hand = 0`. Stock changes as described in Stage 4 (v4.0).

*Supplier code rule*
- The server generates `supplier_code` when a supplier is created: `SU` + 8 zero-padded digits, the highest number ever used plus one, starting at `SU00000001`. A request can never supply it. Two suppliers created at the same time must get different codes.

*PO types*

| | `customer_order` | `restock` |
| --- | --- | --- |
| Created by | `POST /deals/{deal}/purchase-orders` | `POST /purchase-orders/restock` |
| Deal | Required (from the route) | None |
| `salesperson_name`, `deal_remark` | Required | Not accepted |
| `items[].deal_item_id` | Required | Not accepted |
| Supplier, product, quantity, unit cost | Required | Required |
| Manager approval and Open Stock tag (v1.11) | No | Yes; every restock PO is tagged Open Stock |

- A restock PO has no deal, so it writes no `stage_events` row and changes no deal stage. `encoded_by` and the timestamps record who created it and when.
- A restock PO is created as `draft`. The Open Stock tag is shown for every PO with `source_type = restock`; it is not a separate column. Previewing one uses the catalog guard (read) in Section 4, because there is no deal to check.
- Manager approval means that a manager creates the restock PO: a `super_admin` or `dept_head`. There is no separate approval step (Open Item 60). `encoded_by` is the approving manager.
- **Generate (v4.0):** `POST /purchase-orders/{po}/generate` also accepts a restock PO, under the restock guard in Section 4. It sets the PO to `generated` and returns the preview shape with `stages: null`. There is no deal, so no check looks at deal items and no history is written. A PO that is not `draft` returns `422` `PoLocked`. Receiving is in Stage 4. Employees see the new stock in `quantity_available` once it is received; sending a notice waits for the notification slice (Open Item 66).

*Create a customer-order PO*
- Request: `po_number` (required, unique, maximum 100), `source_type`, `supplier_id`, `salesperson_name` (required, maximum 255), `deal_remark` (required), optional `payment_term_id`, `ewt`, `request_date`, `delivery_days` and `ship_to`, and `items[]` with `deal_item_id`, `product_id`, `quantity_ordered` and `unit_cost`.
- A missing or blank `salesperson_name` or `deal_remark`, an unknown `supplier_id` or `product_id`, and a `payment_term_id` that is not an active supplier term are structural errors: Laravel's default `422`, nothing written.
- When `payment_term_id` or `ewt` is absent from the request, it is copied from the supplier's default. When it is sent, the sent value is used, including an explicit `null` term. Changing the supplier's defaults later never changes an existing PO.
- `description` is copied from the product, `encoded_by` is the authenticated user, and `total` is computed. None of them is accepted from the request. An item or PO total above `9999999999999.99` is a structural error: `422`, nothing written.
- `ItemQuantity` and `DuplicatePo` behave exactly as before. The service passes `quantity_ordered` to the existing `ItemQuantity` handler.

*Edit terms and EWT on a PO*
- `PATCH /purchase-orders/{po}` accepts `payment_term_id` and `ewt` only (at least one). It does not change the supplier record.
- Only a `draft` PO can be edited. Any other status returns `422` `PoLocked` and changes nothing; a generated PO is changed by a re-PO (OT-PU-08).
- For a customer-order PO, the edit needs `tracking.act` on the deal's Purchasing stage, and the stage must be `in_progress` or `partial`. A successful edit writes `po.terms_updated` with the old and new values in the same transaction and dispatches `TrackingActionCompleted` after commit.

*Unit cost autopopulate*
- `GET /products?supplier_id=` returns a `suggested_unit_cost` per product. The source is in Open Item 53. It is only a suggestion: `unit_cost` is still required when the PO is created, and it is never taken from a selling price.

*PO preview shape* (used by create, preview, list, edit and generate)
- `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_id`, `supplier_name`, `payment_term_id`, `ewt`, `request_date` (`YYYY-MM-DD`), `encoded_by`, `delivery_days`, `ship_to`, `po_paid`, `salesperson_name`, `deal_remark`, `status`, `items[]` and `total`.
- Each item contains `po_item_id`, `deal_item_id`, `product_id`, `item_code`, `description`, `quantity_ordered`, `unit_cost`, `total` and `quantity_received`.
- `supplier_name` is read from the linked supplier. `deal_id`, `deal_number`, `salesperson_name`, `deal_remark` and `items[].deal_item_id` are `null` for restock. Money values are two-decimal strings.
- The Inventory lookup and RR responses read `supplier_name` from the linked supplier and `product_name` from the PO item's `description`.

**v1.10 Purchasing slice**
- The implemented create, preview and generate actions are `POST /deals/{deal}/purchase-orders`, `GET /purchase-orders/{po}/preview`, and `POST /purchase-orders/{po}/generate`.
- Create accepts the request fields defined in the v2.0 block above. Laravel structural validation uses the framework's default `422` response shape.
- `po_number` is a unique typed number; no format is inferred or enforced.
- `payment_term_id`, when supplied, must identify an active supplier payment term.
- A new PO starts as `draft`. Draft POs are not active POs: they do not block creating a second PO and do not satisfy generated-PO coverage or duplicate checks.
- Create requires `tracking.act` against the deal's Purchasing stage and then runs `DealApproved`, followed by the Purchasing stage guard and the remaining Purchasing CoR checks. The stage guard permits only Purchasing `in_progress` or `partial` and returns `403`; after Purchasing is `ready` or `done`, create returns `403`.
- Create check order: `DealApproved`, `HasItems`, `ItemQuantity`, `SourceType`, `Supplier`, `ItemPrice`, and `DuplicatePo`. `DealLink` is satisfied because the PO is created from the resolved `{deal}` route and the requested item links are checked against that deal.
- `DealApproved` requires the deal review's `approved_at` to be set.
- `HasItems` requires at least one item.
- `ItemQuantity` requires every `deal_item_id` to belong to the resolved deal and every requested quantity to exactly equal that deal item's quantity.
- `SourceType` permits only `customer_order` on the deal-create action (v2.0). Manager-approved restocking without a deal is handled by the separate restock endpoint and does not use this deal-create action.
- `Supplier` requires `supplier_id` (v2.0).
- `ItemPrice` requires `unit_cost` to be present and greater than zero.
- `DuplicatePo` rejects a repeated `deal_item_id` in one create request or an item already present on a generated PO. A draft PO does not block duplicate checks.
- Each failed create check returns `{ "check_name", "reason" }`, writes `check.failed` against the Purchasing stage in the same transaction, and creates no PO.
- Success creates the PO and items and writes `po.drafted`; it returns `201` with status `draft`.
- Preview requires `tracking.view` against the deal and returns no data if the user is unauthorized.
- Generate requires `tracking.act` against the deal's Purchasing stage and permits a PO only from status `draft`; a generated PO fails `422` with `PoLocked` and makes no change. Generate also requires Purchasing `in_progress` or `partial` and re-runs `DuplicatePo`; a `DuplicatePo` failure returns `422`, writes `check.failed` against Purchasing, and makes no PO or stage change.
- Generate runs in one transaction with row locks on the Purchasing stage. It sets the PO to `generated`, sets Purchasing `ready` (v6.0) if every deal item is covered by a generated PO, otherwise sets Purchasing `partial`, and writes `po.generated`.
- Inventory does not change; the move starts it (v6.0).
- Generate dispatches `TrackingActionCompleted` after commit.
- Create and preview return the PO preview shape defined in the v2.0 block above. Generate returns the same preview shape plus `stages: { "purchasing", "inventory" }`.
- `po.drafted` and `po.generated` are `stage_events` timeline entries.
- The add-item endpoint, re-PO endpoint and item-edit `PoLocked` behavior remain deferred. The restock endpoint was deferred in v1.10 and is specified in v2.0.

**v1.15 Purchasing read slice**
- `GET /deals/{deal}/purchase-orders` lists every purchase order belonging to the resolved deal, regardless of PO status.
- The result is ordered by `po_id` ascending and uses the PO preview shape defined in the v2.0 block above.
- A deal with no purchase orders returns `{"data": []}`.
- The endpoint requires `tracking.view` against the resolved deal. It returns `401` when unauthenticated, `403` when unauthorized, and `404` when the deal does not exist.
- The endpoint is read-only. It makes no stage/status change, writes no `stage_events`, and dispatches no Laravel events.

**CoR (stops at first failure)**
1. `DealApproved` - validated and approved in Accounting.
2. `HasItems` - at least one PO item.
3. `ItemQuantity` - above zero and matches the request (the deal's items and quantities).
4. `SourceType` - customer order or restock.
5. `DealLink` - required unless restock.
6. `Supplier` - one supplier is set on every PO.
7. `ItemPrice` - unit cost is set.
8. `DuplicatePo` - item not already on an **active** PO (active means `generated`, `partially_received`, or `received`; draft, superseded, and cancelled POs do not count).
9. `PoLocked` - applies when editing: a `generated` PO cannot be changed (the employee must create a re-PO).

**Class `PurchaseOrder`:** `poNumber`, `dealId`, `supplierId`, `items`, `sourceType`, `status`, `longDescription`. **Behaviors:** `addItem()`, `setSource()`, `preview()`, `generate()`. **Note:** "generate" must at least create the PO record and, once every item is covered, make Purchasing `ready`; document output is deferred.

### Stage 4 - Inventory (class `ReceivingReport`)

**What happens**
- OT-IN-01: Check item availability against the PO; mark the receipt complete or incomplete.
- OT-IN-02: Arrange delivered items and attach the **DR** (delivery receipt).
- OT-IN-03: Only confirmed PO items add stock. **No manual add item.**
- OT-IN-04: Entering a PO number autofills the RR.
- OT-IN-05: **Partial RR is allowed.**
- OT-IN-06: An RR can be saved as `active` and checked before it is posted (v4.0). There is no separate preview endpoint.
- OT-IN-07: Item history with serial number (S/N) per deal and per PO.
- OT-IN-08: **Deferred:** stock allocation figures on the Inventory dashboard are not implemented in this slice.
- OT-IN-09: Ace or the Inventory Assistant enters serial numbers.
- OT-IN-10: The technician checks the item, serial number and specifications.
- OT-IN-11: A mismatch is reported to Ace or the Inventory Assistant.
- OT-IN-12: A standard unit takes about 30 minutes to assemble.
- OT-IN-13: At Inventory completion, a permitted user decides whether the deal proceeds through Technical; if not, Technical is `not_required` and the deal proceeds directly to Invoicing. Since v6.0 the decision is made when Inventory is moved to the next stage.

Active PO status is `generated`, `partially_received`, or `received`. `draft`, `superseded`, and `cancelled` POs are not active.

**v4.0 Inventory rework**

This block replaces the v1.13 contract below wherever they differ.

*Save, edit and post*
- A receiving report always belongs to one PO. `POST /receiving-reports` takes an optional boolean `post`, default `true`. With `true` the RR is final at once, as before. With `false` it is saved as `active`.
- An `active` RR changes no PO, stage or stock. It writes `rr.started` on the Inventory stage. Its serials are stored, so no other RR can use them.
- A PO has at most one `active` RR. Creating another RR for that PO, posted or not, stops at `NoActiveReport`.
- `PATCH /receiving-reports/{rr}` replaces `dr_number`, `supplier_invoice_number` and `items[]` of an `active` RR and writes no history. `POST /receiving-reports/{rr}/post` makes it final with its saved contents. Both run every check again. An RR that is not `active` returns `422` `ReportActive` and nothing changes.
- A final RR can't be edited or deleted.
- A final RR is `posted` when nothing on the PO is open and `partial` otherwise. A `partial` RR stays `partial` when a later RR completes the PO, because it records one delivery (Open Item 64).

*Costs*
- Each item accepts an optional `unit_cost` (above zero, at most two decimals): the cost on the supplier's SI. When it is absent, the PO's unit cost is used. Costs never change the PO or the product. An item total above `9999999999999.99` is a structural `422`.
- When a final RR has a unit cost that differs from the PO, the RR still succeeds, because the goods have arrived. The response has a `cost_mismatch` warning. For a deal, `rr.cost_mismatch` is written on the **Purchasing** stage with payload `{rr_id, rr_number, po_id, po_number, items: [{po_item_id, po_unit_cost, received_unit_cost}]}`. How Purchasing corrects it is in Open Item 65.

*Stock*
- Making an RR final adds each received quantity to the product's `quantity_on_hand`, also when the RR is `partial`. It happens in the same transaction as the RR.
- Confirming a delivery subtracts everything received for that deal, and never goes below zero.
- `quantity_available` is `quantity_on_hand` minus the units received for deals that are not yet delivered or cancelled, and never below zero. It is computed, not stored.

*Restock*
- A restock PO is looked up and received through the same endpoints. The caller needs `tracking.act` for the Inventory stage; there is no deal and so no stage guard. `deal_id`, `deal_number` and `stages` are `null`, serials have no deal, and no history or event is written, also when a check fails.

*Response shapes*
- **RR shape:** `rr_id`, `rr_number`, `po_id`, `po_number`, `deal_id`, `dr_number`, `supplier_invoice_number`, `status`, `posted_by`, `posted_at`, `items[]`. Each item has `rr_item_id`, `po_item_id`, `product_name`, `quantity_received`, `unit_cost`, `total` and `serials[]`.
- Create, edit and post return the RR shape plus `po_status`, `stages: {"inventory"}` and `warnings: [{"code", "message"}]`.
- Lookup adds `item_code`, `is_serialized` and `unit_cost` to each item, and `active_report`: the RR shape, or `null`. Quantities in an `active` RR count as open.
- `GET /deals/{deal}/receiving-reports` returns `{"data": [RR shape]}`, oldest first.
- `GET /products/{product}/units` lists one row per serial, newest first, paginated: `serial_id`, `serial_number`, `rr_number`, `po_number`, `deal_id`, `deal_number`, `received_at`, `status` (`in_stock` or `delivered`). Serials on an `active` RR are not listed.

**v1.13 Inventory slice**
- `GET /purchase-orders/lookup/{po_number}` is a read-only lookup. Only an unknown PO number uses route-level `tracking.act`. A known PO lookup requires `tracking.act` against that deal's Inventory stage and has no Inventory stage-status guard, so received POs can be looked up.
- The lookup response contains `po_id`, `po_number`, `deal_id`, `deal_number`, `source_type`, `supplier_name`, `status`, and `items[]` with `po_item_id`, `product_name`, `quantity_ordered`, `quantity_received`, and `quantity_open`. v4.0 adds more fields, including the unit cost.
- Lookup on `draft` returns `422 PoExists`. Lookup on `superseded`, `cancelled`, or another closed/non-active PO returns `422 PoOpen`. Lookup on `received` returns `200` with `quantity_open = 0`. Lookup never writes history.
- `POST /receiving-reports` requires `tracking.act` against the resolved deal's Inventory stage. The stage guard permits only Inventory `in_progress` or `partial`; a known PO also uses the PO/CoR checks below.
- Request fields are `po_number` required, nullable `dr_number` maximum 100, and required non-empty `items[]` containing `po_item_id`, `quantity`, and optional `serials[]`. A missing or non-integer `quantity` is Laravel structural validation `422`; it does not run a CoR check or write history.
- Laravel structural validation uses the default `422` shape for `po_number`, `dr_number`, `items[]`, and item structure. `po_number` and non-empty `items[]` are required.
- A success response is `201` with `rr_id`, `rr_number`, `po_id`, `po_number`, `deal_id`, `dr_number`, `status`, `items[]`, `po_status`, and `stages: { "inventory" }`.
- The response shape is replaced by the v4.0 RR shape.
- `rr_number` is generated by the server and unique. `dr_number` is nullable. `SerialNumber` and `DeliveryReceipt` requiredness are deferred; no serialized-item or DR-required flag exists.
- `Completeness` never fails. It sets RR `posted` if nothing on the PO remains open, otherwise `partial`. The PO becomes `received` if fully received and `partially_received` otherwise.
- Inventory becomes `ready` (v6.0; `done` before) only when every non-draft, non-superseded, non-cancelled PO for the deal is fully received. In this slice, this means every active PO has status `received`; an open or partially received active PO leaves Inventory `partial`.
- Neither `ready` nor `partial` sets `completed_at` or changes Technical or Invoicing. The move sets `completed_at` and dispatches `DealStageCompleted`.
- Receiving restock POs is specified in v4.0. The cancellation endpoint and PO cancellation behavior remain in the v1.11 contract but are not added to this receiving slice.
- Role-specific serial entry in OT-IN-09, technician verification in OT-IN-10 and OT-IN-11, and the Technical route decision in OT-IN-13 are not enforced as CoR checks in this slice.

**CoR (stops at first failure)**
1. `PoExists` - the PO exists and is not draft.
2. `PoOpen` - the PO status is `generated` or `partially_received`.
3. `NoActiveReport` - the PO has no other `active` RR (v4.0).
4. `ItemOnPo` - every received item belongs to the resolved PO.
5. `Quantity` - every quantity is positive, not above the PO item's open quantity, and no `po_item_id` is repeated in the request.
6. `SerialUnique` - serials are unique within the request and within the `item_serials` of other RRs, and serial count does not exceed quantity.
7. `Completeness` - sets RR status and never fails.

An unknown PO number uses route-level `tracking.act` and returns `422 PoExists` with no history. Every check failure for a known PO, including `draft`, `superseded`, and `cancelled`, writes `check.failed` on that PO deal's Inventory stage in the same transaction. Known PO authorization is checked against the resolved deal and Inventory stage. An unknown PO writes no history. A structural 422 also writes no history.

**Class `ReceivingReport`:** `rrNumber`, `poNumber`, `drNumber`, `items`, `serialNumbers`, `status`, `longDescription`, `history`. **Behaviors:** `matchPo()`, `markComplete()`, `generate()`, `updateStock()`.

**Stage status:** `partial` while at least one PO item is still open, `ready` when all PO items for the deal are received, and `done` once the deal is moved on (v6.0).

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

**Ending (team assumption, Open Item 26):** approval using `tracking.stage.approve` makes Technical `ready`; "Move to next stage" then sets Technical `done` and Invoicing `in_progress` (v6.0).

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
- Since v6.0 Inventory becomes `ready`, not `done`, and the route is chosen by "Move to next stage". This endpoint stays for deals whose Inventory was `done` before v6.0; on a `ready` Inventory it returns `422`.

*Approval* - `POST /deals/{deal}/technical/approve`
- No body. Requires `tracking.stage.approve` against the deal's Technical stage.
- Technical `ready` or `done` returns `409`. Any other status except `in_progress` returns `403` (stage guard). Neither changes anything.
- Sets Technical `ready` (v6.0) and writes `technical.approved` on the `technical` stage with payload `{ "approved_by", "approved_at" }`. Invoicing does not change and `completed_at` stays `null` until the move.
- Success is `200 { "deal_id", "approved_by", "approved_at", "stages": { "technical", "invoice" } }`.
- Dispatches `TrackingActionCompleted` after commit.

*Read* - `GET /deals/{deal}/technical`
- Requires `tracking.view` against the deal.
- Returns `200 { "deal_id", "deal_number", "status", "started_at", "completed_at", "duration_seconds", "items": [{ "deal_item_id", "product_name", "quantity" }] }`.
- `status` is the Technical stage status. `duration_seconds` is `completed_at - started_at` in whole seconds, and `null` until both are set (since v6.0, until the deal is moved on). No prices or serials are returned.
- The read changes nothing, writes no history and dispatches no event.

Both actions lock the affected stage rows and write the stage changes and history in one transaction. The new `technical.*` events are not added to the timeline endpoint in this slice.

A migration adds `not_required` to `deal_stages.status` on MySQL and SQLite and leaves existing rows unchanged.

### Stage 6 - Invoicing (internal key `invoice`; class `SalesInvoice`)

**What happens**
- OT-IV-01: Choose the payment mode and client terms, and validate them (v3.0: chosen here, not in Accounting).
- OT-IV-02: Choose the VAT type (inclusive, zero-rated, exempt), the sale category and whether the client is government, and apply VAT and withholding from them (v3.0).
- OT-IV-03: Compute gross, VAT, net, withholding and amount due. The client never supplies amounts.
- OT-IV-04: Generate the sales invoice (SI) from the deal.
- OT-IV-05: **Partial:** an SI is not required before every release; a delivery or turnover may proceed with a DR and warranty certificate.
- OT-IV-06: The employee assigned to the Invoicing stage invoices. (iFixz's current invoicer is JD; no separate role.)
- OT-IV-07: The invoice uses the **selling price** from the deal (set by Sales, margin included), never the PO `unit_cost`.
- OT-IV-08: Gross profit (default, not yet confirmed) = selling-price total minus PO `unit_cost` total.

**CoR (stops at first failure)**
1. `DealApproved` - approval still valid.
2. `ItemsReceived` - covered by an RR or by allocated stock, or the deal is service-only.
3. `NotInvoiced` - no double invoicing.
4. `PaymentMode` - a payment mode is selected.
5. `PaymentTerms` - the selected client term is valid.
6. `VatType` - inclusive, zero-rated or exempt.
7. `Withholding2307` - the VAT type and sale category have a known withholding rule.
8. `Government` - the government rule is known for the VAT type.
9. `TotalComputation` - gross, VAT, withholding and amount due add up.

**Class `SalesInvoice`:** `invoiceNumber`, `dealId`, `items`, `vatType`, `withholding`, `total`, `grossProfit`. **Behaviors:** `computeTax()`, `computeProfit()`, `preview()`, `issue()`.

**v1.18 Invoicing slice**

One sales invoice per deal, for all of its items. Partial invoicing (AC-12), DR-only delivery, invoice cancellation and editing, and printed documents are deferred.

*Selections* (v3.0; both endpoints take them)

| Key | Type | Required | Meaning |
| --- | --- | --- | --- |
| `payment_mode_id` | positive integer | Yes | Payment mode, checked by `PaymentMode` |
| `payment_term_id` | positive integer or `null` | No | Client term, checked by `PaymentTerms`. When given it must be an active term of type `client`. Whether it fits the payment mode is not enforced (Open Item 35) |
| `vat_type_id` | positive integer | Yes | Must identify `inclusive`, `zero-rated` or `exempt`; checked by `VatType` |
| `sale_category` | `products` or `services` | Yes | Used by `Withholding2307`. One category per invoice; a deal that mixes both uses the category Invoicing picks (Open Item 63) |
| `is_government` | boolean | Yes | Used by `Government` |

A missing or wrong selection is a check failure (`422` with `check_name` and `reason`), not a Laravel validation error.

*Amounts* (two-decimal strings in responses; computed by the server from the deal's current items, half-up rounding per amount)
- `gross` is the sum of quantity times unit price of the deal items.
- VAT-inclusive: `vat_amount` = gross / 1.12 * 0.12. Zero-rated: `0.00`. `net` = gross minus VAT.
- `withholding_amount`: VAT-inclusive products 1% of net, services 2% of net; zero-rated 1% of gross for both. **VAT-inclusive government sales are a flat 6% of net (1% + 5%), for products and services.**
- `total` (amount due) = gross minus withholding. VAT is not subtracted again.
- VAT-exempt sales have no confirmed withholding rule and stop at `Withholding2307` (Open Item 31). Zero-rated government sales stop at `Government` (Open Item 32).
- `withholding_2307_rate_id` stays `null` until the rate mapping is confirmed (Open Item 30).
- Samples from iFixz invoices: 236,960.00 gives VAT 25,388.57, withholding 2,115.71 and due 234,844.29; zero-rated 399,722.00 gives withholding 3,997.22 and due 395,724.78; government 488,970.00 gives withholding 26,194.82 and due 462,775.18.
- `gross_profit` is `gross` minus the sum of `quantity_ordered * unit_cost` over the items of the deal's POs, excluding `draft`, `superseded` and `cancelled` POs. It may be negative. This formula is the team default (Open Item 11).

*Checks, in order, stopping at the first failure*
1. `DealApproved` - the deal has a review with `approved_at`.
2. `ItemsReceived` - the Inventory stage is `done`, or `not_required` on a service-only deal.
3. `NotInvoiced` - the deal has no sales invoice.
4. `PaymentMode`, `PaymentTerms`, `VatType`, `Withholding2307` and `Government` check the selections above, in that order.
5. `TotalComputation` - the computed amounts match the amounts recomputed from the deal items and the selections.

*Permission and stage guard (both endpoints)* - `tracking.act` against the deal's Invoicing stage, otherwise `403`. The stage must be `in_progress` or `partial`, otherwise `403`. The one exception: when the deal already has an invoice, the call reaches the checks and fails `NotInvoiced` with `422`.

*Preview* - `POST /deals/{deal}/invoice/preview`
- Request: the selections above.
- Success is `200 { "deal_id", "deal_number", "payment_mode_id", "payment_term_id", "vat_type_id", "sale_category", "is_government", "withholding_2307_rate_id", "gross", "vat_amount", "net", "withholding_amount", "total", "gross_profit", "items": [{ "deal_item_id", "product_name", "quantity", "unit_price", "line_total" }] }`.
- A failed check returns `422`. Preview writes nothing, including `check.failed`, and dispatches no event.

*Issue* - `POST /deals/{deal}/invoice/issue`
- Request: the selections above, `invoice_number` (required string, max 100, unique) and `si_date` (required, `Y-m-d`). Invalid `invoice_number` or `si_date` values return Laravel's default `422` and write nothing.
- A failed check returns `422` and writes `check.failed` on the `invoice` stage, following the Purchasing check-failure response and payload.
- Success, in one transaction with the stage rows locked: creates the `issued` invoice with its selections and amounts, sets Invoicing `ready` (v6.0), and writes `invoice.issued` on the `invoice` stage with payload `{ "invoice_id", "invoice_number", "si_date", "total" }`. Delivery does not change; the move starts it.
- Success is `201` with the preview fields plus `invoice_id`, `invoice_number`, `si_date`, `status` and `"stages": { "invoice", "delivery" }`. v6.0 adds `document_type` and `dr_number` (see below).
- Dispatches `TrackingActionCompleted` after commit.

**v6.0 Invoicing documents (D2)**

*What is issued*
- OT-IV-09: Invoicing issues **either** a sales invoice (SI) with a delivery receipt (DR), **or** a warranty receipt (WR). An SI and its DR always exist together. A WR replaces both; it is used when the client pays at the counter. Invoicing chooses.
- OT-IV-10: The SI and the WR show prices. The DR shows no prices.
- OT-IV-11: The SI number is typed from the pre-printed BIR series, as before. DR and WR numbers are generated by the server.
- OT-IV-12: Each document can be printed. The SI prints with or without the company header, because some SIs are printed on pre-printed forms. Printing is done by the page; the API returns the document's data.
- OT-IV-13: Every document carries the sale remark used in the old system: `D#<deal number> <TAX TYPE> - <TERMS>`, for example `D#54899 ZERO RATED - 30 DAYS TERMS`. The old system also put the client's PO in brackets after the deal number; Zentra leaves it out until the client PO is imported (Open Item 68).

*Issue changes*
- `invoice/issue` accepts `document_type`: `si` (default) or `wr`. Any other value returns Laravel's default `422`.
- With `si`, `invoice_number` is required as before. The same transaction creates the DR with the next DR number and links it to the invoice.
- With `wr`, `invoice_number` must be absent (otherwise Laravel's default `422`). The server sets `invoice_number` to the next WR number. No DR is created.
- **DR number:** `DR-` + 7 zero-padded digits. **WR number:** `WR1-` + 6 zero-padded digits, the format of the old system's printed WRs. Each is the highest number already used plus one, starting at `DR-0000001` and `WR1-000001`, and never reused. Two documents issued at the same time get different numbers. When the digits run out (above `9999999` or `999999`), issue returns `422` and writes nothing. The starting numbers and the meaning of the `1` are Open Item 70.
- The checks, amounts, stage changes and `invoice.issued` event are the same for both types. `invoice.issued` adds `document_type` to its payload.
- The issue response adds `document_type` and `dr_number` (`null` for a WR).
- `GET /deals/{deal}` adds `document_type` and `dr_number` to `sales_invoice`.

*Documents* - `GET /deals/{deal}/documents/{type}`
- `{type}` is `sales-invoice`, `delivery-receipt` or `warranty-receipt`. Any other value returns `404`.
- Requires `tracking.view` against the deal (the deal read already shows the invoice amounts); otherwise `403`. `401` when unauthenticated.
- `404` when the deal has no such document: no invoice yet, a DR or SI asked for on a WR deal, or a WR asked for on an SI deal.
- Reads only: writes no history and dispatches no event.
- Success is `200` with:

| Key | `sales-invoice` | `delivery-receipt` | `warranty-receipt` |
| --- | --- | --- | --- |
| `document_type` | `sales-invoice` | `delivery-receipt` | `warranty-receipt` |
| `number` | The invoice number | The DR number | The WR number |
| `date` | `si_date` (`Y-m-d`) | `si_date` | `si_date` |
| `invoice_number`, `dr_number` | Both | Both | `invoice_number` only; `dr_number` is `null` |
| `deal_id`, `deal_number`, `sale_remark` | Yes | Yes | Yes |
| `client` | `{ "name", "contact", "phone", "email", "address", "tin" }`; `tin` is `null` until its source is known (Open Item 71) | Same | Same |
| `sales_agent` | Yes | Yes | Yes |
| `terms` | Client term name, or the payment mode name when there is no term | Same | Same |
| `payment_mode` | Payment mode name | Same | Same |
| `items[]` | `line_no`, `item_code`, `description`, `quantity`, `serials[]`, `unit_price`, `amount` | Same without `unit_price` and `amount` | Same as the SI |
| `totals` | `vatable_sales`, `vat_amount`, `zero_rated_sales`, `vat_exempt_sales`, `total_sales`, `less_vat`, `net_of_vat`, `withholding_amount`, `amount_due` | `null` | `grand_total`, `less_vat`, `payable` |

- Items are the deal items in `deal_item_id` order, numbered from 1. `description` is the deal item's product name. `item_code` is the product code on the deal item's PO line in an active PO, or `null`. `serials[]` lists the serial numbers received for that deal item on final RRs, in serial order. Money values are two-decimal strings.
- SI totals: `total_sales` is `gross`; `vat_amount` and `less_vat` are the VAT; `net_of_vat` is `net`; `vatable_sales` is `net` for a VAT-inclusive sale and `0.00` otherwise; `zero_rated_sales` is `gross` for a zero-rated sale and `0.00` otherwise; `vat_exempt_sales` is `0.00`, because exempt sales cannot be issued yet (Open Item 31); `amount_due` is `total`.
- WR totals follow the old WR print: `grand_total` is `net`, `less_vat` is the VAT and `payable` is `gross`.
- `sale_remark`: `D#` + the first number in the deal number (the whole deal number when it has none), a space, the tax type (`VAT INC`, `ZERO RATED` or `VAT EXEMPT`, after the old system's remarks), ` - `, and `terms` in capitals.
- The terms and conditions printed on the DR and WR (one-year limited warranty, seven-day item change policy) are fixed text on the page, not API data.

*Not in this slice*
- The GP report import (Open Item 62), the "Non-VAT" tax type, discounts (SC/PWD/solo parent), the client PO on documents (Open Item 68), the client TIN (Open Item 71), PDF files and reprint history.

The `invoice.issued` event is not added to the timeline endpoint in this slice.

### Stage 7 - Delivery (class `Delivery`)

**What happens**
- OT-DL-01: Validate the schedule: **AM or PM** slot (set by AM or PM, per the diagram).
- OT-DL-02: The delivery crew sees items, payment type and address.
- OT-DL-03: Confirm the delivery status of items (partial deliveries allowed, using the DR).
- OT-DL-04: **COD:** confirm the payment was collected. For other payment modes, follow what Invoicing set.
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
- The deal is COD when the payment mode on its sales invoice (v3.0) is named `COD` (the slice's migration adds that mode).
- Checks, in order, stopping at the first failure: 1. `CodAmount` - for a COD deal, `cod_collected_amount` is present (zero is accepted). For any other payment mode the field is ignored and stored as `null`.
- A failed check returns `422` and writes `check.failed` on the `delivery` stage.
- Success, in one transaction with the stage rows locked: sets the delivery `delivered`, sets `delivered_at` to the server time and stores `cod_collected_amount` (COD only), sets Delivery `ready` (v6.0; Collection does not change until the move), and writes `delivery.confirmed` on the `delivery` stage with payload `{ "delivery_id", "delivered_at", "cod_collected_amount" }`.
- **Stock (v4.0):** the same transaction subtracts the units received for the deal from `quantity_on_hand` (Stage 4).
- Success is `200` with the schedule response fields as updated plus `"stages": { "delivery", "collection" }`.
- In responses `schedule_date` is `Y-m-d`, `delivered_at` is `Y-m-d H:i:s` in the application timezone, and `cod_collected_amount` is a two-decimal string (or `null`).
- Dispatches `TrackingActionCompleted` after commit.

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

Prefix `/api/v1/order-tracking`. All routes use `auth:sanctum`, `user.active` plus the gate shown. For every endpoint operating on a deal or stage, the controller resolves the target and checks permission against that specific deal and stage; route middleware alone is insufficient. Stage-action routes also run the stage guard in Section 4. Stage history, including `check.failed`, is written synchronously in the same database transaction as the action. After the transaction commits, the application dispatches Laravel events; listeners handle Bitrix24 write-back and notifications only.

| Method | Endpoint | Auth / Middleware | Request | Response |
| --- | --- | --- | --- | --- |
| `GET` | `/deals` | `can:tracking.view` | Query: `stage`, `status`, `q` (deal number), `page` | `200` paginated deals with per-stage status, scoped by role |
| `GET` | `/deals/{deal}` | `can:tracking.view,deal` | | `200` deal, items, `deal_stages`, derived overall status |
| `GET` | `/deals/{deal}/timeline` | `can:tracking.view,deal` | | `200` `stage_events` in order (history) |
| `GET` | `/deals/{deal}/purchase-orders` | `can:tracking.view,deal` | | `200` `{"data":[...]}`; every PO for the deal in every status, ordered by `po_id` ascending; each entry uses exactly the existing PO preview shape; `{"data":[]}` for a deal with no POs; `401` unauthenticated, `403` unauthorized, `404` unknown deal |
| `POST` | `/deals/{deal}/cancel` | `can:tracking.stage.approve,dealStage` + manager role | No body or required reason | `200` deal cancelled; release allocated stock not yet invoiced and cancel the PO if stock has not been received; `403` for non-managers |
| `GET` | `/deals/{deal}/accounting/unpaid-deals` | `can:tracking.act` against the Accounting stage | | `200` the client's other unpaid deals (Stage 2); nothing written |
| `POST` | `/deals/{deal}/accounting/validate` | `can:tracking.act` + stage guard; `returned` is explicitly allowed | nullable `remarks` (max 1000) | `200` validated review and non-persisted warnings; `422` blocking check failure; `409` if already approved or on hold |
| `POST` | `/deals/{deal}/stages/{stage}/move` | `can:tracking.act` against `{stage}` (v6.0) | `technical_required` (boolean, Inventory only) | `200` the moved stage, the started stage and all stage statuses; `422` `StageReady` or invalid body; `409` stage already `done`/`not_required` or deal not active; `404` unknown or unmovable stage; `403` permission |
| `POST` | `/deals/{deal}/accounting/approve` | `can:tracking.stage.approve` + stage guard | optional `service_only` (boolean) | `200` approved review and stage statuses (Accounting `ready`, v6.0); `422` if never validated or if not revalidated after return; `409` if already approved or on hold |
| `POST` | `/deals/{deal}/accounting/hold` | `can:tracking.stage.approve` against the Accounting stage | `reason` (required string, max 1000) | `200` `{ "review" }`; `422` invalid reason; `409` if not `in_progress`, approved or already on hold |
| `POST` | `/deals/{deal}/accounting/release` | `can:tracking.stage.approve` against the Accounting stage | No body | `200` `{ "review" }`; `409` if not on hold |
| `POST` | `/deals/{deal}/accounting/return` | `auth:sanctum` + `can:tracking.stage.approve,dealStage` | JSON `{ "reason": "required string, max 1000" }` | `200` `{ "deal_id", "stage": "accounting", "status": "returned", "reason", "returned_by", "returned_at" }`; `422` missing/invalid reason; `409` if Accounting is not `in_progress` or the deal is on hold; `403` missing permission; `401` unauthenticated |
| `POST` | `/deals/{deal}/purchase-orders` | `can:tracking.act` + stage guard | `po_number` (required, unique, max 100), `source_type`, `supplier_id`, `salesperson_name`, `deal_remark`, optional `payment_term_id`, `ewt`, `request_date`, `delivery_days`, `ship_to`, `items[]` `{deal_item_id, product_id, quantity_ordered, unit_cost}` | `201` draft PO preview; `422` `DealApproved`/`HasItems`/`ItemQuantity`/`SourceType`/`Supplier`/`ItemPrice`/`DuplicatePo` check failure; structural errors use Laravel's default `422`; `403` permission or Purchasing stage guard |
| `PATCH` | `/purchase-orders/{po}` | `can:tracking.act` + stage guard (customer order); restock guard (restock) | `payment_term_id` and/or `ewt` | `200` PO preview shape; `422` `PoLocked` if the PO is not `draft`; structural `422`; `403` permission or stage guard |
| `POST` | `/purchase-orders/{po}/items` | `can:tracking.act` | `product_id`, `quantity_ordered`, `unit_cost` | **Deferred (not in the v1.10 slice).** Existing contract: `200`, or `422` (`PoLocked`) if the PO is already `generated`; add-item and item-edit `PoLocked` behavior remain deferred. |
| `GET` | `/purchase-orders/{po}/preview` | `can:tracking.view` | | `200` the preview shape defined in Stage 3; `403` without deal-view authorization |
| `POST` | `/purchase-orders/{po}/generate` | `can:tracking.act` + stage guard | | `200` preview shape plus Purchasing/Inventory stages (Purchasing `partial` or `ready`, v6.0); a restock PO uses the restock guard and returns `stages: null` (v4.0); PO `generated` and locked; `422` `PoLocked` for a generated PO or other generate-time check failure; `403` permission or Purchasing stage guard |
| `POST` | `/purchase-orders/{po}/re-po` | `can:tracking.act` + stage guard | | **Deferred (not in the v1.10 slice).** Existing contract retained: `201` new draft PO copying the items, with `replaces_po_id` set; `422` if the PO is not `generated` |
| `POST` | `/purchase-orders/restock` | `can:tracking.act` + manager approval | `po_number` (required, unique, max 100), `supplier_id`, optional `payment_term_id`, `ewt`, `request_date`, `delivery_days`, `ship_to`, `items[]` `{product_id, quantity_ordered, unit_cost}` | `201` restock PO (PO preview shape) tagged `Open Stock`; `403` without Purchasing permission or manager approval; structural `422` |
| `GET` | `/products` | Catalog guard (read) | Query: `q` (item code or description), `brand_id`, `category_id`, `supplier_id`, `page` | `200` paginated products; with `supplier_id`, each product also has `suggested_unit_cost` (two-decimal string or `null`). Every product shape has `quantity_available` (v4.0) |
| `POST` | `/products` | Catalog guard | `brand_id`, `category_id`, `description`, nullable `cost_type`, `is_serialized`, `is_bundle`, `reorder_limit`, nullable `default_selling_price` | `201` `{ "product", "warnings": [{ "code", "message" }] }`; structural `422` |
| `PATCH` | `/products/{product}` | Catalog guard | `description`, `cost_type`, `is_serialized`, `reorder_limit`, `default_selling_price` | `200` the product; `item_code`, `brand_id`, `category_id`, `is_bundle` and `quantity_on_hand` cannot be changed |
| `GET` | `/suppliers` | Catalog guard (read) | Query: `q` (code or name), `page` | `200` paginated suppliers |
| `POST` | `/suppliers` | Catalog guard | Supplier fields in Section 3, without `supplier_code`; `name` is required | `201` the supplier; structural `422` |
| `PATCH` | `/suppliers/{supplier}` | Catalog guard | The same fields | `200` the supplier; `supplier_code` cannot be changed; existing POs keep their own terms and EWT |
| `GET` | `/purchase-orders/lookup/{po_number}` | Unknown PO: route-level `tracking.act`; known PO: `tracking.act` on the Inventory stage, no stage-status guard | | `200` PO lookup with open quantities, unit costs and `active_report` (v4.0); `422 PoExists` for draft, `422 PoOpen` for superseded/cancelled/non-active, received lookup succeeds with zero open quantities; no history |
| `POST` | `/receiving-reports` | `can:tracking.act` against the Inventory stage + stage guard (no stage guard for restock) | `po_number` required; nullable `dr_number` and `supplier_invoice_number` max 100; optional boolean `post`, default `true`; required non-empty `items[]` `{po_item_id, quantity, unit_cost optional, serials[] optional}` | `201` RR action response (Stage 4, v4.0); Laravel structural `422`; known-PO CoR `422` with `check.failed` (no history for restock); unknown PO `422 PoExists` with no history |
| `PATCH` | `/receiving-reports/{rr}` | Same as create | `dr_number`, `supplier_invoice_number` and required `items[]`, as in create | `200` RR action response; `422` `ReportActive` if the RR is final; the other failures of create |
| `POST` | `/receiving-reports/{rr}/post` | Same as create | No body | `200` RR action response; `422` `ReportActive` if the RR is final; CoR `422` as in create |
| `GET` | `/deals/{deal}/receiving-reports` | `can:tracking.view,deal` | | `200` `{data: [RR shape]}` |
| `GET` | `/products/{product}/units` | Catalog guard (read) | Query: `page`, `per_page` | `200` paginated units as defined in Stage 4 |
| `POST` | `/deals/{deal}/inventory/route` | `can:tracking.act` against the Inventory stage; allowed after Inventory is `done` | `technical_required` (required boolean) | `200` route result; `422` invalid body or Inventory not `done`; `409` already routed |
| `GET` | `/deals/{deal}/technical` | `can:tracking.view,deal` | | `200` Technical status, timestamps, `duration_seconds` and items as defined in Stage 5; no serial in this slice |
| `POST` | `/deals/{deal}/technical/verify` | `can:tracking.act` + Technical stage guard | | Proposed only; do not implement the `SalesPoMatch` check until compared fields and whether mismatch blocks are confirmed |
| `POST` | `/deals/{deal}/technical/approve` | `can:tracking.stage.approve` + Technical stage guard | No body | `200` Technical `ready` (v6.0); `409` already `ready` or `done`; `403` permission or stage guard |
| `POST` | `/deals/{deal}/technical/technicians` | Proposed: authorization against the specific deal and Technical stage; assignment permission/eligible role TBD | `user_ids[]` | Proposed: creates per-deal technician assignment rows; `assigned_by` is the actor and `assigned_at` is recorded |
| `POST` | `/deals/{deal}/invoice/preview` | `can:tracking.act` + stage guard | The tax and payment selections in Stage 6 | `200` preview as defined in Stage 6; `422` check failure, nothing written; `403` permission or stage guard |
| `POST` | `/deals/{deal}/invoice/issue` | `can:tracking.act` + stage guard | The same selections, optional `document_type` (`si` or `wr`, v6.0), `invoice_number` (SI only), `si_date` | `201` sales invoice or warranty receipt, with the DR number for an SI; Invoicing `ready`; `422` invalid body or check failure; `403` permission or stage guard |
| `GET` | `/deals/{deal}/documents/{type}` | `can:tracking.view,deal` (v6.0) | `type` in `sales-invoice`, `delivery-receipt`, `warranty-receipt` | `200` the printable document data (Stage 6); `404` no such document for the deal; `403` |
| `POST` | `/deals/{deal}/deliveries` | `can:tracking.act` + stage guard | `schedule_date`, `slot`, `address`, `personnel[]` | `201` the scheduled delivery (see the v1.19 Delivery slice) |
| `POST` | `/deliveries/{delivery}/confirm` | `can:tracking.act` + stage guard | `cod_collected_amount` (COD only); `delivered_items[]` is deferred | `200` the delivered delivery plus the Delivery and Collection stage statuses (Delivery `ready`, v6.0) |
| `POST` | `/invoices/{invoice}/payments` | `can:tracking.act` + stage guard | `amount`, `method`, `paid_at`, `reference_no`, `has_2307` | `201`, or `422` |
| `POST` | `/deals/{deal}/complete` | `can:tracking.act` + Collection stage guard | | `200` if the PO tagged to the deal establishes completeness; otherwise `422` |
| `POST` | `/payments/{payment}/verify` | `can:tracking.act` | | `200` |
| `GET` | `/invoices/{invoice}/balance` | `can:tracking.view` | | `200` paid, unpaid, latest payment date, due date |
| `GET` | `/dashboards/{stage}` | `can:tracking.view` | `stage` in `inventory`, `delivery`, `collection` | `200` stage figures; Inventory stock allocation figures are deferred |
| `GET` | `/import-failures` | `can:tracking.import.retry` | Query: `status` | `200` paginated, newest first |
| `POST` | `/import-failures/{failure}/retry` | `can:tracking.import.retry` | | `200` (re-runs Lead CRM checks) or `422` (fails again, notify); `503` if the deal has no registry record or Bitrix24 cannot be read, without changing the failure |
| `GET` | `/lookups/{type}` | `can:tracking.view` | `type` in `payment-modes`, `payment-terms`, `vat-types`, `withholding-rates`, `brands`, `categories` (the last two also return `code`). For `payment-terms`, query `kind=supplier` or `kind=client` | `200` |
| `GET` | `/my-stages` | `can:tracking.view` | | `200` the stages assigned to the current user (the UI uses it to show or hide action buttons) |
| `GET` | `/stage-assignments` | `can:tracking.assign` | Query: `stage`, `user_id` | `200` assignments the actor may manage (department-limited for `dept_head`) |
| `PUT` | `/users/{user}/stage-assignments` | `can:tracking.assign,user` | `stages[]` (values from the `stage` enum) | `200` replaces the user's assigned stages; `422` if the user is not an `employee`; audited as `tracking.assignment.updated` |

**Authorization note:** route middleware without a bound model (for example `can:tracking.act`) returns `true` for any granted scope. Every deal/stage endpoint must resolve the deal and its relevant `DealStage`, then call `$user->hasAction($action, $dealStage)` before acting; where the operation is deal-wide, also check the deal target. This applies to PO, RR, Technical, invoice, delivery and payment routes. `tracking.stage.approve` is mandatory for approval actions. List endpoints filter their query by the same rules (see `Auth/SPEC.md`, Section 4A).

**Accounting API response contract**
- The review shape is `{ "deal_review_id", "deal_id", "remarks", "service_only", "validated_by", "validated_at", "approved_by", "approved_at", "hold_reason", "held_by", "held_at" }`. It is the same in `validate`, `hold`, `release` and the `accounting_review` of the deal and timeline endpoints.
- `validate` returns `200` with `{ "review", "warnings": [{ "code", "message" }] }`. `warnings` is empty or holds the unpaid-balance warning. Warnings are response-only and are not stored.
- `approve` returns `200` with `{ "deal_review_id", "deal_id", "approved_by", "approved_at", "stages": { "accounting": "ready" } }` (v6.0), with or without `service_only`. The move returns the stages it changed.
- `review.approved` is an Accounting `stage_events` entry. Its payload is `{ "deal_review_id", "validated_by", "approved_by", "approved_at", "service_only" }`; the event's `actor_user_id` is the approving user.
- `return` returns `200` with `{ "deal_id", "stage", "status", "reason", "returned_by", "returned_at" }`. `stage` is always `accounting` and `status` is always `returned`. `returned_by` is the authenticated user ID and `returned_at` is the transaction timestamp. Missing or invalid `reason` returns `422`; an authorized call for a non-`in_progress` Accounting stage returns `409` with no changes. The route requires `tracking.stage.approve` checked against the resolved Accounting stage.
- `GET /deals/{deal}/timeline` includes `review.returned` among the ordered Accounting history. `review.returned` payload is `{ "reason", "deal_review_id" }`; `deal_review_id` is nullable. Only `review.returned` and `review.held` carry a `reason` field.

Manual and read contracts for this slice:

- `POST /deals` accepts the canonical Lead CRM JSON payload and calls `DealImportService::import()`; success is `201`, import-chain failures are `422`, and structural validation uses Laravel's default `422` shape. The request limits are `bitrix_deal_id` at 50 characters, `deal_number` at 100 characters, `bitrix_client_ref` at 100 characters, `items[].product_name` at 255 characters, `items[].quantity` at the unsigned-integer maximum `4294967295`, and `items[].unit_price` at `9999999999999.99` with at most 2 decimal places. Rejected structural values create no deal, import failure, or stage event.
- `GET /deals` uses the existing deal-stage and role visibility rules, with `stage`, `status`, `q`, `page`, `per_page`, and `sort` query parameters. Since v5.0 `q` matches the deal number or the client name, and each row has `client_name`.
- `GET /deals/{deal}` returns the deal, items, ordered stage statuses, and Accounting review summary. Since v3.0 it also returns `sales_invoice`: `null`, or `{ "invoice_id", "invoice_number", "si_date", "status", "payment_mode_id", "payment_term_id", "vat_type_id", "sale_category", "is_government", "gross", "vat_amount", "net", "withholding_amount", "total" }`, plus `document_type` and `dr_number` since v6.0. Since v5.0 it also returns `client`: `{ "name", "contact", "phone", "email", "address" }` (each nullable), `sales_agent`, and on each item `suggested_product`: `null` or `{ "product_id", "item_code", "description" }`. Gross profit is left out, because Sales employees can open this endpoint for their own deals.
- `GET /deals/{deal}/timeline` returns deal-bound stage events in order (by creation time, then `event_id`). The returned event types are `deal.imported`, `check.failed`, `review.validated`, `review.approved`, `review.returned`, `review.held`, `review.released`, `po.drafted`, `po.terms_updated`, `po.generated`, `rr.started`, `rr.generated`, `rr.cost_mismatch`, and `stage.moved` (v6.0); other event types are not returned until their slices are specified, and later-stage tables that do not exist yet do not add invented timeline events. Each returned event has exactly `event_id`, `type`, `stage`, `user_id`, and `occurred_at`; only `review.returned` and `review.held` add `reason` and `deal_review_id`.
- `GET /lookups/{type}` and `GET /my-stages` return active lookup rows and the authenticated user's deduplicated stage assignments respectively.

### Laravel event contract
- Write the action's `stage_events` row synchronously in the same database transaction as the action; this includes `check.failed`. Rows remain append-only.
- A successful Accounting validation persists or overwrites the deal's single `deal_reviews` row, sets `validated_by` and `validated_at`, and writes `review.validated` in the same transaction. A failed validation writes no review data; its blocking `check.failed` history follows the CoR rule.
- Accounting approval writes `approved_by`, `approved_at`, `service_only`, Accounting `ready`, and `review.approved` in one database transaction (v6.0). The move writes Accounting `done`, the next stage `in_progress` (Purchasing, or Invoicing with the skipped stages `not_required`), and `stage.moved` in one transaction.
- Accounting hold and release write the hold fields and `review.held` or `review.released` in one database transaction. A repeat approval or validation after approval makes no change and returns `409`.
- Successful Purchasing create writes the draft PO and `po.drafted` in one transaction. Successful Purchasing generate sets the PO and stage statuses and writes `po.generated` in one transaction; `check.failed` is written for a create/generate blocking check in the same transaction.
- Accounting return writes Accounting `returned`, updates only an existing `deal_reviews` row's `return_reason` and clears `validated_by` / `validated_at`, and writes `review.returned` with `{ "reason", "deal_review_id" }` in one transaction. It does not create a review row and does not change Purchasing. An otherwise authorized repeat return or return after approval is `409` with no change. Successful re-validation sets Accounting back to `in_progress` and clears `return_reason`; a blocking failure leaves it `returned`.
- A failed import with no deal writes `stage_events.deal_id = null` only for `stage = lead_crm` and `event_type = check.failed`; the payload identifies the Bitrix24 deal and failure.
- Dispatch `TrackingActionCompleted` only after the transaction commits; dispatch `DealStageCompleted` after the transaction commits when a stage transitions to `done`. Since v6.0 that is the Lead CRM import and "Move to next stage"; reaching `ready` does not dispatch it. Both carry the deal, stage, actor, event type and relevant payload.
- `WriteTrackingChangeToBitrix24` listens for applicable changes and queues the outbound write-back.
- `NotifyTrackingSubscribers` listens for configured Technical/stage notifications. Import-failure notifications are deferred.
- These are Laravel events and listeners using publish-subscribe; no external message broker is used. Listeners handle Bitrix24 write-back and notifications only, not history. Listener failure does not undo the committed action or history; failed listener work is logged and retried, including Bitrix24 write-back.

### Bitrix24 integration contract
- **Inbound:** automatic and read-only, and owned by the Module Registry since v5.0 (`backend/spec/ModuleRegistry/SPEC.md`, "Automatic sync"). The registry finds won deals and saves records; Order Tracking creates deals from them (OT-LC-13 to OT-LC-23). The deal's current CRM stage is not consulted because it leaves Sale Process quickly. A silent duplicate means no failure row or event. The HTTP code is covered only by fake HTTP responses and made-up data; no secret or real client data is used.
- **Outbound (write-back):** no write-back is implemented in this slice. Existing/future outbound contracts remain deferred and no inbound implementation may call a write-back endpoint or alter Bitrix24.
- **PO write-back:** generated POs are written to the Bitrix24 fields iFixz already uses: "Supplier PO Number" (holds several values), "PO Created Date" and "Supplier Name". The "TPC Amount" field is empty on Deal #52837 and its meaning is unconfirmed, so it is not written until iFixz explains it. Stage changes also appear in the Bitrix24 deal timeline today ("Stage changed: Purchasing -> Inventory"); write-back should keep the stage in step.
- **Conflicts:** Zentra's computed totals win. The sync interval and URL are set on the registry module (Open Item 16).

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

### Acceptance Criteria / Test Checklist
- [ ] Happy paths: a "Deal won" deal imports and reaches a closed deal through both routes: Inventory -> Technical -> Invoicing, and Inventory -> Invoicing when Technical is not required.
- [ ] Validation & error handling: each stage's CoR stops at the first failing check and returns its name.
- [ ] Authorization / role-scope boundaries verified (`401` / `403`); deal and stage endpoints check the specific target, and unauthorized users are refused.
- [ ] Accounting `validate` persists the review and sets `validated_by` / `validated_at` only after all blocking checks pass. A blocking failure writes no review data; re-validation before approval overwrites the review; validation after approval returns `409`.
- [ ] Accounting validation returns the unpaid-balance warning separately; it is non-blocking and not persisted. Invoicing checks the client term; its fit with the payment mode is not enforced.
- [ ] Accounting `approve` takes only an optional `service_only`; it returns `422` if never validated and `409` on repeat approval. One transaction writes Accounting `ready`, `approved_by`, `approved_at`, and `review.approved`; the move then writes Accounting `done` and Purchasing `in_progress` (or the service-only route) (v6.0).
- [ ] "Move to next stage" (v6.0) moves a deal only from a `ready` stage, answers anything else with `StageReady`, `409` or `404`, and is the only action besides the import that makes a stage `done`.
- [ ] Accounting `return` requires `tracking.stage.approve` against the deal's Accounting stage, validates `reason` as required string max 1000, and permits it only from `in_progress`. Non-`in_progress` authorized calls return `409` with no changes; missing permission returns `403`.
- [ ] A successful Accounting return is one transaction that sets the stage `returned`, updates only an existing review's `return_reason`/validation fields, writes `review.returned` with nullable `deal_review_id`, leaves Purchasing unchanged, and dispatches `TrackingActionCompleted` after commit.
- [ ] `validate` is allowed on a returned Accounting stage. Success sets it `in_progress` and clears `return_reason`; blocking failure leaves it `returned` and makes no review change. `approve` on a returned stage before re-validation returns `422`, not `403`.
- [ ] `GET /deals/{deal}/timeline` includes `review.returned`, `review.held` and `review.released`; only the first two carry a `reason` field.
- [ ] Approval actions require `tracking.stage.approve`; Don Don validates and approves Accounting. Sir Kai only views and edits and does not approve. `validated_by` and `approved_by` remain separate fields.
- [ ] History is append-only and every stage action, including a failed CoR check, writes its `stage_events` row synchronously in the same database transaction.
- [ ] Laravel events are dispatched after commit; listeners handle Bitrix24 write-back and applicable notifications only. Listener failures do not undo committed actions/history and failed Bitrix24 write-back is retried.
- [ ] Technical duration is derived from the existing stage timestamps, from `in_progress` until `done`; only the target duration is open and no duration field is added.
- [ ] The `validate` HTTP request carries only `remarks`. The `invoice/preview` and `invoice/issue` requests carry the tax and payment selections; the service computes the amounts with `AccountingTotalsCalculator`, clients cannot supply amounts, and `TotalComputation` re-verifies them. `total` is amount due (gross less withholding, not gross less VAT and withholding).

**Given / When / Then**

| ID | Given | When | Then |
| --- | --- | --- | --- |
| AC-01 | A deal in Bitrix24 reaches `Deal won` with zero-width characters in the stage name | Import runs | The stage name is sanitized, the deal is imported |
| AC-02 | A deal whose number already exists | Import runs | Chain stops at `DuplicateDeal`, `import_failures` row `needs_fixing`; no notification is sent because notifications are deferred |
| AC-03 | A rejected deal fixed in Bitrix24 | Auto or manual retry runs | Deal imports and failure becomes `resolved`; if it fails again it stays `needs_fixing` |
| AC-03a | A failed import has no deal | Its failure transaction commits | `check.failed` is stored with `deal_id = null` only for `lead_crm`; payload identifies the Bitrix24 deal and failure |
| AC-03b | The deal has no registry record, or Bitrix24 cannot be read | A retry is requested | Response is `503`; failure status, attempts, and last-attempt time are unchanged |
| AC-03c | The same Bitrix24 deal fails again | An import attempt runs | The open failure row is updated, attempts increment, and another `check.failed` event is written |
| AC-04 | An item with quantity 0 | Import runs | Chain stops at `ItemLines` |
| AC-45 | Required fields are otherwise valid but `bitrix_client_ref` is absent and only `client_reference`, `clientReference` or `client_id` is supplied | `RequiredFields` runs | It rejects the alias-only reference with check name `RequiredFields` |
| AC-46 | The other canonical fields are valid but `stage_name` is absent and only `stageName` or `stage` is supplied | `DealStage` runs | It rejects the alias-only stage with check name `DealStage` |
| AC-47 | An item has a valid `product_name` and quantity but no `unit_price`; only `selling_price` or `price` is supplied | `ItemLines` runs | It rejects the alias-only price with check name `ItemLines` |
| AC-48 | An item has otherwise-valid quantity and price fields, but `product_name` is missing or blank | `ItemLines` runs after its existing quantity and price checks | It rejects with check name `ItemLines` and reason `Each item must have a valid product name, quantity, and unit price.` |
| AC-49 | The alias-only and missing/blank `product_name` inputs above are sent through deal import | `DealImportService` allowlists canonical keys and performs its existing whole-number quantity check | Import results remain unchanged: aliases are not accepted, and missing/blank product names fail as `ItemLines` with the same reason |
| AC-05 | Zentra data indicates the deal has an unpaid balance | Accounting validation runs | The unpaid-balance warning is returned separately, does not block validation, is not persisted, and does not create `check.failed` (see AC-191 for what counts as unpaid) |
| AC-06 | (v3.0: in Invoicing) The preview request has the payment and tax selections | Preview is called | Clients supply no amounts; the server computes them. VAT-inclusive products at 112.00 produce VAT 12.00, net 100.00, withholding 1.00 and amount due 111.00; services produce withholding 2.00 and amount due 110.00; zero-rated 1,000.00 produces VAT 0.00, withholding 10.00 and amount due 990.00; VAT-inclusive government 112.00 produces withholding 6.00 and amount due 106.00, for products and for services |
| AC-07 | Validation done, not approved | Purchasing tries to create a PO | `422`, chain stops at `DealApproved` |
| AC-08 | A deal has a successfully validated review | Approve is called | In one transaction, Accounting becomes `ready` (v6.0), Purchasing does not change, `approved_by` / `approved_at` are set, and `review.approved` is recorded with payload `{deal_review_id, validated_by, approved_by, approved_at, service_only}`; response contains the approved review identifiers and stage statuses |
| AC-09 | A deal with items from two suppliers | Two POs are created | Both POs are linked to the deal; a deal item cannot be repeated on a generated PO, and an existing draft PO does not block it |
| AC-10 | A PO with 10 units | An RR receives 4 units | RR is `partial`, Inventory `partial`, PO `partially_received`; receiving more than the open 6 stops at `Quantity` |
| AC-11 | A serialized item | Same serial recorded twice | Second stops at `SerialUnique` |
| AC-12 | Inventory partially received | Invoicing employee issues an invoice | Allowed only for items covered by an RR or by allocated stock (`ItemsReceived`) |
| AC-13 | An invoice already issued for the deal's items | Issue is called again | Stops at `NotInvoiced` |
| AC-14 | (v3.0) The invoice request has a missing or unsupported VAT type | Issue is called | Stops at `VatType` |
| AC-15 | COD delivery | Confirm without a collected amount | Stops at `CodAmount` |
| AC-16 | An invoice with balance 1,000 | Payment of 1,200 is recorded | Stops at `AmountLimit` |
| AC-17 | Several payments on a deal | The last one clears the balance | Collection `done` and deal `completed` (`closeDeal()`) |
| AC-18 | A user not assigned to Purchasing | Calls a Purchasing action | `403`; the same user can still `GET` the deal |
| AC-19 | A Sales employee | Lists deals | Only deals where they are `sales_owner_user_id`, and every action endpoint returns `403` |
| AC-20 | Any stage action | Completed | A `stage_events` row exists and cannot be updated or deleted |
| AC-21 | A `generated` PO | Someone adds or edits an item on it | `422` `PoLocked`; the PO is unchanged |
| AC-22 | A `generated` PO | `re-PO` is called and the new PO is generated | The new PO has `replaces_po_id`, the old PO becomes `superseded`, and the same items no longer trigger `DuplicatePo` |
| AC-23 | An invoice for a deal whose PO `unit_cost` is 8,000 and selling price is 10,000 | Invoice previews | The invoice uses 10,000; gross profit is 2,000 |
| AC-24 | The seeded lookups | `GET /lookups/payment-terms?kind=supplier` and `kind=client` | Each returns only its own list (8 supplier terms including PREPAID, 6 client terms) |
| AC-25 | A `dept_head` and an `employee` in the same department | `PUT /users/{user}/stage-assignments` with `["purchasing"]` | `200`; the employee can now act on Purchasing and cannot act on Accounting |
| AC-26 | A Sales `employee` who then receives one stage assignment | Lists deals | Now sees every deal, read-only; action endpoints for other stages still return `403` |
| AC-27 | An `employee` | Calls `PUT /users/{user}/stage-assignments` | `403` |
| AC-28 | Inventory is `ready` and the deal requires technical work | Inventory is moved with `technical_required: true` and Technical is later approved and moved | Technical is the active stage after the Inventory move; Invoicing becomes active after the Technical move (team assumption, v6.0) |
| AC-29 | Inventory is `ready` and the deal does not require Technical | Inventory is moved with `technical_required: false` | Technical is `not_required` and Invoicing becomes active (team assumption, v6.0) |
| AC-30 | A deal's Technical stage becomes `in_progress` and later `done` | Stage timestamps are recorded | Duration is derived as `completed_at - started_at` from `deal_stages`; only the target duration remains open and no duration field is stored |
| AC-31 | A user views the Technical details for a deal with a completed unit and the serial source/recording workflow has been confirmed | Technical details are returned | Item data and the completed unit's serial are shown; the spec does not assume the serial is in `item_serials` or define a new field |
| AC-32 | A user is authorized for one deal/stage but not the requested deal/stage | Calls any protected deal/stage endpoint for the unauthorized target | Request is refused with `403`; authorization is checked against the resolved deal and stage |
| AC-33 | A user has `tracking.act` but lacks `tracking.stage.approve` for a stage | Attempts to approve that stage | Request is refused with `403` |
| AC-34 | A stage action or failed CoR check occurs | The database transaction commits and Laravel events are dispatched after commit when applicable | Its `stage_events` row was written synchronously in the same transaction; listeners handle only Bitrix24 write-back and notifications; history remains append-only |
| AC-35 | A listener fails after a stage action is committed | Listener handling/retry runs | The action and history remain committed; failed Bitrix24 write-back is retried |
| AC-36 | A stage assignment is made for `technical` | The assignment is saved | The assigned employee can act on Technical and not on unassigned stages, subject to deal/stage authorization |
| AC-37 | A caller is authorized against a specific deal and its Technical stage and assigns multiple technicians | The proposed technician-assignment endpoint is called | Each technician is recorded against the deal with `assigned_by` and `assigned_at`; per-unit allocation is not inferred, and stage access still requires `stage_assignments` |
| AC-38 | One or more blocking Accounting checks fail | `validate` is called | No `deal_reviews` row or review field is created or changed; the failed check is returned and recorded as `check.failed` |
| AC-39 | A review has validated but is not approved | `validate` is called again | The existing single review row is overwritten with the new `remarks`, and `validated_by` / `validated_at` reflect the latest validation |
| AC-40 | A deal has been approved | `validate` is called | Response is `409`; the approved review is unchanged |
| AC-41 | An Accounting review has never been validated | `approve` is called with no body | Response is `422`; no stage, review approval fields or `review.approved` event is written |
| AC-42 | An Accounting review has already been approved | `approve` is called again with no body | Response is `409`; no fields, stages or history are changed |
| AC-43 | (v3.0: in Invoicing) The client term is absent, or does not fit the payment mode | Preview or issue is called | The call is not stopped by the term; an ID that is not an active client term stops at `PaymentTerms` |
| AC-44 | Don Don validates and approves a deal | Each Accounting action is called separately | Both actions are recorded with `validated_by` and `approved_by`; Sir Kai cannot approve |
| AC-50 | An authenticated user lacks `tracking.stage.approve` for Accounting on a deal | Calls the Accounting return endpoint | `403`; no stage, review or history change |
| AC-51 | The caller is unauthenticated | Calls the Accounting return endpoint | `401`; no stage, review or history change |
| AC-52 | An authorized Accounting approver calls return with missing or invalid `reason` | The request has no `reason`, is not a string, or exceeds 1000 characters | `422`; no stage, review or history change |
| AC-53 | Accounting is `in_progress` and a deal review row exists | An authorized return is called with valid reason | One transaction sets Accounting `returned`, sets `return_reason`, clears `validated_by` / `validated_at`, writes `review.returned` with `{ "reason", "deal_review_id" }`, and returns `200` with the exact returned response fields |
| AC-54 | Accounting is `in_progress` and no deal review row exists | An authorized return is called | Accounting becomes `returned`; no review row is created; `review.returned` payload has `deal_review_id = null` |
| AC-55 | Accounting is `ready` or `done` after approval | An authorized return is called | `409`; no stage, review, Purchasing or history change |
| AC-56 | Accounting is already `returned` | An authorized return is called again | `409`; no stage, review, Purchasing or history change |
| AC-57 | Accounting is returned and the deal's Purchasing stage is unchanged | Return succeeds | Purchasing status and fields remain unchanged |
| AC-58 | A successful Accounting return commits | After-commit dispatch runs | `TrackingActionCompleted` is dispatched once with Accounting stage, actor and `review.returned` payload; no dispatch before commit |
| AC-59 | Accounting is returned | `validate` is called successfully | Accounting becomes `in_progress`, the review is created or overwritten, validation fields are set, `return_reason` is cleared, and validation succeeds |
| AC-60 | Accounting is returned | `validate` has a blocking failure | Accounting remains `returned`; no review row or review field is created or changed |
| AC-61 | Accounting is returned after validation data was cleared | `approve` is called before re-validation | `422`; no stage or approval fields change and no `review.approved` event is written |
| AC-62 | The timeline for a returned and revalidated deal is requested | `GET /deals/{deal}/timeline` runs | `review.returned` is included in order with payload containing `reason` and nullable `deal_review_id`; of the other event types only `review.held` carries `reason` (v3.0) |
| AC-63 | An authorized Accounting return succeeds with `reason` containing 1000 characters | The request is returned | `200`; reason is preserved and the 1000-character maximum is accepted |
| AC-64 | A user is authorized for Accounting on another deal but not the target deal | Calls the target's Accounting return | `403`; no target changes |
| AC-65 | An unauthorized user has `tracking.act` but lacks `tracking.stage.approve` | Calls return or approve | Return/approve is refused with `403` for permission; on a returned stage, approve with permission but without re-validation is `422` |
| AC-66 | A deal has no approved Accounting review or `approved_at` is null | Purchasing creates a PO | `422` `DealApproved`, `check.failed` is recorded against Purchasing, and no PO is created |
| AC-67 | A deal is approved and valid Purchasing data is submitted | Create is called | `201`, the PO is `draft`, product descriptions are copied to PO items, `po.drafted` is recorded, and Purchasing remains unchanged |
| AC-68 | An approved deal receives a create request with no items | Create is called | `422` `HasItems`, `check.failed` is recorded, and no PO is created |
| AC-69 | An approved deal receives wrong item quantities or an item belonging to another deal | Create is called | `422` `ItemQuantity`, `check.failed` is recorded, and no PO is created |
| AC-70 | An otherwise valid deal-create request has `source_type = restock`, or the superseded value `reserved` | Create is called | `422` `SourceType`, `check.failed` is recorded and no PO is created; restocking without a deal uses the separately authorized restock endpoint |
| AC-71 | An approved deal creates a customer-order PO without `supplier_id` | Create is called | `422` `Supplier`, `check.failed` is recorded, and no PO is created |
| AC-72 | A create request omits `unit_cost` or supplies zero | Create is called | `422` `ItemPrice`, `check.failed` is recorded, and no PO is created |
| AC-73 | A deal item is already on a generated PO, or is repeated in a create request | Another create or duplicate create is attempted | `422` `DuplicatePo`; a draft PO containing the item does not block creating or generating a later draft |
| AC-74 | A valid draft PO is previewed and generated, covering every deal item | Preview and generate run | Preview returns exact totals and two-decimal money strings; generate returns `200` with the preview shape plus stages, sets Purchasing `ready`, leaves Inventory `not_started` (v6.0), and records `po.generated` in the timeline |
| AC-75 | A deal has items split across two POs | The first PO is generated, then the second PO is generated | First generate leaves Purchasing `partial`; second generate sets Purchasing `ready`; Inventory stays `not_started` (v6.0) |
| AC-76 | A PO is already `generated` | Generate is called again | `422` `PoLocked`; PO, stage statuses and history make no change |
| AC-77 | A caller is unauthenticated or lacks Purchasing assignment | Create or generate is called | Unauthenticated requests return `401`; authorized authentication without Purchasing assignment returns `403` on create and generate; create after Purchasing is `ready` or `done` returns `403` |
| AC-78 | A manager cancels a card at any stage | Cancel is called | The deal/card is cancelled; an un-invoiced stock allocation is released; a PO is cancelled only if it exists and stock has not been received |
| AC-79 | A JO card is imported | It follows the deal process | It moves through Accounting, Purchasing, optional Technical, Invoicing, Delivery and Collection; Purchasing processes it after Accounting |
| AC-80 | A Lead, Deal or JO card is viewed | Card details are shown | The card clearly identifies its type and Purchasing status/remarks are visible |
| AC-81 | Don Don validates and approves Accounting | Validation and approval are submitted | Validation records payment status and GP where applicable in `remarks`; approval is recorded separately |
| AC-82 | A returned deal is corrected | A credentialed user edits or adjusts it | The deal is not invalidated and the correction is appended as history; it normally returns to Don Don |
| AC-83 | Stock is restocked without a deal | A manager approves a restock | The restock PO is tagged Open Stock and employees are notified when stock is available |
| AC-84 | Available stock is allocated to another deal | An employee checks before ordering | It is not used for a new order; the employee sees the allocation status |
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
| AC-97 | An active generated or partially received PO is looked up | `GET /purchase-orders/lookup/{po_number}` is called with Inventory-stage `tracking.act` | `200` returns the PO and open-item quantities in the v4.0 lookup shape, with unit costs and `active_report`, and writes no history |
| AC-98 | A received PO is looked up while Inventory is not `in_progress` or `partial` | Lookup is called by a user authorized for the deal's Inventory stage | `200` succeeds and returns `quantity_open = 0`; the lookup stage-status guard does not apply |
| AC-99 | An unknown PO number is looked up or submitted for receiving | Route-level lookup or receiving authorization is checked | Unknown receiving/lookup `PoExists` returns `422`; route-level `tracking.act` is used and no `stage_events` history is written |
| AC-100 | A known draft PO is submitted for lookup or receiving | Lookup or receiving runs | Lookup returns `422 PoExists`; receiving runs `PoExists`, writes `check.failed` on Inventory, and creates no receiving data |
| AC-101 | A known superseded or cancelled PO is submitted for lookup or receiving | Lookup or receiving runs | Lookup and receiving return `422 PoOpen`; receiving writes `check.failed` on Inventory and creates no receiving data |
| AC-102 | Receiving request quantity is missing or non-integer | Laravel structural validation runs | `422` uses Laravel's default response; no CoR check and no history are written |
| AC-103 | Receiving quantity is zero, negative, above open quantity, or repeats a `po_item_id` | CoR runs | `422 Quantity`, `check.failed` is written for the known PO, and no receiving or state data changes |
| AC-104 | An item does not belong to the resolved PO | CoR runs | `422 ItemOnPo`, `check.failed` is written for the known PO, and no receiving data or state changes |
| AC-105 | Serial is repeated in the request or exists in `item_serials`, or serial count exceeds quantity | CoR runs | `422 SerialUnique`, `check.failed` is written for the known PO, and no receiving or state data changes |
| AC-106 | A partial receipt leaves open PO quantity | Receiving succeeds | RR is `partial`, PO is `partially_received`, Inventory remains `partial`, `completed_at` stays null, and `rr.generated` dispatches `TrackingActionCompleted` |
| AC-107 | A receipt completes the final active PO for a deal | Receiving succeeds | RR is `posted`, PO is `received`, Inventory becomes `ready` (v6.0) with `completed_at` still `null`, `rr.generated` is written and only `TrackingActionCompleted` is dispatched after commit |
| AC-108 | Receiving completes an inventory PO but other active POs remain open | Receiving succeeds | Inventory remains `partial`, `completed_at` stays null, and Technical/Invoicing do not change |
| AC-109 | Inventory is completed | After-commit events dispatch | `TrackingActionCompleted` is dispatched for `rr.generated` and `DealStageCompleted` is dispatched for Inventory |
| AC-110 | Inventory receiving fails for a known PO at a CoR check | A known-PO check failure rejects it | The synchronous `check.failed` is written on Inventory; no RR, RR item, serial, PO change, or stage change occurs |
| AC-111 | Receiving response is built | A successful receipt commits | The top level and `items[]` contain exactly the v4.0 RR action fields |
| AC-112 | A successful receipt has a nullable DR number | Receiving completes | `dr_number` is preserved as submitted or `null`; no DR-required check is inferred |
| AC-113 | Serial count is lower than quantity | Receiving succeeds | No serial-count completeness failure is imposed; serial count above quantity fails `SerialUnique` |
| AC-114 | Any active PO status is tested for Purchasing duplicate or coverage logic | Duplicate or coverage runs | `generated`, `partially_received`, and `received` claim items like a generated PO; draft, superseded, and cancelled POs do not |
| AC-115 | Known PO lookup lacks Inventory-stage `tracking.act` | Lookup is called | `403`; no history or receiving data is written |
| AC-116 | Known PO receiving lacks Inventory-stage `tracking.act` or the stage guard fails | Receiving is called | `403`; no check.failed history or receiving/PO/stage changes are written |
| AC-117 | PO status enum migration runs on MySQL or SQLite | Migration and rollback are tested | Existing statuses plus `partially_received`, `received`, and `cancelled` work on both engines without data loss |
| AC-118 | PO cancellation is requested | The request is considered | PO cancellation uses the existing v1.11 cancellation contract and is not implemented as receiving behavior. Restock receiving is in AC-222 (v4.0) |
| AC-119 | A supplying Bitrix24 module is due | The registry sync runs | `crm.stagehistory.list` is called with `entityTypeId=2`, `filter[STAGE_ID]=WON`, `filter[>=CREATED_TIME]=...`, and no page-size parameter; top-level `next` values paginate with `start=<next>`, and absence of `next` ends the last page |
| AC-120 | Stage history returns a won deal older than `BITRIX24_IMPORT_FROM` or before the overlap/cutoff window | The sync filters results | The deal is not read, saved or imported |
| AC-121 | A discovered won deal no longer has Sale Process stage `"Deal won"` | The sync and the record import run | Import succeeds based on stage-history discovery and Lead CRM data; current stage is not required |
| AC-122 | The same won deal appears in an overlapping sync or duplicate stage-history page | The sync and the record import run | One record exists; a `bitrix_deal_id` that already has a deal is silently skipped; no failure, stage event, or second deal is created |
| AC-123 | A fake HTTP deal response contains `ID`, `TITLE`, `COMPANY_ID`, and `CONTACT_ID`, and product rows contain `PRODUCT_NAME`, `QUANTITY`, and `PRICE` | The reader maps a made-up deal | The record and the canonical payload match the mapped values; `COMPANY_ID` wins over `CONTACT_ID`; selected-reference truth sets `client_exists` |
| AC-124 | A fake HTTP deal has no `COMPANY_ID` but has `CONTACT_ID` | The reader maps it | `CONTACT_ID` becomes `bitrix_client_ref` and `client_exists = true` |
| AC-125 | A fake HTTP deal has neither `COMPANY_ID` nor `CONTACT_ID` | The reader maps it | `bitrix_client_ref` is unset/blank and `client_exists = false`; `RequiredFields` or `ClientRecord` fails without creating a deal |
| AC-126 | Product data contains a zero `PRICE` and the deal total is above zero | Lead CRM import runs | The free/bundle item is accepted and no rejection is based only on the zero price |
| AC-127 | Product data contains only zero or negative prices | Lead CRM import runs | `ItemLines` rejects and no deal or stages are created |
| AC-128 | Manual retry is requested for an open import failure | `DealSource` refreshes the registry record through the fake reader | The retry uses the latest deal and product data, with normal failure-update/retry behavior and no write-back |
| AC-129 | A sync or manual retry runs | The database, logs and API are inspected | The Bitrix24 URL is encrypted on the module; it is absent from source, logs and API responses |
| AC-130 | The public repository test suite is inspected | HTTP tests run | Tests use fake HTTP responses and made-up companies, deals, contacts, titles and products; no real webhook URL or client data appears |
| AC-131 | A sync or manual retry is asked to perform write-back | The action is considered | No outbound CRM change is made; this slice records no `bitrix.write_back` event for inbound import |
| AC-132 | One history page, deal or product-row read fails, or the module rejects a new deal | The next sync runs | It starts from the same point as before, so no won deal is skipped |
| AC-133 | `BITRIX24_IMPORT_FROM` includes `+08:00` and Bitrix24 returns `CREATED_TIME` with `+03:00` | The sync compares the timestamps | Both timestamps are parsed as offsets and compared as instants; no offset or wall-clock comparison causes an on-time won deal to be skipped |
| AC-134 | A deal has POs in mixed statuses, including draft | `GET /deals/{deal}/purchase-orders` is called by a user with deal-view authorization | `200 {"data":[...]}` includes every PO status, including draft, and orders entries by ascending `po_id` |
| AC-135 | A deal has no POs | The deal purchase-order list endpoint is called | `200 {"data":[]}` |
| AC-136 | PO previews are collected for the deal list | A list response is built | Every entry exactly matches the PO preview shape defined in Stage 3 (v2.0), including its item fields; money values are two-decimal strings |
| AC-137 | The deal purchase-order list endpoint is requested | Authentication or deal-view authorization is checked | Unauthenticated requests return `401`; authenticated requests without `tracking.view` against the deal return `403`; an unknown deal route resolves to `404` |
| AC-138 | The deal purchase-order list endpoint is requested successfully | The read completes | No PO or deal stage/status changes, no `stage_events` row is written, and no Laravel event is dispatched |
| AC-139 | A receipt has succeeded on a deal | `GET /deals/{deal}/timeline` is called by a user with deal-view authorization | The timeline includes the `rr.generated` event with `stage` `inventory`, the receiving user's `user_id`, and `occurred_at`; it carries no `reason` or `deal_review_id` field |
| AC-140 | A deal has Purchasing and Inventory events, including `po.drafted`, `po.generated`, and `rr.generated` | The timeline is requested | The events are returned in chronological order (creation time, then `event_id`), and only `review.returned` and `review.held` carry a `reason` field |
| AC-141 | Inventory is `done` and the deal is not routed | `inventory/route` is called with `technical_required: true` | `200`; Technical is `in_progress` with `started_at`; Invoicing stays `not_started`; one `technical.routed` event is written |
| AC-142 | Inventory is `done` and the deal is not routed | `inventory/route` is called with `technical_required: false` | `200`; Technical is `not_required` with null timestamps; Invoicing is `in_progress` with `started_at`; one `technical.routed` event is written |
| AC-143 | Inventory is not `done` | `inventory/route` is called | `422`; no stage or history change |
| AC-144 | The deal is already routed | `inventory/route` is called again with either value | `409`; no stage or history change |
| AC-145 | A caller is unauthenticated, lacks `tracking.act` for Inventory, or omits a boolean `technical_required` | `inventory/route` is called | `401`, `403` and `422` respectively; no change |
| AC-146 | Technical is `in_progress` | A user with `tracking.stage.approve` for Technical approves it | `200`; Technical is `ready` with `completed_at` `null`; Invoicing does not change; `technical.approved` is written; only `TrackingActionCompleted` is dispatched after commit (v6.0) |
| AC-147 | Technical is `ready`, `done`, `not_started` or `not_required` | `technical/approve` is called | `409` for `ready` and `done`, `403` otherwise; no change |
| AC-148 | A caller is unauthenticated or lacks `tracking.stage.approve` for Technical | `technical/approve` is called | `401` or `403`; no change |
| AC-149 | A deal with items is viewed before, during and after Technical | `GET /deals/{deal}/technical` is called by a user with deal-view authorization | `200` with the Stage 5 shape; `duration_seconds` is null until Technical is `done`; nothing changes |
| AC-150 | The `not_required` migration runs on a database with existing deal stages | Migrations complete on MySQL and SQLite | `not_required` can be stored and existing rows are unchanged |
| AC-151 | An approved deal has Inventory `done` and Invoicing `in_progress` | Preview is called by an Invoicing employee | `200` with the Stage 6 shape; no invoice row, stage change, history row or event |
| AC-152 | The selections are VAT-inclusive and generated POs exist | Preview is called | `gross`, `vat_amount`, `withholding_amount` and `total` are computed from the deal items and the selections; `net` is `gross` minus VAT; `gross_profit` is `gross` minus PO cost, excluding draft, superseded and cancelled POs |
| AC-153 | All checks pass | Issue is called with a new `invoice_number` and a valid `si_date` | `201`; one `issued` row; Invoicing `ready`; Delivery unchanged (v6.0); `invoice.issued` written; only `TrackingActionCompleted` dispatched |
| AC-154 | The review is missing or not approved | Issue is called | `422` `DealApproved`; `check.failed` written; no invoice or stage change |
| AC-155 | Inventory is not `done` | Issue is called | `422` `ItemsReceived`; `check.failed` written; no invoice or stage change |
| AC-156 | The deal already has an invoice | Issue is called again | `422` `NotInvoiced`; no second row or stage change |
| AC-157 | (v3.0: restated) A deal item quantity or price changed after approval | Preview or issue is called | The amounts are computed from the current items; approval holds no amounts to compare with |
| AC-158 | `invoice_number` or `si_date` is missing or invalid, or the number is already used | Issue is called | Laravel `422`; nothing written |
| AC-159 | The caller is unauthenticated, lacks Invoicing access, or the stage is not active and no invoice exists | Preview or issue is called | `401`, `403` or `403` respectively; nothing written |
| AC-160 | A check fails | Preview is called | `422`; no invoice, stage change, history row or event |
| AC-161 | The deal's Delivery stage is `in_progress` and the deal has an invoice | Schedule is called with a valid `schedule_date`, `slot`, `address` and `personnel` | `201`; one `scheduled` delivery linked to the deal and its invoice; Delivery stays `in_progress`; `delivery.scheduled` written; `TrackingActionCompleted` dispatched after commit |
| AC-162 | `schedule_date`, `slot`, `address` or `personnel` is missing or invalid | Schedule is called | Laravel's default `422`; no delivery, stage change, history row or event |
| AC-163 | The deal already has a delivery | Schedule is called again | `422` `NotScheduled`; `check.failed` written; no second delivery |
| AC-164 | The caller is unauthenticated, lacks Delivery access for the deal, or the Delivery stage is not `in_progress` | Schedule or confirm is called | `401` or `403`; nothing is written. The one exception is a second schedule request on an active Delivery stage (AC-163) |
| AC-165 | A scheduled delivery on a deal whose payment mode is not COD | Confirm is called with no body | `200`; delivery `delivered` with `delivered_at` set; `cod_collected_amount` is `null`; Delivery `ready` with `completed_at` `null`; Collection unchanged (v6.0); `delivery.confirmed` written; only `TrackingActionCompleted` dispatched after commit |
| AC-166 | A scheduled delivery on a COD deal | Confirm is called with `cod_collected_amount` (zero is accepted) | `200`; the amount is stored as sent and appears in the `delivery.confirmed` payload |
| AC-167 | A scheduled delivery on a COD deal | Confirm is called without `cod_collected_amount` | `422` `CodAmount`; `check.failed` written; the delivery stays `scheduled`; no stage change or event (see AC-15) |
| AC-168 | `cod_collected_amount` is negative, not numeric or has more than two decimals | Confirm is called | Laravel's default `422`; nothing is written |
| AC-169 | The delivery is already confirmed and Delivery is `ready` or `done` | Confirm is called again | `403`; nothing changes |
| AC-170 | A scheduled delivery on a non-COD deal | Confirm is called with `cod_collected_amount` | `200`; the amount is ignored and stored as `null` |
| AC-171 | Brand code `KIN`, category code `RAM`, and no product for that pair | Two products are created, one after the other | `201` with `item_code` `KINRAM-0001`, then `KINRAM-0002`; both have `quantity_on_hand = 0` |
| AC-172 | The highest code for a pair is `KINRAM-0007` and lower numbers are missing | A product is created for that pair, then one for another pair | `KINRAM-0008` (gaps are not filled); the other pair starts at its own `0001` |
| AC-173 | Two brands whose names start with the same three letters have different codes in `brands` | A product is created for each | Each item code uses the code from the table, not the letters of the name |
| AC-174 | The highest bundle code for brand `BDL` and category `ACC` is `BDLACC-B003` | A product is created with `is_bundle = true` | `item_code` is `BDLACC-B004`; the number for non-bundle items of the pair does not change |
| AC-175 | A similar product already exists (Open Item 54) | A product is created | `201`; the product is created and `warnings` contains a similar-product warning |
| AC-176 | A create or edit request contains `item_code` or `quantity_on_hand` | Product create or edit is called | The sent values are never stored; the code stays server-generated and the stock unchanged |
| AC-177 | No suppliers exist | Two suppliers are created, one after the other, the second sending its own `supplier_code` | `SU00000001`, then `SU00000002`; the sent code is never stored |
| AC-178 | A user with no Purchasing assignment, and a Sales employee with no stage assignment | Product or supplier create is called; the Sales employee calls a product or supplier list | `403` for each; unauthenticated requests return `401`; nothing is created |
| AC-179 | An approved deal, and a valid create request without `salesperson_name` or without `deal_remark` | Create is called | Laravel's default `422`; no PO and no history row |
| AC-180 | A supplier with default term 30 DAYS PDC and `default_ewt = true` | A customer-order PO is created without `payment_term_id` and `ewt` | `201`; the PO has both supplier defaults, `encoded_by` is the caller, and `source_type` is `customer_order` |
| AC-181 | The same supplier | A PO is created with term PREPAID and `ewt = false` | The PO keeps the sent values; the supplier's defaults do not change |
| AC-182 | A draft customer-order PO | `PATCH /purchase-orders/{po}` sends a new supplier term and `ewt` | `200` with the new values; the supplier's defaults do not change; `po.terms_updated` is recorded with the old and new values |
| AC-183 | A PO that is not `draft` | `PATCH /purchase-orders/{po}` is called | `422` `PoLocked`; nothing changes and no history row is written |
| AC-184 | A draft PO | `PATCH /purchase-orders/{po}` sends a client term, or neither field | Laravel's default `422`; nothing changes |
| AC-185 | An existing PO, and its supplier's default term and EWT are changed afterwards | The PO is previewed | The PO still has its own term and EWT |
| AC-186 | Manager approval is given and no deal is involved | A restock PO is created | `201`; `source_type` is `restock`, it is tagged Open Stock, and `deal_id`, `salesperson_name`, `deal_remark` and `items[].deal_item_id` are `null`; no `stage_events` row is written |
| AC-187 | No manager approval | A restock PO is requested | `403`; no PO is created |
| AC-188 | A restock request without `supplier_id`, `items[]`, `product_id`, `quantity_ordered` or `unit_cost` | Restock create is called | `422`; no PO is created |
| AC-189 | A PO item with `quantity_ordered` 3 and `unit_cost` 1,250.50 | The PO is created | The item `total` is `3751.50` and `quantity_received` is `0`; a `total` in the request is not used |
| AC-190 | Migrations run on a database that has v1.19 POs, PO items and RRs | The v2.0 migrations finish on MySQL and SQLite | No PO, PO item or RR is lost; `quantity_received` matches the existing RR items; no PO has `source_type` `reserved` |
| AC-191 | The client has another deal with an issued invoice and Collection not `done` | `unpaid-deals` and then `validate` are called | The other deal is listed with `deal_number`, `invoice_number`, `si_date` and `total`; `validate` is `200` with the `UnpaidBalance` warning and writes no `check.failed` |
| AC-192 | The client's other deals have no invoice, are `completed` or `cancelled`, have Collection `done`, or belong to another client | `unpaid-deals` and then `validate` are called | The list is empty and there is no warning; the deal itself is never listed |
| AC-193 | A caller is unauthenticated, or lacks `tracking.act` for the deal's Accounting stage | `unpaid-deals` is called | `401` or `403` |
| AC-194 | Accounting is `in_progress`, with or without a review | Hold is called with a reason | `200` with the review; the hold fields are set, any validation is kept, the stage stays `in_progress`, one `review.held` is written and `TrackingActionCompleted` is dispatched after commit |
| AC-195 | A deal is on hold | `validate`, `approve`, `return` or `hold` is called | `409`; nothing changes |
| AC-196 | A validated deal is on hold | Release is called, then `approve` | Release is `200`, clears the hold fields and writes one `review.released`; approval then succeeds without validating again |
| AC-197 | A deal is not on hold | Release is called | `409`; nothing changes |
| AC-198 | Accounting is `returned`, `ready` or `done`, or the reason is missing, not a string or over 1000 characters | Hold is called | `409` for the stage, `422` for the reason; nothing changes |
| AC-199 | A caller is unauthenticated, or lacks `tracking.stage.approve` for the deal's Accounting stage | Hold or release is called | `401` or `403`; nothing changes |
| AC-200 | A validated deal that has only services | Approve is called with `service_only: true`, then Accounting is moved | Approve leaves every other stage unchanged and stores `service_only` `true`; the move makes Purchasing, Inventory and Technical `not_required` with null timestamps and Invoicing `in_progress` with `started_at` (v6.0) |
| AC-201 | A service-only deal approved straight to Invoicing | Preview and issue are called | `ItemsReceived` passes, the invoice is issued and Delivery starts |
| AC-202 | A validated deal | Approve is called with no body, or with `service_only: false`, then Accounting is moved | Purchasing is `in_progress` after the move; Inventory, Technical and Invoicing do not change |
| AC-203 | A validated deal | Approve is called with a `service_only` that is not a boolean | `422`; nothing changes |
| AC-204 | Any one selection is missing or wrong | Issue is called | `422` with `PaymentMode`, `PaymentTerms`, `VatType` or `Withholding2307`; `check.failed` is written on `invoice`; no invoice is created |
| AC-205 | The VAT type is `exempt`, or the sale is zero-rated government | Preview is called | `422` `Withholding2307` or `422` `Government` |
| AC-206 | An invoice is issued with valid selections | The deal is read | `sales_invoices` stores the selections and amounts; `GET /deals/{deal}` returns `sales_invoice` without `gross_profit` |
| AC-207 | The iFixz sample gross amounts in Stage 6 | The totals are calculated | VAT, withholding and amount due match the samples to the centavo |
| AC-208 | The v3.0 migration runs on a database with invoiced and not yet invoiced reviews | It finishes on MySQL and SQLite | No review or invoice is lost; the invoice has the review's selections; a review without an invoice keeps them as text in `remarks` |
| AC-209 | Delivery is scheduled for a deal whose invoice payment mode is `COD` | Confirm is called without `cod_collected_amount` | `422` `CodAmount`; the mode is read from the invoice |
| AC-210 | A generated PO | An RR is created with `post: false` | `201`; the RR is `active` with no `posted_at`; PO, stage, stock and `quantity_received` do not change; `rr.started` is written |
| AC-211 | A PO with an `active` RR | Another RR is created for it, with `post` `true` or `false` | `422` `NoActiveReport`; `check.failed` is written; nothing else changes |
| AC-212 | An `active` RR | It is edited with other quantities, costs, numbers and serials, keeping one of its own serials | `200`; the contents are replaced; removed serials can be used again; no history row is written |
| AC-213 | An `active` RR | It is posted | `200`; the result is the same as creating it with `post: true`: PO, stage, stock and `rr.generated` |
| AC-214 | A `partial` or `posted` RR | It is edited or posted | `422` `ReportActive`; nothing changes and no history row is written |
| AC-215 | A PO for 10 units of a product with stock 0 | 4 units and then 6 units are received | Stock is 4 and then 10; the first RR is `partial` and stays `partial`; the second is `posted` |
| AC-216 | An item is received with the PO's cost, or without `unit_cost` | The RR is posted | The RR item has the PO's cost and the right `total`; `warnings` is empty |
| AC-217 | An item is received with a cost that differs from the PO | The RR is posted | The RR succeeds with a `cost_mismatch` warning; `rr.cost_mismatch` is written on Purchasing with both costs and is in the timeline; the PO cost does not change |
| AC-218 | An RR request has a zero, negative or three-decimal `unit_cost`, or a total that is too large | Create is called | Laravel's default `422`; nothing is written |
| AC-219 | A deal with received items and a scheduled delivery | The delivery is confirmed | Stock drops by the units received for that deal, and other stock does not change |
| AC-220 | Stock received for an undelivered deal, and stock received by restock | The product list is read | `quantity_on_hand` counts both; `quantity_available` counts only the restock units |
| AC-221 | A draft restock PO | A manager, and then an employee with only a Purchasing assignment, generates it | The manager gets `200`, status `generated` and `stages: null`; the employee gets `403`; no history is written; generating again returns `422` `PoLocked` |
| AC-222 | A generated restock PO | An employee assigned to Inventory looks it up and receives it with serials | `200` and `201`; the PO is `received`, stock is added, serials have no deal, `stages` is `null`, and no history is written; an employee without the assignment gets `403` |
| AC-223 | A deal with an `active` and a final RR | `GET /deals/{deal}/receiving-reports` is called | `200` with both in the RR shape, oldest first; `403` for a user who can't view the deal |
| AC-224 | A product with serials in stock, delivered, and on an `active` RR | `GET /products/{product}/units` is called | One row per serial that is not on an `active` RR, with status `in_stock` or `delivered` |
| AC-225 | A database with RRs made before v4.0 | The v4.0 migration runs on MySQL and SQLite, and is rolled back | No RR, item or serial is lost; `complete` becomes `posted`; costs are copied; stock is filled for undelivered deals only |
| AC-226 | A won Bitrix24 deal with a company, contact and responsible person | The registry sync and `order-tracking:import-records` run | One record and one deal exist; the deal has the client name, contact, phone, email, address and sales agent |
| AC-227 | A CSV with one complete won deal and one deal in another stage is imported into a supplying module | `order-tracking:import-records` runs twice | Only the won deal becomes a deal, once; the other creates no import failure |
| AC-228 | A won record fails a Lead CRM check | `order-tracking:import-records` runs twice, then the record is corrected and it runs again | One failure with one attempt after the first two runs; then the deal exists and the failure is `resolved` |
| AC-229 | A deal was created from a record | The record's client name and items change | The deal, its items and its client details stay the same |
| AC-230 | Records in a module that is inactive, does not supply deals, or are archived | `order-tracking:import-records` runs | No deal and no import failure is created |
| AC-231 | A record's title is longer than 100 characters | `order-tracking:import-records` runs | An import failure `RequiredFields` is stored and the other records are still imported |
| AC-232 | Deal items whose name was used on an earlier PO, equals one product, equals two products, or equals none | `GET /deals/{deal}` is called | The first two have `suggested_product`; the last two have `null` |
| AC-233 | Deals of two clients | `GET /deals?q=<part of a client name>` is called | Only that client's deals the user may see are returned, with `client_name` |
| AC-234 | A deal imported before v5.0 without client details, and its record has them | `order-tracking:import-records` runs twice, with the record changed in between | The details are filled by the first run and unchanged by the second |
| AC-235 | Accounting is `in_progress`, approved (`ready`), and the caller can act on Accounting | `stages/accounting/move` is called before and after approval | Before: `422` `StageReady` with the Accounting reason, one `check.failed` on `accounting`, no stage change. After: `200`; Accounting `done` with `completed_at`; Purchasing `in_progress` with `started_at`; one `stage.moved` with `{stage, next_stage}`; `TrackingActionCompleted` and `DealStageCompleted` dispatched after commit |
| AC-236 | A service-only approval left Accounting `ready` | Accounting is moved | Purchasing, Inventory and Technical `not_required` with null timestamps; Invoicing `in_progress`; `next_stage` is `invoice` |
| AC-237 | Purchasing is `partial`, then `ready` | `stages/purchasing/move` is called each time | `partial`: `422` `StageReady`; `ready`: `200`, Purchasing `done`, Inventory `in_progress` |
| AC-238 | Inventory is `ready` | `stages/inventory/move` is called without `technical_required`, then with `true` on one deal and `false` on another | Without it: Laravel `422`, nothing written. `true`: Inventory `done`, Technical `in_progress`, Invoicing unchanged. `false`: Technical `not_required` with null timestamps, Invoicing `in_progress`; the `stage.moved` payload has `technical_required` |
| AC-239 | Technical, Invoicing and Delivery are each `ready` on a deal | Each is moved in turn | Technical moves to Invoicing, Invoicing to Delivery, Delivery to Collection; each moved stage is `done` with `completed_at`; Technical `duration_seconds` is set after its move |
| AC-240 | A stage that is `in_progress`, `partial` or `returned` | It is moved | `422` `StageReady` with that stage's reason; `check.failed` written on that stage; no stage change |
| AC-241 | A stage that is `done` or `not_required`, or a deal that is not `active` | It is moved | `409`; nothing written |
| AC-242 | `{stage}` is `lead_crm`, `collection` or unknown | The move is called | `404`; nothing written |
| AC-243 | An unauthenticated caller; an employee assigned only to another stage; a Sales employee | The move is called on a `ready` stage | `401` or `403`; nothing written. An employee assigned to that stage, a `dept_head` and a `super_admin` may move it |
| AC-244 | Approve, generate, receiving, Technical approve, issue and confirm each finish their stage | Each action succeeds | Its stage is `ready`; the next stage is unchanged; `DealStageCompleted` is not dispatched |
| AC-245 | A `ready` stage | Its work action is called again (create a PO, receive, approve, issue, confirm) | Refused as before for a finished stage (`403` stage guard, or `409` for approvals); nothing changes |
| AC-246 | The `deal_stages.status` migration | It runs and rolls back on MySQL and SQLite | Existing rows keep their status; rollback is refused while a `ready` row exists |
| AC-247 | The timeline of a moved deal | `GET /deals/{deal}/timeline` is called | `stage.moved` events are returned with the standard fields |
| AC-248 | All invoice checks pass | Issue is called with `document_type: si` (or none) and an invoice number | `201`; `document_type` `si`; one DR is created with the next `DR-` number and linked to the invoice; `dr_number` is in the response and in `GET /deals/{deal}` |
| AC-249 | All invoice checks pass | Issue is called with `document_type: wr` and no invoice number | `201`; `invoice_number` is the next `WR1-` number; `dr_number` is `null`; no DR exists. With an `invoice_number` it is Laravel `422` and nothing is written |
| AC-250 | Earlier DRs and WRs exist, including a gap in the numbers | Two more documents of each type are issued | Each new number is the highest used plus one, zero-padded; no number is reused |
| AC-251 | `document_type` is not `si` or `wr` | Issue is called | Laravel `422`; nothing is written |
| AC-252 | A deal with an SI, received serials and a PO line with an item code | `documents/sales-invoice` and `documents/delivery-receipt` are called | `200` with the Stage 6 document shapes; items numbered from 1 with item code and serials; the SI has prices and totals; the DR has no prices and `totals` `null`; both carry the same `sale_remark` |
| AC-253 | A deal with a WR | `documents/warranty-receipt` is called | `200`; `grand_total` is net of VAT, `less_vat` is the VAT and `payable` is gross |
| AC-254 | A VAT-inclusive SI and a zero-rated SI | `documents/sales-invoice` is called | VAT-inclusive: `vatable_sales` = net, `zero_rated_sales` `0.00`, remark `... VAT INC - <TERMS>`. Zero-rated: `vatable_sales` `0.00`, `zero_rated_sales` = gross, remark `... ZERO RATED - <TERMS>` |
| AC-255 | No invoice; a WR deal asked for an SI or DR; an SI deal asked for a WR; an unknown type | The documents endpoint is called | `404` |
| AC-256 | An unauthenticated caller; a user who cannot view the deal | The documents endpoint is called | `401` or `403`; a Sales employee can read the documents of their own deal |
| AC-257 | The v6.0 invoice migration | It runs and rolls back on MySQL and SQLite | Existing invoices become `si` and keep their data; rollback is refused while a `wr` row exists |

Manual import and read-contract verification for this slice:
- [ ] Synthetic JSON deals import through `POST /deals` and business-invalid values create `import_failures` with `422` responses.
- [ ] Deal list/detail/timeline, lookup, and my-stage endpoints enforce deal visibility and return the documented JSON shapes.
- [ ] The registry sync uses the module's interval, top-level `next` pagination with `start=<next>`, a 5-minute overlap, `entityTypeId=2`, `filter[STAGE_ID]=WON`, `filter[>=CREATED_TIME]=...`, and `BITRIX24_IMPORT_FROM`; no page-size parameter is sent.
- [ ] `BITRIX24_IMPORT_FROM` includes a timezone offset, and cutoff/timestamp comparisons use instant/offset semantics.
- [ ] The sync start point moves only after every history page and deal/product read succeeds.
- [ ] Fake HTTP tests cover `crm.stagehistory.list`, `crm.deal.list`, and `crm.deal.productrows.get` with made-up data and no real secret.
- [ ] Duplicate sync discoveries are silent; explicit/manual duplicates retain `DuplicateDeal` failure behavior.
- [ ] Free/bundle zero unit prices are accepted only with a positive deal total.

### Existing Test Suites to extend
- `tests/Feature/IAM/UserAuthorizationTest.php` (new `tracking.*` actions)
- `tests/Feature/IAM/TrackingScopeTest.php` (specific Technical stage/deal authorization)

### New Test Suites (proposed)
- `tests/Feature/OrderTracking/DealImportTest.php`
- `tests/Feature/OrderTracking/AccountingStageTest.php`
- `tests/Feature/OrderTracking/ProductCatalogTest.php` (v2.0)
- `tests/Feature/OrderTracking/SupplierTest.php` (v2.0)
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
| 6 | What counts as an unpaid deal, and which Bitrix24 field shows it | **Team default (v3.0), Zentra data only:** another deal of the same client with an issued invoice and Collection not `done`. Until Collection is built, every invoiced deal counts. The Bitrix24 field and the old system's unpaid report are not used yet | iFixz |
| 7 | **Resolved:** returned deals | The deal is not invalidated and is edited or adjusted by someone with credentials; the correction usually goes to Don Don depending on the concern | iFixz |
| 8 | **Partly resolved:** editing items after approval | New items use a PO process; generated POs are locked and changed by re-PO; Don Don approves adjustments moving to Purchasing or after a PO exists | iFixz |
| 9 | Who generates the PO number (old system today). Observed format is `PO` + 8 digits | Accept a typed PO number; unique per PO; do not hard-enforce the pattern | iFixz / Lead dev |
| 10 | **Resolved:** restock POs and stock allocation | Restock POs require manager approval and the Open Stock tag; stock allocated to a deal is not available for another deal. Since v2.0 allocation is not a PO type; its details are in Open Item 50 | iFixz |
| 11 | **Resolved:** `unit_cost` is the supplier buying price; the invoice uses the selling price from Sales (margin included). The gross profit formula itself was not stated | Gross profit = selling-price total minus `unit_cost` total | Team |
| 12 | **Resolved:** PO cancellation and generated-PO changes | A cancelled deal releases un-invoiced stock allocations and cancels POs before receipt; a generated PO remains locked and changes require re-PO | Team / iFixz |
| 13 | **Resolved:** Delivery release documents | SI is not required before every release; DR and warranty certificate are required before delivery or turnover | iFixz |
| 14 | **Resolved:** walk-in and pick-up handling | Delivery is used only if the client wants it; this is rare | iFixz |
| 15 | **Partly resolved:** payment terms and modes are confirmed; withholding rules and rounding remain pending | Seed cash, GCash, card, installment, COD and PDC; terms 7/15/30/45/60 and COD; keep withholding/rates pending | iFixz |
| 16 | **Resolved, updated in v5.0:** Bitrix24 inbound trigger, interval and overlap | The registry module syncs on its own interval (15 minutes unless changed), overlapping by 5 minutes, from `BITRIX24_IMPORT_FROM`. The URL is encrypted on the module. Retry is manual, one at a time | Lead dev |
| 17 | **Resolved:** Python ETL vs Laravel for the ETL | Laravel. The Python ETL was removed; Order Tracking never depended on it | Lead dev |
| 18 | **Resolved:** the Bitrix24 "PO #" field | It is the company's PO to its supplier; supplier POs continue to use "Supplier PO Number" fields | iFixz |
| 19 | **Resolved in v2.0:** one PO per supplier, or one PO per group of items | One PO holds items of one supplier, and a deal has one PO per supplier; the same item from two suppliers means two POs. Whether the system blocks a second PO is in Open Item 57 | iFixz |
| 20 | For Technical, which Bitrix24 sales PO / Zentra purchasing PO fields are compared and whether a mismatch blocks | Do not implement `SalesPoMatch` until fields and blocking behavior are confirmed; do not assume a resolution workflow | iFixz |
| 21 | Who may assign technicians and whether technicians are allocated per unit (including whether a unit can have several) | Proposed per-deal assignment table is in Section 3; per-unit allocation and assignment authority remain undecided. `stage_assignments` continues to control stage access | iFixz / Lead dev |
| 22 | **Resolved:** assembled-unit serial entry | Ace or the Inventory Assistant enters the serial; the technician checks item, serial and specifications and reports mismatch | iFixz |
| 23 | **Partly resolved:** Technical target duration | Stage duration is derived from timestamps. A standard unit takes about 30 minutes to assemble; overall Technical deal duration targets remain open | iFixz / Lead dev |
| 24 | **Resolved:** JO repair routing | JO cards follow the deal stage process and do not skip the stages that are required for the order | iFixz |
| 25 | Which Technical fields/checks are required and which values are confirmed against company records | Do not invent fields or checks beyond the workflow descriptions; confirm company records and CoR behavior | iFixz |
| 26 | Technical route decision, skipped-stage status and Technical completion approval | **Team assumption, pending iFixz confirmation (built in v1.17):** a user with `tracking.act` for Inventory decides after Inventory is `done` whether Technical is required; skipped Technical is `not_required`; Technical ends with an approval like other stages | iFixz / Lead dev |
| <a id="open-item-27"></a>27 | **Resolved:** JO repair cards | JO cards are in scope and follow the same process as deals | iFixz |
| 28 | Rounding each computed amount to two decimals using half-up rounding | Round each computed amount half-up to 2 decimals. All four iFixz sample invoices agree (v3.0) | iFixz |
| 29 | Canonical Accounting payload key names and requiredness for sale category and government flag | **Assumption pending iFixz confirmation:** required `sale_category` string enum (`products` or `services`) and required `is_government` boolean; no alias keys | iFixz |
| 30 | Fixed rates in the spec now and admin-editable rates later; how the calculated rate maps to `withholding_rates` | **Proposed:** server-side rules in Section 3A select the rate; the request does not accept a rate ID. `deal_reviews.withholding_2307_rate_id` remains null until the lookup rows/ID mapping is confirmed, then records the rate used. The lookup currently contains only `none`; confirm its mapping and whether admin-editable rates drive the calculation | iFixz / Lead dev |
| 31 | Whether VAT-exempt transactions have withholding and, if so, the applicable base/rate | Unresolved; do not infer a withholding rule | iFixz |
| 32 | Withholding for government transactions with zero-rated VAT | Unresolved; do not infer a withholding rule | iFixz |
| 33 | **Resolved (v3.0):** withholding for government services | A flat 6% of net of VAT, the same as government products | iFixz |
| 34 | `ON DELETE` behavior for the foreign keys on `deal_reviews` | Unspecified; do not assume cascade, restrict, or null-on-delete behavior until confirmed | Lead dev / iFixz |
| 35 | **Partly resolved:** client term values and payment-mode fit | 7/15/30/45/60 apply to installment/PDC; COD is on arrival; cash, GCash and card are straight. Confirm remaining requiredness or compatibility exceptions | iFixz |
| 36 | Whether Accounting needs to manually override the server-derived 2307 rate | Proposed: derive the rate server-side from sale category, government flag and VAT type; the rate ID remains null until the mapping in Open Item 30 is confirmed. No manual override is in this contract; revisit if iFixz requires one | iFixz |
| 37 | Manual deal-import permission | **Provisional:** use `tracking.import.retry` for `POST /deals` until iFixz confirms a separate permission or role policy | iFixz / Lead dev |
| 38 | Sales owner for manually/JSON-imported deals | Manual/JSON import does not set `sales_owner_user_id`; confirm how synthetic and real manual imports assign Sales ownership | iFixz / Lead dev |
| 39 | Accounting stage-status guard enforcement | The Accounting validate/approve guard for `in_progress` or `partial` stages is deferred; route authorization remains required | iFixz / Lead dev |
| 40 | **Team assumption, pending iFixz confirmation:** Don Don's validation and approval are performed and recorded in the system, each with the user and time. Confirm with iFixz. | Implement system-recorded validation and approval with `validated_by`/`validated_at` and `approved_by`/`approved_at` | iFixz |
| 41 | **Team assumption, pending iFixz confirmation:** staff edits can happen in every stage, and Don Don approves staff edits, all adjustments when moving to Purchasing, and any adjustment once a PO exists. Confirm with iFixz. | Apply the edit-adjustment approval rule in every stage | iFixz |
| 42 | **Resolved (v4.0):** RR preview. Stock allocation is in Open Item 50. The Technical route is built in v1.17 as a team assumption (Open Item 26) | An RR can be saved as `active` before it is posted | iFixz / Lead dev |
| 43 | **Partly resolved (v4.0):** restock POs can be generated and received. PO cancellation stays deferred | Cancellation continues under the v1.11 card/PO cancellation contract and is not implemented as receiving | iFixz / Lead dev |
| 44 | **Deferred in v1.13:** role-specific serial entry and technician verification | OT-IN-09 through OT-IN-11 remain workflow descriptions, but this receiving slice does not enforce Ace/Inventory Assistant entry or technician verification as CoR checks | iFixz / Lead dev |
| 45 | **Pending lead-dev confirmation in v1.14:** whether a zero `unit_price` is permanently allowed for free/bundle items | Accept zero only when the complete deal total is above zero; negative and all-zero deals remain invalid | Lead dev / iFixz |
| 46 | **Resolved in v5.0:** backfill/import of won deals older than `BITRIX24_IMPORT_FROM` | Import a CSV with their Bitrix24 deal IDs into the supplying module | Lead dev / iFixz |
| 47 | iFixz said some deliveries have only a DR and no invoice. Which deals are these, and who decides? | **Team assumption, pending iFixz confirmation:** v1.18 requires an issued invoice before Delivery; v1.19 enforces it because Delivery becomes active only after an invoice is issued | iFixz |
| 48 | How are the DR and the warranty certificate recorded before delivery or turnover (number, file or checkbox), and who attaches them? | **Team default:** not enforced in v1.19; `ReleaseDocuments` stays deferred | iFixz |
| 49 | Should the delivery date be the confirmation time or a date the crew enters? | **Team default:** the server time at confirmation | iFixz |
| 50 | Stock allocation: how stock on hand is allocated to a deal item, who may do it, how it is released, how the Purchasing stage completes for allocated items, and whether a PO is still issued | Not implemented in v2.0. A deal item still needs a PO to be covered | iFixz |
| 51 | May one deal item be split across suppliers (for example 6 units from one and 4 from another)? | **Team default:** no. `ItemQuantity` and `DuplicatePo` are unchanged, so one deal item is on one active PO with its full quantity | iFixz |
| 52 | Migration of existing `reserved` POs and free-text supplier names | **Team default:** create one supplier per distinct sanitized `supplier_name` and link its POs; change `reserved` POs to `customer_order`, keep their status and note the old type in `long_description`. Old rows may keep a `null` supplier or product; new rows may not | Lead dev |
| 53 | Where the autopopulated `unit_cost` comes from | **Team default:** the cost on the latest active PO for that product and supplier; if none, the latest active PO for that product from any supplier; if none, blank. Products have no default cost field, and the selling price is never used | iFixz / Team |
| 54 | When two products count as similar | **Team default:** same brand and category, and one sanitized description equals or contains the other. Warning only | iFixz / Team |
| 55 | What the supplier term "TECHNICAL" on the supplier terms sheet means | Not seeded; leave such a supplier's default term blank | iFixz |
| 56 | What the supplier EWT flag changes on a PO (amounts, printed document or cheque) | Store and show the flag only; no PO amount changes | iFixz |
| 57 | Should the system block a second active PO for the same deal and supplier? | **Team default:** v2.0 states the rule but adds no check; `DuplicatePo` still looks at items only | iFixz / Lead dev |
| 58 | The official brand and category code lists, and the allowed `cost_type` values | Seed brands and categories from the list iFixz provides; do not invent codes. `cost_type` is optional free text until confirmed | iFixz |
| 59 | Bundle item codes: are three digits after the `B` and a separate count correct? Only one example was seen (`BDLACC-B004`) | **Team default:** `BBBCCC-BNNN`, counted separately from normal items of the same pair | iFixz |
| 60 | How does a manager approve a restock PO: by creating it, or by approving a request made by Purchasing? | **Team default:** only a `super_admin` or `dept_head` can create one, and creating it is the approval | iFixz |
| 61 | Deal items do not say whether they are products or services. Who decides that a deal has only services? | **Team default:** the Accounting approver ticks it when approving | iFixz |
| 62 | GP and TPC: what a TPC client is and what Don Don compares GP with. **Partly answered (v6.0):** the old system's "Gross Profit with PO" report has one row per invoice line with branch, sales date, SI number, WR number, category, product code, description, serial, unit cost, unit price, quantity sold, total cost, amount due, top-up, profit, salesman, RR number and date, PO number and date, sale remark (`D#<deal> (<client PO>) <tax> - <terms>`), customer, cash, cheque, term, card/digital payment, unpaid terms, validated amount, validated profit, payment status, short delivery and age | Not implemented. GP is noted in `remarks` until iFixz says how Don Don uses the report; Zentra computes its own `gross_profit` on the invoice | iFixz |
| 63 | How is withholding computed on one invoice that mixes products (1%) and services (2%)? | **Team default:** one category for the whole invoice, chosen by Invoicing | iFixz |
| 64 | When a later delivery completes a PO, should its earlier `partial` RRs also become `posted`? | **Team default:** no. Each RR keeps the status it had when it was made final | iFixz |
| 65 | When the cost on the supplier's SI differs from the PO, who corrects it and how: edit the PO, or issue a new one? | **Team default:** the goods are received, both costs are kept, and the difference is shown on Purchasing. Nothing is corrected automatically | iFixz |
| 66 | How should employees be told about new open stock: in Zentra, by email, or in Bitrix24? | **Team default:** the product list shows `quantity_available`; no message is sent | iFixz |
| 67 | When does stock leave: when the invoice is issued, or when the delivery is confirmed? | **Team default:** when the delivery is confirmed | iFixz |
| 68 | Which Bitrix24 field holds the client's PO or confirmation quote, and may Zentra keep a copy of the file? | Not implemented. Files are not copied, because their links are private and the field is not confirmed | iFixz |
| 69 | Should a sales agent in Bitrix24 be linked to a Zentra user automatically? | **Team default:** no. Names can repeat, and a wrong match would show deals to the wrong person. Only the name is shown (see Open Item 4) | iFixz / Lead dev |
| 70 | DR and WR numbers: where should they start, so they do not clash with numbers the old system already printed during parallel operation? What does the `1` in `WR1-` mean (it may be the branch)? | **Team default:** `DR-` + 7 digits and `WR1-` + 6 digits, starting at 1, the highest used plus one. Changing the start later needs only a seeded row | iFixz |
| 71 | Where does the client TIN on the SI come from? | **Team default:** `null` on the document until a source is known; the printed form leaves it blank | iFixz |
| 72 | Who may press "Move to next stage": anyone who works the stage, or only its head? Should Lead CRM and Collection have one too? | **Team default (v6.0):** anyone with `tracking.act` for the stage. Lead CRM moves on import and Collection is the last stage, so neither has one | Team / iFixz |
| 73 | When is a WR issued instead of an SI and DR? The old GP report shows every sale with a WR transaction number, and about one sale in seven printed a WR instead of an SI | **Team default:** Invoicing chooses per deal; a WR replaces the SI and DR | iFixz |
