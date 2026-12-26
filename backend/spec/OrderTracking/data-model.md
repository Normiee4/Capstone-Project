# Order Tracking Specification - Data Model

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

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
| `handler_user_id` | `foreignId` | nullable, FK -> `users.id`, null on delete | The person handling the stage on this deal (v7.5, `deal-handlers.md`). Always `null` for `lead_crm` |

Technical duration is derived from the Technical `deal_stages.started_at` and `completed_at` timestamps (`completed_at - started_at`), where `started_at` is set when the stage becomes `in_progress` and `completed_at` when it becomes `done`. No duration column is added. Since v6.0 `completed_at` is set when the deal is moved on, so the time a stage waits as `ready` counts towards its duration.

On successful import, `lead_crm` is `done`, `accounting` is `in_progress`, and every other stage—including `technical`—is `not_started`. The Accounting `started_at` and Lead CRM `completed_at` timestamps are set at import.

#### `stage_events` (append-only history)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `event_id` | `bigint` | PK | No updates or deletes; each action's history, including `check.failed`, is written synchronously in the same database transaction as that action |
| `deal_id` | `foreignId` | nullable FK -> `deals.deal_id` | `null` is valid only for a failed Lead CRM import (`stage = lead_crm`, `event_type = check.failed`) before a deal exists |
| `stage` | `string(30)` | | |
| `event_type` | `string(60)` | | e.g. `deal.imported`, `check.failed`, `review.validated`, `review.approved`, `review.returned`, `review.held`, `review.released`, `po.drafted`, `po.terms_updated`, `po.generated`, `rr.started`, `rr.generated`, `rr.cost_mismatch`, `technical.routed`, `technical.completed`, `technical.approved`, `stage.moved` (v6.0), `invoice.issued`, `delivery.scheduled`, `delivery.confirmed`, `payment.recorded`, `bitrix.write_back` (request recorded with the action), `bitrix.inbound_change`, `stage.mirrored` and `deal.cancelled` (v7.1) |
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
| `box_count` | `unsignedSmallInteger` | default `1` | v7.0. Number of boxes; stickers are numbered `1/N` to `N/N` |
| `vehicle_type` | `string(50)` | nullable | v7.0 |
| `remarks` | `string(500)` | nullable | v7.0. The Bitrix24 "Delivery remark" |
| `proof_photo_path` | `string(255)` | nullable | v7.0. Path of the proof-of-delivery photo on the private local disk; never returned by the API |

v7.0 adds `box_count`, `vehicle_type`, `remarks` and `proof_photo_path` in a new migration. Existing deliveries get `box_count = 1` and no photo.

v1.19 creates this table in a migration. `deal_id` is unique (one delivery per deal in this slice). `invoice_id` is set to the deal's invoice. `personnel` is a JSON array of names. `status` is `scheduled` until confirmed and then `delivered`; `partial` is deferred. The migration also adds the `COD` payment mode when it is missing, because the seeded modes do not include it yet (Open Item 15).

#### `payments` (v7.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `payment_id` | `bigint` | PK | Several payments per invoice |
| `invoice_id` | `foreignId` | FK -> `sales_invoices` | Required |
| `deal_id` | `foreignId` | FK -> `deals` | Required; the invoice's deal |
| `payment_mode_id` | `foreignId` | FK -> `payment_modes.id` | Required |
| `amount` | `decimal(15,2)` | > 0 | At most the unpaid amount (`AmountLimit`) |
| `paid_at` | `date` | | Date of the payment |
| `collection_receipt_number` | `string(100)` | nullable | The CR number |
| `reference_no` | `string(100)` | nullable | Cheque, card or transfer reference. Not unique |
| `bank` | `string(100)` | nullable | Card or cheque bank |
| `card_term` | `string(50)` | nullable | Card installment term |
| `approval_code` | `string(100)` | nullable | Card approval code |
| `cheque_date` | `date` | nullable | |
| `remarks` | `string(500)` | nullable | |
| `recorded_by` | `foreignId` | FK -> `users.id` | The cashier (currently RB) |

v7.0 creates this table. It replaces the earlier planned shape: there is no `status`, `verified` step, `has_2307`, `applied_taxes`, `salesman` or `due_date` column, because a payment counts once recorded and the rest is derived per invoice (Stage 8). Payments are never edited or deleted in v7.0.

`sales_invoices.cert_2307_received_on` (`date`, nullable, v7.0) records the day the client's 2307 certificate was received.

The v7.0 migration adds the payment modes `Check` and `Credit line` when they are missing (iFixz's mode list).

#### `stage_comments` (v7.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `comment_id` | `bigint` | PK | |
| `deal_id` | `foreignId` | FK -> `deals`, cascade | |
| `stage` | `enum` of the eight stage keys | | |
| `user_id` | `foreignId` | FK -> `users.id` | Author |
| `body` | `text` | | 1 to 2000 characters, sanitized like other text |
| `mentioned_user_ids` | `json` | | Array of user IDs, may be empty |
| `created_at` | `timestamp` | | Comments are never edited or deleted in v7.0 |

#### `supplier_cheques` (v7.0)
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `cheque_id` | `bigint` | PK | |
| `po_id` | `foreignId` | FK -> `purchase_orders` | |
| `cheque_number` | `string(50)` | | Not unique (OT-CO-12 applies to cheques too) |
| `cheque_date` | `date` | | |
| `bank` | `string(100)` | nullable | |
| `payee` | `string(255)` | | The supplier name, copied when the cheque is made |
| `amount` | `decimal(15,2)` | > 0 | |
| `created_by` | `foreignId` | FK -> `users.id` | |
| `created_at` | `timestamp` | | Never edited or deleted in v7.0 |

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
- `SalesInvoice` belongsTo `Deal`; hasMany `Payment` (v7.0), `Delivery`; hasOne `DeliveryReceipt` (v6.0). `DeliveryReceipt` belongsTo `Deal` and `SalesInvoice`.
- `User` belongsToMany stages through `StageAssignment`.
- `Deal` hasMany proposed `DealTechnicianAssignment`; each assignment belongsTo `Deal` and the assigned `User`, and records the assigning `User`.
- `StageComment` belongsTo `Deal` and `User` (v7.0). `SupplierCheque` belongsTo `PurchaseOrder` and `User` (v7.0).
