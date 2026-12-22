# Module ETL Specification (v1)

- **Status:** `Draft` (ME-01 to ME-03 `Implemented`)
- **Module / Domain:** `ModuleRegistry` (Zentra iPaaS), extension
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)
- **Extends:** `ModuleRegistry/SPEC.md`. Where this file and that one differ, this file wins. Evidence and data profiling are in [PLAN.md](PLAN.md).

---

## 1. Problem & Solution

- **Problem:** Departments run on Excel reports exported from iFixz's current system (PO list, receiving, inventory, gross profit, unpaid and paid DRs). The module import accepts only CSV with the header on row 1, reads every slash date day first, saves a re-imported file twice, and shows employees only records assigned to them, so imported report rows are invisible to employees.
- **Solution:** Keep modules fully dynamic, one native module per report per department, configured on screen by a super admin. Extend the existing import so these reports load as exported: `.xlsx`, header found below title rows, dates with time, day-first or month-first per field, and a per-module re-import mode. Employees see every record of their department's modules. Only a super admin imports, after an automatic backup.
- **Use Case:** A super admin creates the module "Unpaid DR" for Accounting, previews `UPAID.xlsx` to get its fields, saves the fields and pipeline rules, runs a dry run, then imports. Every Accounting head and employee sees the rows. Next week's export is imported the same way and replaces or updates rows instead of duplicating them.

No table is generated per module. Records stay JSON payloads in `module_records` (ModuleRegistry SPEC §6). A report used by two departments is two modules, one per department (§9).

---

## 2. User Stories

1. As a `super_admin`, I want to upload an `.xlsx` or `.csv` report as exported, title rows included, so that nobody edits files before import.
2. As a `super_admin`, I want a preview of a file's header and sample values with a suggested field type per column, so that I can create a module's fields without typing 30 names by hand.
3. As a `super_admin`, I want to set whether a date field is day first or month first, so that `11/03/2026` is saved as the date the report meant.
4. As a `super_admin`, I want to choose per module how a re-import behaves, so that weekly exports never duplicate rows.
5. As a `super_admin`, I want a backup taken before every import, so that a bad import is undone with one restore.
6. As a `dept_head` or `employee`, I want to see every record in my department's modules, so that the whole department works from the same report. (Implemented)

---

## 3. Data Model & Schema

### `modules`: new columns
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `import_mode` | `enum('append', 'upsert', 'replace_all', 'replace_period')` | default `'append'` | `append` is today's behaviour. See §3.1 |
| `import_key` | `string(100)` | nullable | A `field_name` of the module. Required for `upsert` (any field type) and `replace_period` (a `date` or `datetime` field) |

### `module_fields`: changed and new columns
| Column | Type | Constraints / Default | Notes |
| --- | --- | --- | --- |
| `field_type` | enum gains `'datetime'` | | Saved as `YYYY-MM-DD HH:MM:SS`. A date without a time gets `00:00:00` |
| `date_order` | `enum('dmy', 'mdy')` | nullable | Only for `date` and `datetime`. `null` means `dmy` (today's behaviour). Applies to slash dates only; ISO dates and Excel date cells are read as they are |

### 3.1 Import modes
Only records with `source = 'import'` are ever updated or removed by an import. Records created by hand, by the API or by a sync are never touched. The whole import runs in one transaction: if no row is valid, nothing is removed and the response is `422`.

| Mode | Effect of an import | Fits |
| --- | --- | --- |
| `append` | Inserts every valid row (today) | one-off migrations |
| `upsert` | A row whose `import_key` value matches an existing imported record replaces that record's payload; other rows are inserted. Two rows with the same key in one file: the second is rejected with a reason | receiving report (`receiving_no`), paid DR (`sales_invoice_no`) |
| `replace_all` | Removes all imported records of the module, then inserts the valid rows | snapshots: inventory report, unpaid DR when the export is the full open list |
| `replace_period` | Removes imported records whose `import_key` date lies between the earliest and latest date in the file's valid rows, then inserts the valid rows | period reports: GP (`sales_date`), PO list (`request_date`) |

`import_mode` and `import_key` are set when creating or updating a module. `import_key` must name an existing field of the right type (`422` otherwise).

---

## 4. Roles, Permissions & Authorization

| Role | Action | Scope | Notes |
| --- | --- | --- | --- |
| `super_admin` | `modules.manage`: create, configure, preview, validate and import | `all` | Only role that imports |
| `dept_head` | `records.view` | `department` | Unchanged |
| `employee` | `records.view` | `department` | **Changed from `own`.** Sees every record of their department's modules, including Bitrix24 deal records: they are read-only copies of Bitrix24. Create, update and archive stay `own` |

### Guardrails
- `POST /modules/{module}/import` requires `can:modules.manage`. The ModuleRegistry rule that also lets `records.create` with a department check import is removed.
- `POST /modules/{module}/pipeline/validate` (dry run) keeps its current access.
- Before an import writes anything, `BackupService::create('pre-import')` runs. If the backup fails, the import is not run (`503` with the reason). A backup or restore already running returns `409`, as in `Backup/SPEC.md`.

---

## 5. API Endpoints & Contracts

All under `/api/v1`, `auth:sanctum`, `user.active`.

| Method | Endpoint | Auth / Middleware | Request | Response |
| --- | --- | --- | --- | --- |
| `POST` | `/modules/file-preview` | `can:modules.manage` | multipart `file` (`.xlsx`, `.csv`, max 20 MB) | `200` `{ header_row, columns: [{ header, field_name, suggested_type, date_order, samples[3] }], row_count }` |
| `POST` | `/modules` / `PUT /modules/{module}` | `can:modules.manage` | adds `import_mode`, `import_key`, `fields.*.date_order`, `field_type: datetime`; `import_file` accepts `xlsx` | as today |
| `POST` | `/modules/{module}/pipeline/validate` | as today | `import_file` accepts `xlsx` | as today |
| `POST` | `/modules/{module}/import` | `can:modules.manage` | `import_file` accepts `xlsx` | `201` adds `updated_count`, `removed_count`, `backup` (id) |
| `GET` | `/modules/{module}/records` | `can:records.view` + department check | | employees get all records of the module (Implemented) |

### 5.1 Reading a file
- **Formats:** `.csv`, `.txt` as today; `.xlsx` through `openspout/openspout` (streamed). First sheet only.
- **Header row:** the first row, within the first 20, in which at least half of the non-empty cells match a field of the module. For `file-preview`, which has no module yet, it is the first row with at least 3 non-empty text cells followed by a non-empty row. No match: `422` "Header row not found".
- **Header matching:** headers and field names are compared after lowercasing and turning every run of characters other than letters and digits into `_`, trimmed of `_`. So `Sales_Invoice_No`, `sales invoice no` and `SALES-INVOICE-NO` all match the field `sales_invoice_no`. `file-preview` suggests `field_name` in that form.
- **Cells:** an Excel date cell becomes `YYYY-MM-DD HH:MM:SS`. Numbers become plain decimal strings. Everything then goes through the existing cleaning.
- **Blank rows** are skipped.

### 5.2 Cleaning additions
- `date` and `datetime` accept `YYYY-MM-DD HH:MM[:SS]` and slash dates with an optional time. `date` drops the time.
- With `date_order = 'mdy'`, slash dates are read month first. A value impossible in the field's order (a month above 12) is rejected with a reason, never read the other way.
- A date in the year 1900 is treated as empty (an Excel placeholder, seen in GP `PO_Date`).
- `file-preview` suggests `date_order = 'mdy'` when a column's second part goes above 12 and the first never does, and `dmy` in the opposite case; otherwise `null`.
- `suggested_type` rules: all samples parse as dates → `date` or `datetime` (any with a time); all numeric with at least one decimal → `amount`; all integers → `int`; at most 12 distinct values in a column of at least 20 rows → `status` with those values; otherwise `text`.

---

## 6. Implementation Plan

1. **Data Layer:** migration for `modules.import_mode`, `modules.import_key`, `module_fields.date_order`, `field_type` gains `datetime`. Update `PermissionSeeder` (`employee` `records.view` → `department`; done).
2. **Application Layer:** `SpreadsheetReader` (csv + xlsx, header row detection, header matching) replaces `PipelineValidationService::parseCsv` at its two callers. `RecordCleaningService` gains `datetime`, `date_order`, the 1900 rule. `ModuleRecordService::import` applies `import_mode`. `ModuleFilePreviewService` builds the preview.
3. **Authorization:** import route to `can:modules.manage` only; pre-import backup in the controller.
4. **HTTP Layer:** form requests accept `xlsx`, `import_mode`, `import_key`, `date_order`, `datetime`; `file-preview` route.
5. **Frontend** (separate slice, `api/` then `FeatureProvider.tsx`): file preview to fields, import mode picker, dry run, import result with backup id.

---

## 7. Rules & Methodology

- **20/80 Principle:** no generated tables, no sharing between departments, no "one upload into several modules" (possible later), one sheet per file.
- **Dependency:** `openspout/openspout` only; it streams and has no other dependencies.
- **SDD -> TDD Order:** this spec, then failing feature tests per acceptance item, then implementation.

---

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [x] **ME-01** An employee lists every record of a module in their department, not only their own.
- [x] **ME-02** An employee still cannot update or archive a teammate's record.
- [x] **ME-03** A user of another department still gets `403` on the module's records.
- [ ] **ME-04** An `.xlsx` with three title rows above the header imports; the header row is found and headers match fields regardless of case, spaces and symbols.
- [ ] **ME-05** A file with no recognisable header returns `422` and saves nothing.
- [ ] **ME-06** Excel date cells and `YYYY-MM-DD HH:MM:SS` text are saved correctly for `date` and `datetime` fields.
- [ ] **ME-07** With `date_order = 'mdy'`, `11/03/2026` is saved as `2026-11-03` and `11/27/2026` as `2026-11-27`; `27/11/2026` is rejected. With `dmy` or `null`, behaviour is as today.
- [ ] **ME-08** A 1900 date becomes empty (rejected only if the field is required).
- [ ] **ME-09** `upsert`: importing the same file twice leaves the record count unchanged and updates changed payloads; a repeated key in one file is rejected.
- [ ] **ME-10** `replace_all`: a second import leaves only the second file's rows; manual records survive.
- [ ] **ME-11** `replace_period`: only imported records inside the file's date range are replaced; older ones survive.
- [ ] **ME-12** A file with no valid rows returns `422` and removes nothing, in every mode.
- [ ] **ME-13** `import_key` naming a missing field, or a non-date field for `replace_period`, returns `422`.
- [ ] **ME-14** Only `super_admin` can import (`403` for `dept_head` and `employee`); a `pre-import` backup exists after a successful import; a failed backup stops the import.
- [ ] **ME-15** `file-preview` returns the header row, `snake_case` field names, a suggested type per column and `mdy` for a month-first date column.
- [ ] **ME-16** The six iFixz files in `PLAN.md` import unedited into the modules of §9 with totals equal to the files.
- [ ] **ME-17** An imported record's `aggregate_key` is the value of the field whose name matches the module's `aggregate_record` (compared as in §5.1), so a Paid DR record shows its `sales_invoice_no`. Today it falls back to the first field (found in the first run: every record showed "Makati").

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).

---

## 9. Initial module setup (configuration, not code)

Created on screen by a super admin; the first run's exact definitions are in [blueprint/](blueprint/README.md). Departments per report come from the team's interviews with each department. A report used by two departments is two modules.

| # | Module | Department | File | `import_mode` | `import_key` | Date fields `mdy` |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Unpaid DR | Accounting | UPAID | `replace_all`* | | |
| 2 | Paid DR | Accounting | PAID | `upsert` | `sales_invoice_no` | `date_paid` |
| 3 | GP Report | Accounting | GP-REPORT | `replace_period` | `sales_date` | |
| 4 | Unpaid DR | Collection | UPAID | `replace_all`* | | |
| 5 | Paid DR | Collection | PAID | `upsert` | `sales_invoice_no` | `date_paid` |
| 6 | GP Report | Collection | GP-REPORT | `replace_period` | `sales_date` | |
| 7 | PO List | Purchasing | PO-LIST | `replace_period` | `request_date` | |
| 8 | Inventory Report | Purchasing | INVENTORY-REPORT | `replace_all` | | |
| 9 | Receiving Report | Inventory | RECEIVING-REPORT | `upsert` | `receiving_no` | |
| 10 | PO List | Inventory | PO-LIST | `replace_period` | `request_date` | |
| 11 | Inventory Report | Inventory | INVENTORY-REPORT | `replace_all` | | |

\* `replace_all` if Collection confirms the UNPAID export is always the full list of open DRs; otherwise `upsert` on `sales_invoice_no`.

`address_key` must be unique, so it carries the department: `accounting-unpaid-dr`, `collection-unpaid-dr`, and so on. Lead CRM keeps the existing Bitrix24 deal module. Technical, Invoicing and Delivery have no report modules.
