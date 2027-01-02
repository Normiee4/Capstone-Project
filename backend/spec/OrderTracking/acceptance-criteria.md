# Order Tracking Specification - Acceptance Criteria

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [ ] Happy paths: a "Deal won" deal imports and reaches a closed deal through both routes: Inventory -> Technical -> Invoicing, and Inventory -> Invoicing when Technical is not required.
- [ ] Validation & error handling: each stage's CoR stops at the first failing check and returns its name.
- [ ] Authorization / role-scope boundaries verified (`401` / `403`); deal and stage endpoints check the specific target, and unauthorized users are refused.
- [ ] Accounting `validate` persists the review and sets `validated_by` / `validated_at` only after all blocking checks pass. A blocking failure writes no review data; re-validation before approval overwrites the review; validation after approval returns `409`.
- [ ] Accounting validation returns the unpaid-balance warning separately; it is non-blocking and not persisted. Invoicing checks the client term; its fit with the payment mode is not enforced.
- [ ] Accounting `approve` takes only an optional `service_only`; it returns `422` if never validated and `409` on repeat approval. One transaction writes Accounting `ready`, `approved_by`, `approved_at`, and `review.approved`; the move then writes Accounting `done` and Purchasing `in_progress` (or the service-only route) (v6.0).
- [ ] "Move to next stage" (v6.0) moves a deal only from a `ready` stage, answers anything else with `StageReady`, `409` or `404`, and is the only action besides the import and the Bitrix24 stage mirror (v7.1) that makes a stage `done`.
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
| AC-17 | Several payments on a deal | The last one clears the balance (v7.0: and no 2307 is pending) | Collection `done` and deal `completed` (`closeDeal()`) |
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
| AC-94 | (v7.0: restated) The invoice is fully paid and no 2307 is pending | The last payment or the 2307 is recorded | The deal completes automatically; there is no Complete button (Open Item 77); a part-paid invoice is `partial` |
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
| AC-165 | A scheduled delivery on a deal whose payment mode is not COD | Confirm is called with a valid `proof_photo` (v7.0) and no other field | `200`; delivery `delivered` with `delivered_at` set; `cod_collected_amount` is `null`; Delivery `ready` with `completed_at` `null`; Collection unchanged (v6.0); `delivery.confirmed` written; only `TrackingActionCompleted` dispatched after commit |
| AC-166 | A scheduled delivery on a COD deal | Confirm is called with a valid `proof_photo` (v7.0) and `cod_collected_amount` (zero is accepted) | `200`; the amount is stored as sent and appears in the `delivery.confirmed` payload |
| AC-167 | A scheduled delivery on a COD deal | Confirm is called without `cod_collected_amount` | `422` `CodAmount`; `check.failed` written; the delivery stays `scheduled`; no stage change or event (see AC-15) |
| AC-168 | `cod_collected_amount` is negative, not numeric or has more than two decimals | Confirm is called | Laravel's default `422`; nothing is written |
| AC-169 | The delivery is already confirmed and Delivery is `ready` or `done` | Confirm is called again | `403`; nothing changes |
| AC-170 | A scheduled delivery on a non-COD deal | Confirm is called with a valid `proof_photo` (v7.0) and `cod_collected_amount` | `200`; the amount is ignored and stored as `null` |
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
| AC-258 | The deal's Delivery stage is `in_progress` | Schedule is called with `box_count`, `vehicle_type` and `remarks` | `201`; the three values are stored and returned, with `has_proof_photo` `false` |
| AC-259 | The deal's Delivery stage is `in_progress` | Schedule is called without `box_count` | `201`; `box_count` is `1` |
| AC-260 | `box_count` is 0 or above 999, `vehicle_type` is over 50 characters, or `remarks` is over 500 | Schedule is called | Laravel's default `422`; no delivery |
| AC-261 | A scheduled delivery | Confirm is called without `proof_photo`, or with a file that is not a `jpg`, `jpeg`, `png` or `webp` image, or over 5 MB | Laravel's default `422`; the delivery stays `scheduled`; no file is stored |
| AC-262 | A scheduled delivery | Confirm is called with a valid `proof_photo` | `200`; the photo is stored under `delivery-proofs/` on the private disk; `has_proof_photo` is `true`; the path is not in the response |
| AC-263 | A scheduled delivery on a COD deal | Confirm is called with a photo and no `cod_collected_amount` | `422` `CodAmount`; no file is left stored |
| AC-264 | Deliveries scheduled on two days, one on a deal the caller may not view | The board is read for one day | `200`; only that day's deliveries the caller may view, AM before PM, with the row fields of the v7.0 slice, including the invoice's payment mode, SI number and SI date |
| AC-265 | The board is called without `date` or with a bad date; or by an unauthenticated user | The board is read | `422`; `401` |
| AC-266 | A delivery with `box_count` 3 | Stickers are read | `200`; three stickers `1/3`, `2/3`, `3/3`, each with the delivery id, client, address, invoice number and `from` |
| AC-267 | A deal without a delivery, or a caller who may not view the deal | Stickers or the proof photo are read | `404`; `403` |
| AC-268 | A confirmed delivery with a photo | The proof photo is read | `200` with the stored image; a delivery without a photo returns `404` |
| AC-269 | Deliveries made before v7.0 | The v7.0 migration runs on MySQL and SQLite, and is rolled back | No delivery is lost; existing rows have `box_count` 1 and no photo |
| AC-270 | Collection `in_progress`, invoice amount due 10,000.00 | A payment of 4,000.00 with mode, date, CR number and cheque details is recorded | `201`; payment stored with every field; collection `partial`, paid 4,000.00, unpaid 6,000.00; `payment.recorded` written |
| AC-271 | A payment above the unpaid amount | It is recorded | `422` `AmountLimit`; `check.failed` on `collection`; no payment (see AC-16) |
| AC-272 | `amount` 0 or with three decimals, inactive `payment_mode_id`, `paid_at` after today or missing | A payment is recorded | Laravel's default `422`; nothing written |
| AC-273 | The caller lacks Collection access, Collection is not `in_progress`, or unauthenticated | A payment or the 2307 is recorded | `403` or `401`; nothing written |
| AC-274 | Two payments with the same `reference_no` | Both are recorded | Both are accepted (see AC-90) |
| AC-275 | An invoice with withholding, fully paid, no 2307 | The collection is read | `status` `partial`, `cert_2307_status` `pending`, unpaid 0.00; Collection stays `in_progress` |
| AC-276 | The invoice of AC-275 | The 2307 is recorded with `received_on` | `200`; status `paid`; Collection `done`, deal `completed`; `collection.2307_received` and `collection.completed` written; `DealStageCompleted` dispatched after commit |
| AC-277 | An invoice with no withholding | The last payment clears it | Status `paid` and the deal completes in the same request; the 2307 endpoint returns `422` `Certificate2307` |
| AC-278 | A 2307 already recorded | The 2307 is recorded again | `422` `Certificate2307`; nothing changes |
| AC-279 | A deal without an invoice | A payment is recorded, or the collection is read | `422` `InvoiceExists`; `404` |
| AC-280 | SI date 2026-12-01 with 30 DAYS TERMS, and one with CASH/COD | The collection is read on 2026-12-21 and the unpaid report with `as_of` 2027-01-05 | Due dates 2026-12-31 and 2026-12-01; aging `10 DAYS BEFORE DUE`, then `5 DAYS OVERDUE` and `35 DAYS OVERDUE`; `DUE TODAY` on the due date |
| AC-281 | A deal with three payments | The collection is read | `200`; payments newest first in the payment shape; `latest_payment_date` is the latest `paid_at`; a caller who can't view the deal gets `403` |
| AC-282 | Paid, partial and unpaid invoices, a cancelled deal and a deal the caller may not view | The unpaid report is read | Only the visible, not cancelled, not `paid` invoices, oldest due date first, with the row fields of Stage 8 |
| AC-283 | A database with sales invoices | The v7.0 migration runs on MySQL and SQLite, and is rolled back | No invoice is lost; `cert_2307_received_on` is `null`; the `Check` and `Credit line` modes exist once |
| AC-284 | A user who can view the deal | A comment is added on a stage with a mention of a user assigned to that stage | `201`; comment shape with the mention; `comment.added` written; the mentioned user sees it in `GET /mentions` |
| AC-285 | A mention of a user not assigned to the stage, an empty or 2001-character body, or 11 mentions | A comment is added | Laravel's default `422`; nothing written |
| AC-286 | A user who can't view the deal, or unauthenticated; or an unknown `{stage}` | Comments are read or added | `403` or `401`; `404` |
| AC-287 | Comments on two stages | `GET /deals/{deal}/comments` is called with and without `stage` | Oldest first; the filter returns one stage |
| AC-288 | A comment mentions the caller on a deal the caller can no longer view | `GET /mentions` is called | That comment is not listed |
| AC-289 | Two users assigned to Delivery | `stages/delivery/assignees` is read | Both, by name |
| AC-290 | A board day and an unpaid report | Each is read with `format=csv` | `text/csv` attachment with the given file name; a header row of the JSON field names; one row per JSON row; `personnel` joined with `; ` |
| AC-291 | A client name that starts with `=` | A CSV is downloaded | The cell starts with `'` |
| AC-292 | `format=pdf` | The board or report is read | Laravel's default `422` |
| AC-293 | A generated PO with total 10,000.00 and a Purchasing user | Cheques of 6,000.00 and then 4,000.00 are made, then one of 0.01 | `201` twice with the payee copied from the supplier; then `422` `ChequeAmount`; `cheque.created` written for each |
| AC-294 | A `draft`, `superseded` or `cancelled` PO | A cheque is made | `422` `PoChequeable` |
| AC-295 | A caller without Purchasing access for the deal, or a non-manager for a restock PO | A cheque is made | `403`; nothing written |
| AC-296 | A cheque of 12,345.50 | It is printed | `200`; `amount_in_words` is `TWELVE THOUSAND THREE HUNDRED FORTY-FIVE PESOS AND 50/100 ONLY`; 1,000,000.00 reads `ONE MILLION PESOS AND 00/100 ONLY` |
| AC-297 | A database with POs | The v7.0 migrations for comments and cheques run on MySQL and SQLite, and are rolled back | No existing row is lost |
| AC-298 | `BITRIX24_APP_TOKEN` set | `POST /bitrix24/events` arrives with no token, a wrong token, or while `BITRIX24_APP_TOKEN` is empty | `401`; no job queued; the token is not logged |
| AC-299 | A valid token | `ONCRMDEALUPDATE` with deal ID `123`; then `ONCRMDEALADD`; then deal ID `abc` | `200` `{queued: true}` and one `MirrorBitrix24Deal` job for `123`; `200` and no job; `422` |
| AC-300 | A valid token | 61 requests from one IP within a minute | The 61st returns `429` |
| AC-301 | A Bitrix24 deal ID Zentra never imported, or a Bitrix24 deal in category `0` | The job runs | Logged; no Zentra change, no event |
| AC-302 | A deal at Accounting `in_progress` (Accounting held, no review), Bitrix24 at `C1:UC_40MQEY` | The job runs | Accounting and Purchasing `done`, Inventory `in_progress`; no CoR check runs and no `check.failed`; one `stage.mirrored` on `inventory` with `{bitrix_stage_id: "C1:UC_40MQEY", from_stage: "accounting", to_stage: "inventory", skipped_stages: ["accounting", "purchasing"]}` and `actor_user_id` null; `TrackingActionCompleted` once and `DealStageCompleted` twice, after commit, with `source: "bitrix24"` |
| AC-303 | The deal of AC-302 | The job runs again for the same Bitrix24 stage | No change, no event (idempotent) |
| AC-304 | A deal at Delivery in Zentra | Bitrix24 is at `C1:NEW` (Purchasing), or an older event for Inventory arrives after the deal reached Delivery in Bitrix24 | No change; the job reads the current Bitrix24 stage, not the event order, and never moves backwards |
| AC-305 | A deal at Inventory with Technical `not_started` | Bitrix24 is at `C1:UC_F9TDRJ` (Invoicing) | Inventory `done`, Technical `not_required`, Invoicing `in_progress`; with Technical already `in_progress` it becomes `done` instead |
| AC-306 | A deal at Delivery with an issued invoice and no payments | Bitrix24 is at `C1:WON` | Delivery and Collection `done`, deal `completed`; `stage.mirrored` on `collection` with `to_stage: "done"`; no payment is created |
| AC-307 | A deal at Delivery | Bitrix24 is at `C1:UC_5WR1O5` | Delivery `done`, Collection `in_progress`; the invoice status still follows the recorded payments |
| AC-308 | A deal at Purchasing with one `generated` PO with nothing received and one `received` PO | The Bitrix24 title becomes `Deal # 52837 - CANCELLED` (any stage, also an ignored one) | Deal `cancelled`; the first PO `cancelled`, the second unchanged; stage statuses unchanged; `deal.cancelled` with `{source: "bitrix24", bitrix_stage_id}`; later events for this deal change nothing |
| AC-309 | Bitrix24 at `C1:LOSE` or an unknown stage, with a title without "cancel"; or a deal `completed` in Zentra | The job runs | Logged; no change |
| AC-310 | `crm.deal.get` fails | The job runs | Retried 3 times, then logged as failed; no change |
| AC-311 | A Bitrix24 stage ID or title with zero-width characters | The job runs | Values are sanitized before the map and the "cancel" check |
| AC-361 | (v7.6) A Bitrix24 title with "cancel" inside another word, such as `Cancelo Trading` or `Precancel order` | The job runs | The deal is not cancelled; the stage is mirrored as usual. `Deal # 615 - Cancelled` and `CANCELLED-615` still cancel |
| AC-312 | A mirrored deal | `GET /deals/{deal}/timeline` | Returns `stage.mirrored` with `bitrix_stage_id`, and `deal.cancelled`; other events keep the standard fields only |
| AC-313 | Any mirrored move or cancel | The job runs, with HTTP faked | No request other than `crm.deal.get` is sent to Bitrix24; tests use made-up URLs and tokens |

**v7.2 department access and head sign-off** (`department-access.md`)

| ID | Given | When | Then |
| --- | --- | --- | --- |
| AC-314 | The seeded departments | The seeder runs | Each of the eight departments has its stage; Invoicing has `invoice`; `departments.stage` is unique |
| AC-315 | The Accounting head and a deal in Purchasing | They generate a PO, record a cheque, or move Purchasing | `403` each time; nothing written, no `check.failed` |
| AC-316 | The Accounting head and an Accounting stage that is `ready` | They move Accounting | `200`; Purchasing starts |
| AC-317 | An employee assigned to Accounting | They validate, then try to approve, hold, return and move | Validate succeeds; the others answer `403` |
| AC-318 | An Accounting employee with no assignment | They validate | `403` |
| AC-319 | The Technical head, and an employee assigned to Technical | Each approves the technical work | The head gets `200`; the employee gets `403` |
| AC-320 | A `super_admin` | Any stage action, move or close, or restock PO | `403`; viewing deals, importing deals and retrying an import still work |
| AC-321 | The Purchasing head and a Purchasing stage that is not `ready` | They move it | `422` `StageReady` and `check.failed` written (permission passed, data failed) |
| AC-322 | An employee | They move any stage | `403`, and no `check.failed` is written |
| AC-323 | A deal whose payment makes the invoice `paid` | The payment is recorded | Collection is `ready`, the deal stays `active`, no `collection.completed` yet |
| AC-324 | Collection `ready` | The Collection head presses Close deal | Collection `done`, deal `completed`, `collection.completed` and `stage.moved` with `next_stage: null`; `DealStageCompleted` dispatched once |
| AC-325 | Collection `in_progress` with a balance or a pending 2307 | The Collection head presses Close deal | `422` `StageReady` with the Collection reason; `check.failed` written |
| AC-326 | A department head | `GET /stage-assignments` | Their department's stage and its employees with `assigned`; no other department's users |
| AC-327 | A department head | `PUT /stage-assignments/{user}` for their employee, then for another department's employee, then for a user in a department with no stage | `200` with the assignment created and audited; `403`; `422` |
| AC-328 | An assigned employee | Their department changes | Their old stage's assignment is removed in the same update |
| AC-329 | The Inventory head, an assigned Inventory employee, and a `super_admin` | `GET /my-stages` | Head: `inventory` with all three flags true; employee: `inventory` with only `can_act`; super admin: an empty list |
| AC-330 | A mirrored move to Delivery, and to Bitrix24 "Done" | The job runs | Stages move and the deal completes as in v7.1, with no head and no permission check |
| AC-331 | The Accounting head; deals at Accounting `in_progress`, `returned` and `ready`, and one `cancelled` | `GET /dashboard` | `open` counts the `in_progress` and `returned` deals, `sign_off` counts the `ready` deal, and the cancelled deal is in neither |
| AC-332 | The Accounting head; an `in_progress` deal with a validated review, not approved and not on hold, and one on hold | `GET /dashboard` | `sign_off` counts the validated deal and not the held one |
| AC-333 | The Purchasing head; an open deal started 3 days ago | `GET /dashboard` | `open` detail is "Oldest has waited 3 days" and `alert` is `true` with the default target of 2 days |
| AC-334 | The Inventory head; Inventory rows moved on 10 days ago and 40 days ago | `GET /dashboard` | `moved` is 1 with `previous` 1, and `cycle_time` is their mean hours for each period |
| AC-335 | The Collection head; an overdue unpaid invoice, a not-yet-due one, and a payment 5 days ago | `GET /dashboard` | `unpaid` sums both invoices, `overdue` sums the overdue one with `alert` `true`, and `collected` is the payment |
| AC-336 | An Accounting employee who is assigned, and one who is not | `GET /dashboard` | Assigned: `mine`, `unclaimed`, `done` and `mentions` (v7.5; was `queue`), with `assigned: true`; not assigned: `assigned: false` and no KPIs |
| AC-337 | An assigned Delivery employee who scheduled one delivery 2 days ago and commented on another deal | `GET /dashboard` | `done` is 1: comments are not work |
| AC-338 | A Lead CRM employee with one active deal, one completed 5 days ago and another employee's deal | `GET /dashboard` | `active` 1 and `completed` 1; the other employee's deal is not counted |
| AC-339 | A super admin, and a head whose department has no stage | `GET /dashboard` | `stage: null`, empty `kpis` and `needs_action` |
| AC-340 | The Accounting head with 7 open deals | `GET /dashboard` | `needs_action` lists 5, the oldest first, each with `waiting_days` |

**v7.5 deal handlers** (`deal-handlers.md`). Since v7.5, every criterion above in which an assigned employee works on a deal's stage (for example AC-25, AC-26, AC-36 and AC-317) assumes the employee handles that stage of the deal. Heads are unaffected.

| ID | Given | When | Then |
| --- | --- | --- | --- |
| AC-341 | An employee assigned to Delivery; a deal at Delivery `in_progress` with no handler | `PUT /deals/{deal}/stages/delivery/handler` with the employee's id | `200` with `handler` the employee; `handler_user_id` saved; one `stage.claimed` event with `from_user_id: null` and `to_user_id` the employee; status and timestamps unchanged |
| AC-342 | Two Delivery employees; the first has claimed the deal | The second claims it | `409` "`<first name>` is already handling this deal."; the handler and events are unchanged |
| AC-343 | An employee assigned to Accounting; an unclaimed deal at Accounting `in_progress` | The employee reads the client's unpaid deals, then claims the deal and reads them again | First `403` with nothing written; after the claim, `200` |
| AC-344 | Two Accounting employees; the first handles the deal | The second validates it, or reads the client's unpaid deals | `403`, nothing written |
| AC-345 | The Accounting head; an unclaimed deal, and one handled by an employee | The head reads the client's unpaid deals on each | Both `200`, and the handlers are unchanged |
| AC-346 | A deal handled by employee A; employee B at the same stage | B releases it; A releases it | B: `403`, nothing changes. A: `200` with `handler: null` and one `stage.released` event `{ from_user_id: A, to_user_id: null }` |
| AC-347 | The Delivery head; employee A handles the deal; employee B is assigned to Delivery; employee C is in Delivery but not assigned, and D is assigned to Inventory | The head reassigns to B, then to C, then to D; employee A reassigns to B | To B: `200`, one `stage.reassigned` event `{ from: A, to: B }`. To C and D: `422` "`<name>` is not assigned to Delivery." with nothing written. A to B: `403` |
| AC-348 | The Delivery head; employee A handles the deal | The head claims it (their own id), then releases it | Claim: handler is the head, `stage.reassigned` `{ from: A, to: head }`. Release: `handler: null`, `stage.released` |
| AC-349 | An Inventory employee, a Delivery employee who is not assigned, a super admin and a sales employee | Each claims a Delivery deal | `403`, nothing written |
| AC-350 | Delivery stages that are `not_started`, `done` and `not_required`, a cancelled deal, and the stages `lead_crm` and `nope` | An eligible user claims each | `409` for the four rows, with nothing written; `404` for `lead_crm` and `nope` |
| AC-351 | A deal the employee already handles, and an unclaimed deal | The employee claims the first again, and releases the second | Both `200` with no change and no event |
| AC-352 | An eligible employee | `PUT .../handler` with no body, `user_id: "abc"`, and the id of a user who does not exist | `422` validation errors, nothing written |
| AC-353 | Employee A handles an `in_progress` Delivery deal and a `done` one | The Delivery head unassigns A | The open deal is released with `stage.released` `{ from: A, to: null, reason: "unassigned" }` by the head; the `done` deal keeps A |
| AC-354 | Employee A, in Delivery, handles an open Delivery deal | A super admin moves A to the Inventory department | The deal is released with `reason: "unassigned"` |
| AC-355 | A deal whose Accounting handler is A and Delivery stage is unclaimed, with a claim, a release and a reassignment | `GET /deals/{deal}`, `GET /deals/{deal}/timeline` and `GET /deals` | Each stage row has `handler` `{ id, name }` or `null`; the timeline lists the three events in order with `from_user_name`, `to_user_name` and `reason` |
| AC-356 | Delivery deals open and handled by the caller, open and unclaimed, handled by someone else, and `ready` | `GET /deals?stage=delivery&handled_by=me`, `...&handled_by=none`, and `?handled_by=me` | `me` lists only the first; `none` lists only the second; without `stage`: `422` |
| AC-357 | An employee assigned to Delivery who handles no deal | `GET /my-stages` | `delivery` with `can_act: true`: the flag means "may work once handling" |
| AC-358 | An assigned Delivery employee; deals open at Delivery handled by them (one started 3 days ago), by another employee, and unclaimed | `GET /dashboard` | `mine` 1 with `alert: true`, `unclaimed` 1; `needs_action` lists the two rows with `handler_name`, not the other employee's deal |
| AC-359 | The Delivery head; employees A (2 open deals), B (none) and an unclaimed deal; the head handles one | `GET /dashboard` | `workload` is `{ unclaimed: 1, people: [A 2, B 0, head 1] }` by name |
| AC-360 | A deal handled at Accounting by A, returned and validated again, then approved and moved | Read the deal after each step | Accounting keeps A throughout; after the move Purchasing has `handler: null` and Accounting still shows A |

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
- `tests/Feature/OrderTracking/CommentsTest.php` (v7.0)
- `tests/Feature/OrderTracking/SupplierChequeTest.php` (v7.0)
- `tests/Feature/OrderTracking/ReportCsvTest.php` (v7.0)
- `tests/Feature/OrderTracking/Bitrix24StageMirrorTest.php` (v7.1)
- `tests/Feature/OrderTracking/TrackingAuthorizationTest.php`
- `tests/Unit/OrderTracking/ChainOfResponsibilityTest.php`
- `tests/Unit/OrderTracking/SanitizeTest.php`

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).
- If tests fail or behavior drifts from the spec, loop back, diagnose root causes efficiently, and re-verify.
