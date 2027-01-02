# Order Tracking Specification - Stages 5 to 8

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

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
| `totals` | `vatable_sales`, `vat_amount`, `zero_rated_sales`, `vat_exempt_sales`, `total_sales`, `less_vat`, `net_of_vat`, `withholding_amount`, `amount_due` | `null` | `grand_total`, `less_vat`, `payable`, `withholding_amount`, `amount_due` |

- Items are the deal items in `deal_item_id` order, numbered from 1. `description` is the deal item's product name. `item_code` is the product code on the deal item's PO line in an active PO, or `null`. `serials[]` lists the serial numbers received for that deal item on final RRs, in serial order. Money values are two-decimal strings.
- SI totals: `total_sales` is `gross`; `vat_amount` and `less_vat` are the VAT; `net_of_vat` is `net`; `vatable_sales` is `net` for a VAT-inclusive sale and `0.00` otherwise; `zero_rated_sales` is `gross` for a zero-rated sale and `0.00` otherwise; `vat_exempt_sales` is `0.00`, because exempt sales cannot be issued yet (Open Item 31); `amount_due` is `total`.
- WR totals follow the old WR print: `grand_total` is `net`, `less_vat` is the VAT and `payable` is `gross`. They then add `withholding_amount` and `amount_due` (`total`), so the print ends at the same amount due as Invoicing (FE-INVC-03).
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
- OT-DL-09 (v7.0): The delivery board replaces the Google Sheet with one tab per day. For a chosen day it lists client, delivery address, sales agent, transaction (deal number), mode of payment, SI date, delivery date, number of boxes, rider/courier and vehicle type.
- OT-DL-10 (v7.0): Each box gets a sticker: where (address), to (client), the SI, from, the delivery id and the box sequence `n/N` (for example `2/50`).
- OT-DL-11 (v7.0): A proof-of-delivery photo is required to confirm a delivery.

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

The `delivery.scheduled` and `delivery.confirmed` events are not added to the timeline endpoint in this slice (v7.0 adds them; see Section 5).

**v7.0 Delivery board slice**

*Schedule changes* - `POST /deals/{deal}/deliveries` also accepts `box_count` (optional integer 1 to 999, default `1`), `vehicle_type` (optional string, max 50) and `remarks` (optional string, max 500). Invalid values return Laravel's default `422` and write nothing. The schedule and confirm responses add `box_count`, `vehicle_type`, `remarks` and `has_proof_photo`. The "rider/courier" column is `personnel`.

*Confirm changes* - `POST /deliveries/{delivery}/confirm` is sent as `multipart/form-data` and requires `proof_photo`: a `jpg`, `jpeg`, `png` or `webp` image of at most 5 MB. A missing or invalid photo returns Laravel's default `422` and writes nothing. On success the photo is stored on the private local disk under `delivery-proofs/` in the same request, and its path is saved on the delivery. If the transaction fails or a check fails, the stored file is deleted. `cod_collected_amount` and the checks are unchanged.

*Delivery board* - `GET /deliveries?date=YYYY-MM-DD`, `can:tracking.view`.
- `date` is required (`Y-m-d`); otherwise Laravel's default `422`.
- Returns `200 { "date", "data": [...] }` with every delivery whose `schedule_date` is that day, on deals the caller may view (the same visibility as `GET /deals`), AM before PM, then by `delivery_id`. Not paginated.
- Each row: `delivery_id`, `deal_id`, `deal_number`, `client_name`, `address`, `sales_agent`, `payment_mode` (name, or `null`), `document_type`, `invoice_number`, `si_date` (`Y-m-d` or `null`), `schedule_date`, `slot`, `box_count`, `personnel`, `vehicle_type`, `remarks`, `status`, `delivered_at`, `has_proof_photo`.

*Stickers* - `GET /deals/{deal}/delivery/stickers`, `can:tracking.view,deal`.
- `404` when the deal has no delivery.
- Returns `200 { "delivery_id", "deal_number", "box_count", "stickers": [...] }` with one sticker per box, `sequence` 1 to `box_count`. Each sticker: `sequence`, `box` (`"n/N"`), `delivery_id`, `to` (client name), `where` (delivery address), `invoice_number`, `document_type`, `from` (Open Item 75). Printing is done by the page.

*Proof photo* - `GET /deals/{deal}/delivery/proof-photo`, `can:tracking.view,deal`.
- `404` when the deal has no delivery or the delivery has no photo. Otherwise `200` with the image file and its content type.

Not in this slice: non-deal ("gift giving") deliveries (Open Item 74), Bitrix24 "Pending Target Delivery" and "Pending Status", and editing a schedule.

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

**Class `Payment`:** `paymentId`, `invoiceNumber`, `amount`, `method`, `paidAt`, `dueDate`, `has2307`, `paidAmount`, `unpaidAmount`, `latestPaymentDate`, `appliedTaxes`, `salesman`, `creditTerms`. **Behaviors:** `record()`, `getBalance()`, `closeDeal()`. (v7.0: `verify()` is dropped; a payment counts once recorded.)

**v7.0 Collection slice**

One invoice per deal (Stage 6), and every payment belongs to it. A warranty receipt counts as the invoice. Of the checks listed above this slice implements `InvoiceExists`, `PaymentDetails` (as request validation), `AmountLimit` and `Certificate2307`. `Verification` is dropped: a payment counts once recorded (Open Item 77). `Completeness` is replaced by automatic completion (below; Open Item 77). The SOA reminder, the notice to the Delivery manager and the partial-payment notice are deferred (Open Item 78); `TrackingActionCompleted` is still dispatched for every payment.

*Amounts and status* - derived per invoice, never stored:
- `amount_due` is the invoice `total` (gross minus withholding, Stage 6). `withholding_amount` is what the client's 2307 certificate covers.
- `paid_amount` = sum of payments; `unpaid_amount` = `amount_due` minus `paid_amount`, never below zero; `latest_payment_date` = the latest `paid_at`, or `null`.
- `cert_2307_status`: `not_required` when `withholding_amount` is zero, otherwise `received` or `pending` from `cert_2307_received_on`.
- `status`: `unpaid` when nothing is paid; `paid` when `unpaid_amount` is zero and `cert_2307_status` is not `pending`; otherwise `partial`. A fully paid invoice still waiting for its 2307 is `partial`, as in iFixz's report.
- `due_date` = `si_date` plus the client term's `days`; a term without days (CASH/COD) is due on `si_date`.
- `aging` on a given day (`as_of`): `"n DAYS OVERDUE"` after the due date, `"DUE TODAY"` on it, `"n DAYS BEFORE DUE"` before it, with `n` the number of days; `null` when `status` is `paid`.

*Permission and stage guard (writes)* - `tracking.act` against the deal's Collection stage, otherwise `403`. The stage must be `in_progress`, otherwise `403`.

*Record a payment* - `POST /deals/{deal}/payments`
- Request: `amount` (required, numeric, above 0, two decimals at most), `payment_mode_id` (required, an active payment mode), `paid_at` (required, `Y-m-d`, not after today), and optional `collection_receipt_number`, `reference_no`, `bank`, `approval_code` (each max 100), `card_term` (max 50), `cheque_date` (`Y-m-d`) and `remarks` (max 500). Invalid values return Laravel's default `422` and write nothing. Cheque and reference numbers need not be unique.
- Checks, in order, stopping at the first failure: 1. `InvoiceExists` - the deal has an issued invoice. 2. `AmountLimit` - `amount` is at most `unpaid_amount`.
- A failed check returns `422` and writes `check.failed` on the `collection` stage, following the Purchasing check-failure response and payload.
- Success, in one transaction with the stage rows locked: creates the payment, writes `payment.recorded` on the `collection` stage with payload `{ "payment_id", "amount", "paid_at", "status" }`, and completes the deal when the status became `paid` (below).
- Success is `201 { "payment": <payment shape>, "collection": <collection shape> }`.

*Record the 2307* - `POST /deals/{deal}/collection/2307`
- Request: `received_on` (required, `Y-m-d`, not after today); otherwise Laravel's default `422`.
- Checks: 1. `InvoiceExists`. 2. `Certificate2307` - the invoice has a withholding amount and no 2307 recorded yet.
- Success, in one transaction: sets `cert_2307_received_on`, writes `collection.2307_received` with payload `{ "received_on", "status" }`, completes the deal when the status became `paid`, and returns `200` with the collection shape.

*Completion* - **v7.2 replaces the automatic completion** (see `department-access.md`, Move and close). When a payment or the 2307 makes the status `paid`, the same transaction sets Collection `ready`. The Collection head then presses **Close deal** (`POST /deals/{deal}/stages/collection/move`), which sets Collection `done` with `completed_at`, sets the deal `completed`, and writes `collection.completed`. `DealStageCompleted` is dispatched after commit. *(v7.0 text, superseded: the paying transaction completed the deal itself and Collection had no move.)*

*Collection of a deal* - `GET /deals/{deal}/collection`, `can:tracking.view,deal`.
- `404` when the deal has no invoice. Otherwise `200` with the collection shape: `invoice_id`, `invoice_number`, `document_type`, `si_date`, `payment_term` (name or `null`), `due_date`, `amount_due`, `withholding_amount`, `paid_amount`, `unpaid_amount`, `latest_payment_date`, `cert_2307_received_on`, `cert_2307_status`, `status`, `aging` (as of today), `sales_agent`, and `payments`: every payment, newest first.
- Payment shape: `payment_id`, `amount`, `payment_mode` (name), `paid_at`, `collection_receipt_number`, `reference_no`, `bank`, `card_term`, `approval_code`, `cheque_date`, `remarks`, `recorded_by` (`{ "id", "name" }`).
- Amounts are two-decimal strings and dates `Y-m-d`. The page keeps the payment history collapsed until opened (OT-CO-03).

*Unpaid report* - `GET /reports/unpaid`, `can:tracking.view`. This is the Collection dashboard (OT-CO-07).
- Query: optional `as_of` (`Y-m-d`, default today), optional `format=csv` (see the cross-cutting CSV rule).
- Lists every issued invoice whose status is not `paid`, on deals the caller may view that are not `cancelled`, oldest due date first, then by `invoice_id`. Not paginated.
- Each row: `deal_id`, `deal_number`, `customer` (client name), `status`, `invoice_number`, `document_type`, `dr_number`, `sales_date` (`si_date`), `credit_term`, `due_date`, `credit_amount` (`amount_due`), `paid`, `unpaid`, `salesman` (sales agent), `remarks` (the latest payment's remarks, or `null`), `cert_2307_status`, `aging` (as of `as_of`).

*Unpaid deals in Accounting (Open Item 6)* - since v7.0, another deal of the client is unpaid when its invoice status is not `paid`. This is the same as Collection not `done`, so the Accounting rule is unchanged.

Not in this slice: editing or deleting payments, overpayment and change, importing the old system's unpaid report (Open Item 79), and the client terms 3, 10 and 20 seen only in old report rows (not allowed).
