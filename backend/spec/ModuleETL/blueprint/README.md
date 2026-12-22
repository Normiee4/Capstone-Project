# Blueprint: department report modules (first run, 2026-12-22)

The setup that was built and tested in the browser on localhost: 11 native modules from the six iFixz Excel exports, one module per report per department (`../SPEC.md` §9). Repeat it on any database to get the same modules.

| File | Holds |
| --- | --- |
| `modules.json` | The 11 modules: name, `address_key`, department **by name**, aggregate record, fields with types and options, pipeline rules, and which CSV feeds it (`report`) |
| `prepare_csv.py` | Stopgap until ModuleETL slice 1: turns the six `.xlsx` files into CSVs today's import accepts (header row 4 → row 1, snake_case headers, ISO dates, month-first `Date_Paid`) |

## Steps

1. `python -I prepare_csv.py <folder with the six .xlsx> <out folder>` → `po_list.csv`, `receiving_report.csv`, `inventory_report.csv`, `gp_report.csv`, `unpaid_dr.csv`, `paid_dr.csv`.
2. Signed in as a super admin, for each entry of `modules.json`:
   1. Look up the department's id by `department` name (`GET /api/v1/departments`); ids differ between databases.
   2. `POST /api/v1/modules` with `module` plus that `department_id`.
   3. `PUT /api/v1/modules/{id}/pipeline-rules` with `{ "rules": rules }`.
   4. Optional dry run: `POST /api/v1/modules/{id}/pipeline/validate` with `import_file` = `<report>.csv`.
   5. `POST /api/v1/modules/{id}/import` with `import_file` = `<report>.csv`.
   The same works through the screens: Module registry → Register module, then the module's Pipeline rules and Records and import tabs.

## Result of the first run

Every file imported with 0 rejected rows and 0 duplicates.

| Department | Module | Rows |
| --- | --- | --- |
| Accounting | Unpaid DR / Paid DR / GP Report | 1,023 / 329 / 2,604 |
| Collection | Unpaid DR / Paid DR / GP Report | 1,023 / 329 / 2,604 |
| Purchasing | PO List / Inventory Report | 816 / 1,345 |
| Inventory | Receiving Report / PO List / Inventory Report | 488 / 816 / 1,345 |

Checked in the browser: Accounting Employee 1 sees only Accounting's three modules and all 1,023 Unpaid DR rows (ME-01).

## Known gaps found in this run

- The records list shows `branch_name` ("Makati") as each record's aggregate key: the import uses the first field, not the field named by `aggregate_record`. To fix in the spec (ME-17).
- Importing a file again duplicates it until `import_mode` (SPEC §3.1) is built. Import each file once.
- Lead CRM, Technical, Invoicing and Delivery have no report modules by design; their stages run on live deals in Order Tracking.
