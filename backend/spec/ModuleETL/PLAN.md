# Department Module ETL: Plan (draft)

- **Status:** `Superseded` from §5 on. The team chose dynamic modules (one JSON module per report per department), not `rpt_*` tables: see [SPEC.md](SPEC.md). §2 (file profiling), §3 (gaps) and §4 (report-to-department mapping) remain the evidence behind the spec.
- **Date:** 2026-12-22
- **Inputs profiled:** six iFixz reports exported 2026-12-22: `PO-LIST`, `RECEIVING-REPORT`, `INVENTORY-REPORT`, `UPAID` (unpaid DRs), `PAID` (paid DRs), `GP-REPORT` (gross profit with PO).
- **Builds on:** `spec/ModuleRegistry/SPEC.md` (modules, cleaning, pipeline rules, import) and `spec/OrderTracking/` (stages, department ownership).

---

## 1. Goal

A super admin creates a department module (for example Accounting), imports that department's Excel reports, and the ETL cleans and transforms the rows into **typed database tables, one per report**, which each department that uses the report sees in its module, so it can query, report on and reconcile its data. The same process repeats for every department in the stage process.

## 2. What the six files contain

All six files share one layout: row 1 is blank, row 2 is a title (`PO LIST`, `UNPAID DR`, ...), row 3 is blank and **row 4 is the header**. Each has one sheet and every row is branch `Makati`.

| File | Rows | Grain (one row is...) | Natural key | Period covered | Departments (§4) |
| --- | --- | --- | --- | --- | --- |
| PO-LIST | 816 | one PO line (504 POs) | `PO_Number` + line | requests 2026-11-03 to 12-03 | Inventory, Purchasing |
| RECEIVING-REPORT | 488 | one receipt (RR header, no lines) | `Receiving_No` (unique) | received 2026-11-03 to 12-03 | Inventory |
| INVENTORY-REPORT | 1,345 | one stock lot or serial on hand | none (19 duplicate item+serial pairs: lots split by PO type and age) | snapshot on export date | Inventory, Purchasing |
| GP-REPORT | 2,604 | one sold line, per serial | none | sales 2026-11-03 to 12-03 | Accounting, Collection |
| UPAID | 1,023 | one open receivable (DR / invoice) | `Sales_Invoice_No` (unique; 6 DR numbers repeat) | sales 2023-04 to 2026-12 | Accounting, Collection |
| PAID | 329 | one receivable with payment | `Sales_Invoice_No` (unique) | paid 2026-11 | Accounting, Collection |

### How the files link

| Link | Matched | Why some do not match |
| --- | --- | --- |
| RR `PO_Number` → PO-LIST | 400 / 478 POs | the PO list covers one month; receipts reference older POs |
| GP `Po_Number` → PO-LIST | 344 / 640 | same: GP sells stock bought as far back as 2023 |
| GP `Receiving_No` → RR | 417 / 661 | same |
| GP `Sales_Invoice_No` → UPAID ∪ PAID | 336 / 393 | fully paid cash sales do not appear in either AR list |
| UPAID ∩ PAID by DR | 63 DRs | partly paid: open balance in UPAID, the payment in PAID |
| `Customer_ID` → name | 328 IDs, 0 conflicts | clean master |
| Remarks → Bitrix24 deal id (`D#53495`) | PAID 320/329, UPAID 961/1023, GP 2488/2604 | the rest are job orders (`JO#3103`) or blank |

**Conclusion:** links between reports must be **soft**: store the natural key (`po_number`, `receiving_no`, `deal_ref`, `item_no`) and resolve it to an ID when a match exists. A hard foreign key would reject a quarter of the rows only because each export covers a different window.

### Data quality found

| Issue | Where | Size |
| --- | --- | --- |
| Title rows above the header | all files | 3 rows |
| Status repeats the paid flag (`RECEIVED - Unpaid`) | PO-LIST `PO_Status` | 9 combinations; the suffix always equals `PO Paid` |
| **Month-first slash dates** (`11/27/2026`) | PAID `Date_Paid` | 329 rows, see gap G3 |
| Dates as text, not date cells | GP `Sales_Date` | 2,604 |
| Sentinel date `1900-01-02` | GP `PO_Date` | 1 |
| Trailing spaces / fixed width padding | GP `Product_ID`, `Serial_no`, `Remarks`; supplier and description columns | thousands of cells |
| Invoice number written 3 ways (`SI# 004247`, `SI#004500`, `SI 04444`) | PAID, UPAID, GP | normalise for matching |
| Returns as negative quantity and price | GP | 125 rows |
| Zero cost lines | PO-LIST 44, inventory some | keep; flag |
| Column that is always 0 | GP `Total_Top_Up` | drop or keep, no value |
| Arithmetic checks | `cost × qty = total` (PO, inventory), `credit − paid = unpaid` (AR) | **all pass**: amounts are trustworthy |
| Item code prefix ≠ reliable brand/category | `GIG` = GIGABYTE and GENERIC; `ACC` = ACCESSORIES and KEYBOARD | take brand and category from their own columns |

## 3. What the current ETL does, and the gaps

Today a module stores every record as a JSON `payload` in the shared `module_records` table (ModuleRegistry SPEC §6, "20/80 principle"). Import accepts CSV or JSON, cleans by field type, runs pipeline rules, and saves valid rows.

| # | Gap | Effect on these files | Severity |
| --- | --- | --- | --- |
| G1 | Import accepts `csv,txt` only | `.xlsx` cannot be uploaded; users must re-save as CSV | blocker |
| G2 | Header is assumed to be row 1 | every file's header is row 4; the title row becomes the header | blocker |
| G3 | Slash dates are read **day first** | PAID `Date_Paid`: **193 of 329 rows silently get the wrong date** (`11/03/2026` → 11 March) and 136 are rejected (`11/27/2026`) | **critical, silent** |
| G4 | No `datetime` type; dates with time (`2026-11-03 11:00:00`) do not match `Y-m-d` | every date column with a time is rejected | blocker |
| G5 | Re-importing a file saves it twice (no comparison with existing records) | these are periodic reports with overlapping windows; every weekly import duplicates | critical |
| G6 | One file = one flat record per row; no grain or grouping | PO-LIST lines cannot become a PO + lines; inventory snapshot cannot replace the previous one | high |
| G7 | No derived fields (split, extract, normalise) | cannot split `PO_Status`, extract `D#` deal id, normalise `SI#` | high |
| G8 | Records live only as JSON in one shared table | no table per report, no typed columns, no joins or sums in SQL | the main ask |
| G9 | No link resolution to existing masters | `item_no` → `products`, supplier → `suppliers`, deal id → `deals` are never connected | medium |

## 4. Which departments use which report

From the team's interviews with each department (settled 2026-12-22). One report can serve more than one department. The data is stored **once per report** and each mapped department's module shows it, so Accounting and Collection read the same unpaid DRs and never keep two copies.

| Report | Departments |
| --- | --- |
| RECEIVING-REPORT | Inventory |
| GP-REPORT | Accounting, Collection |
| UPAID | Accounting, Collection |
| PAID | Accounting, Collection |
| INVENTORY-REPORT | Inventory, Purchasing |
| PO-LIST | Inventory, Purchasing |

Lead CRM, Technical, Invoicing and Delivery get no reports: their stages run on live deals.

The mapping is data: a `report_departments` table (`report_key`, `department_id`), seeded from the table above and editable by a super admin, so a change after another interview needs no code.

## 5. Where module data should live

| Option | What it means | Verdict |
| --- | --- | --- |
| A. Keep JSON in `module_records` | add header detection, xlsx and dates only | Cheap, but does not give the reports their own schema (G8). Reports need JSON queries. |
| B. Generate a table per module at runtime | registering a module runs `CREATE TABLE` from its field list | Rejected: DDL from user input, MySQL DDL commits implicitly (no rollback on a failed import), field edits need `ALTER TABLE` on live data, migrations and tests no longer describe the database. |
| C. Write the existing Order Tracking tables directly | load into `purchase_orders`, `receiving_reports`, `sales_invoices`, `payments` | Rejected: those tables need `deal_id` and `deal_item_id` (NOT NULL). Restock POs (956 of 1,345 stock rows) and history from before Zentra have no deal. Inventing deals would corrupt the live workflow. |
| **D. Staging + one table per report (recommended)** | the generic pipeline lands and cleans every row (staging); a **report profile** loads the cleaned rows into a fixed, migration-defined table for that report | Each report gets its own typed table, the generic pipeline stays, and live Order Tracking tables stay separate from history |

### Recommended flow (option D)

```
 upload .xlsx/.csv                                   (super admin only)
      │
 0 BACKUP    automatic whole-database backup, trigger "pre-import"
      │
 1 EXTRACT   pick sheet → find header row → read cells (Excel dates → ISO)
      │
 2 STAGE     import_batches row (file hash, report, as-of date, counts)
      │      original file kept (existing imports/ folder)
      │
 3 CLEAN     existing RecordCleaningService + new: date order per field,
      │      datetime, sentinel nulls, padding, code formats
      │
 4 VALIDATE  existing pipeline rules + report checks (cost×qty=total, ...)
      │      → dry run returns valid / rejected / duplicate counts
      │
 5 LOAD      the report's load rule into its table:
      │        upsert by natural key  (PO list, receiving, unpaid, paid)
      │        replace snapshot by as-of (inventory)
      │        replace by period        (GP)
      │
 6 LINK      fill soft links → product_id, supplier_id, deal_id;
             report what did not match (reconciliation)
```

A **report profile** is code (one PHP class per report), not user data: it names the expected headers, field types and date order, the cleaning, the natural key, the load rule and the target table. Profiles are reviewed in PRs like any other code. User-defined module fields keep working through today's JSON path.

## 6. Report tables

### Naming rules

The tables keep the company's own words. Nothing is renamed; the ETL only puts names into one consistent format.

- **Table name** = the report's name, snake case, with the prefix `rpt_` so it never collides with a live Order Tracking table (`receiving_reports` already exists): `rpt_po_list`, `rpt_receiving_report`, `rpt_inventory_report`, `rpt_gp_report`, `rpt_unpaid_dr`, `rpt_paid_dr`. The last two use the titles printed inside the files (`UNPAID DR`, `PAID DR`).
- **Column name** = the Excel header in lowercase snake case: `Sales_Invoice_No` → `sales_invoice_no`, `PO Paid` → `po_paid`, `CC/Digital Payment` → `cc_digital_payment`. Abbreviations stay as written (`qty_sold`, `validated_amt`, `wr_no`, `dr_no`, `total_amt`).
- **Same field, same name:** headers spelled differently across files become one name: `Branch_Name` / `branch_name` → `branch_name`; `Sales_date` / `Sales_Date` → `sales_date`; `supplier_Name` → `supplier_name`; `Po_Number` → `po_number`; `Due_date` → `due_date`.
- **Values keep their wording** (`RECEIVED`, `PARTIALLY RECEIVED`, `Fully Paid`, `30 PDC`, `RESTOCK`). The ETL trims padding, fixes spacing and formats dates and amounts only.
- **One value split:** `PO_Status` holds `RECEIVED - Unpaid`. The part after the dash always equals the `PO Paid` column (0 of 816 rows differ), so `po_status` keeps `RECEIVED` and `po_paid` keeps `Unpaid`. No information is lost.
- **Added columns** are system columns, not report fields, and are listed separately below: `id`, `import_batch_id`, `timestamps`, soft links (`*_id`, nullable, filled in step 6) and `deal_ref` (the Bitrix24 deal number read from `Remarks`).

Money is `decimal(15,2)`, dates with a time are `datetime`, dates without one are `date`.

### Columns per report

| Table | Report columns (in file order) | Added columns | Natural key / load |
| --- | --- | --- | --- |
| `rpt_po_list` | `branch_name`, `request_date`, `po_status`, `po_number`, `supplier_name`, `item_no`, `description`, `unit_cost`, `qty_ordered`, `total_amount_due`, `payment_terms`, `po_paid` | `supplier_id`, `product_id` | `po_number` + `item_no` + line order; re-import replaces all lines of each PO in the file |
| `rpt_receiving_report` | `po_number`, `receiving_no`, `supplier_name`, `supplier_ref_no`, `total_amt`, `receive_date`, `payment_terms`, `due_date` | `supplier_id` | `receiving_no`; upsert |
| `rpt_inventory_report` | `branch_name`, `age`, `category_name`, `brand_name`, `item_no`, `serial_no`, `description`, `po_type`, `sales_agent`, `on_hand`, `average_unit_cost`, `total_cost`, `average_price`, `total_price` | `as_of_date`, `product_id` | snapshot; re-import replaces all rows of the same `as_of_date` |
| `rpt_gp_report` | `branch_name`, `sales_date`, `sales_invoice_no`, `wr_no`, `category_name`, `product_id` → stored as **`product_code`**, `product_description`, `serial_no`, `unit_cost`, `unit_price`, `qty_sold`, `total_cost`, `total_amount_due`, `total_top_up`, `profit`, `salesman`, `receiving_no`, `receive_date`, `po_number`, `po_date`, `remarks`, `customer_name`, `cash`, `cheque`, `term`, `cc_digital_payment`, `unpaid_terms`, `validated_amt`, `validated_profit`, `payment_status`, `short_delivery`, `age` | `deal_ref`, `deal_id`, `catalog_product_id` | no key; re-import replaces all rows whose `sales_date` is in the file's range |
| `rpt_unpaid_dr` | `branch_name`, `customer_id` → stored as **`customer_code`**, `customer_name`, `status`, `sales_invoice_no`, `dr_no`, `sales_date`, `credit_term`, `due_date`, `credit_amount`, `paid_amount`, `unpaid_amount`, `salesman`, `remarks` | `deal_ref`, `deal_id`, `as_of_date` | `sales_invoice_no`; upsert. An invoice missing from a newer full export is marked settled, not deleted |
| `rpt_paid_dr` | `branch_name`, `customer_id` → **`customer_code`**, `customer_name`, `status`, `sales_invoice_no`, `dr_no`, `sales_date`, `credit_term`, `due_date`, `credit_amount`, `paid_amount`, `unpaid_amount`, `date_paid` (**month first**), `validated_amt`, `payment_mode`, `remarks`, `payment_status` | `deal_ref`, `deal_id` | `sales_invoice_no`; upsert |

**Two exceptions to "same name as the header",** both because the header would clash with a database convention: GP's `Product_ID` and the DR reports' `Customer_ID` hold codes (`SECAVR-0004`, `CU00004308`), not database ids, and a column ending in `_id` is read as a foreign key everywhere else in this codebase. They are stored as `product_code` and `customer_code`. The UI label stays `Product ID` / `Customer ID`.

UNPAID and PAID stay two tables, as in the company's process. The 63 partly paid DRs appear in both and join on `sales_invoice_no`.

## 7. Who imports

**Super admin only** imports, re-imports and deletes report data (permission `modules.manage`, which only `super_admin` holds).

- An import overwrites rows (snapshot and period replace), so it belongs with the role that can also restore a backup (`backups.manage`, super admin only, `spec/Backup/SPEC.md`).
- Before every import that writes rows, the system takes an automatic backup with a new trigger, `pre-import`, the same way a restore takes a `pre-restore` backup first. A bad import is then undone with one restore. New `rpt_*` tables are included in backups automatically: backups exclude only a fixed list of system tables.
- **Department heads and employees** of a mapped department see that report's data, the import history (who, when, file, counts) and the rejected rows with reasons. They do not import.
- This replaces, for report imports only, the ModuleRegistry rule that lets `records.create` with a department check import.

## 8. Decisions

| # | Decision | Status |
| --- | --- | --- |
| 1 | Storage: option D, one table per report | **Settled** 2026-12-22 |
| 2 | Who uses each report | **Settled**: §4, from the department interviews |
| 3 | Naming: company terms, Excel headers in snake case | **Settled**: §6 |
| 4 | Who imports | **Settled**: super admin only, with a pre-import backup (§7) |
| 5 | Imported history stays separate from live Bitrix24 deals; `deal_ref` only links them | Recommended, open |
| 6 | A weekly UNPAID export is the full list of what is still open (needed to mark invoices settled) | Open: confirm with Collection |
| 7 | Importing INVENTORY adds missing products, brands and categories to the live catalog | Open; default: no, read only |
| 8 | Does Accounting also pay suppliers, and so need RECEIVING-REPORT (due dates)? | Open: the interviews give it to Inventory only |

## 9. Delivery slices

Each slice follows the repo's SDD → TDD order (spec, failing feature tests, implementation) and is one PR.

| Slice | Scope | Fixes |
| --- | --- | --- |
| 0 | Settle the open items in §8, turn this plan into `spec/ModuleETL/SPEC.md` | n/a |
| 1 | **Extract:** `.xlsx` upload (add `openspout/openspout`, streaming, small), header row detection (first row matching the report's expected headers), header → snake case column names, sheet choice, Excel date cells → ISO, `datetime` field type, per-field date order (`dmy` / `mdy` / `iso`). | G1 G2 G3 G4 |
| 2 | **Batches and safety:** `import_batches` (file hash, report, as-of, counts, status, who), same-file re-upload warning, dry run, super-admin-only commit, `pre-import` backup. | G5 (part) |
| 3 | **Profiles + first reports:** profile contract, load rules, `report_departments` mapping and seeder, `rpt_unpaid_dr` and `rpt_paid_dr` for Accounting and Collection. First because it is the Accounting example and exercises upsert, settled invoices and the date-order fix. | G5 G6 G7 G8 |
| 4 | Inventory and Purchasing: `rpt_inventory_report`, `rpt_po_list`, `rpt_receiving_report`. | G6 G8 G9 |
| 5 | `rpt_gp_report` + link resolution (deal, product, supplier, PO ↔ RR ↔ sale) + a reconciliation endpoint listing unmatched keys. | G9 |
| 6 | Frontend: import wizard for super admins (upload → detected header and mapping preview → dry-run results with row errors → commit); report tabs in each mapped department's module; import history. (Same `api/` then `FeatureProvider.tsx` pattern as Order Tracking.) | n/a |

**Acceptance for the whole effort:** importing all six files as exported (no manual edits) loads every valid row into its report table. Totals match the files (Σ PO `total_amount_due`, Σ `unpaid_amount`, Σ GP `profit`). Importing the same files again changes no counts. Every rejected row is listed with a reason. A department sees exactly the reports §4 maps to it.

## 10. Risks

- **Silent wrong dates** (G3) are the worst failure: a profile must declare date order and the import must refuse a column whose values contradict it (a day part above 12 in a "dmy" column).
- **Report layout drift:** if iFixz renames a column, header matching fails loudly (good), but aliases must be maintained.
- **Partial windows:** reconciliation counts will always show unmatched keys across reports; the UI must explain this, not treat it as an error.
- **Sizes are small** (largest file 2,604 rows), so performance is not a concern for v1; queue the import only if files grow past ~20k rows.
