# Order Tracking Specification - Stages 1 to 4

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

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
- **Team default (Open Item 6):** another deal of the same client (`bitrix_client_ref`) is unpaid when it has an issued sales invoice, its status is not `completed` or `cancelled`, and its Collection stage is not `done`. Payments are recorded only from the Collection slice on, so until then every invoiced deal counts as unpaid. Since v7.0, Collection is `done` exactly when the invoice is `paid` (Stage 8).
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
