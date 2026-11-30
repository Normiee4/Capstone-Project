# External Python ETL Service — Technical Specification

**Status:** Draft  
**Author:** Norman Enricko Bautista  
**Branch / PR:** `etl-pipeline/implementation-v1`  

---

## 1. Problem & Proposed Solution
* **Problem:** Organizations migrating legacy data during **Module Registration** (creating pocket systems such as an Inventory System in Laravel's Module Registry) or uploading data via **Manual File Imports** submit messy CSVs and inconsistent payloads—missing values (`N/A`, `-`, `null`), typos (`Cehck`, `Net3 0`), encoding mojibake (`â‚±`), mixed date/currency formats, duplicate rows, and broken foreign keys. Loading these directly into Laravel's application database corrupts operational tables or silently drops invalid records without auditability.
* **Proposed Solution:** Operate `etl/` as an **independent external Python service layer** outside the Laravel application. Laravel dispatches import jobs (both Manual File Imports and Module Registration migrations) to this service, which executes a deterministic **Extract → Clean → Transform → Validate → Load** pipeline and returns validated records alongside a traceable **Rejection Ledger** (`rejection_ledger.csv` / JSON). The existing 7 Deal-to-Cash BAM tables (`src/raw_data/*.csv`, `bam_warehouse.db`) serve as the reference and test suite.

---

## 2. Goals & Non-Goals (Scope)
* **Goals (In Scope):**
  * Clean, normalize, deduplicate, and validate dirty CSVs and external payloads before they enter Laravel's database.
  * Support both Laravel integration flows: **Manual File Imports** (into existing modules) and **Module Registration File Imports** (initial migration for new pocket systems like Inventory).
  * Quarantine every invalid record into a structured **Rejection Ledger** with `_source_row`, `rule_id`, `error_category`, `field_name`, `raw_value`, and `reason`.
  * Maintain idempotent stage-event handling (`INSERT OR IGNORE` on `event_id`) and zero primary-key duplicates across validated outputs.
  * Expose an external service boundary (CLI / HTTP API) decoupled from Laravel's PHP runtime.
* **Non-Goals (Out of Scope):**
  * Hosting Laravel UI/auth/RBAC or owning Laravel's primary application database migrations.
  * Silently mutating or dropping invalid records without logging them to the Rejection Ledger.
  * Replacing Laravel's Module Registry orchestration logic (Laravel remains the caller and source of truth for registered modules).

---

## 3. User Stories & Acceptance Criteria
* **US-1 (Manual File Import):** As a **module user**, I want to **upload CSV files through Laravel's Manual File Import feature**, so that **the external ETL service cleans, validates, and returns clean records for insertion into my module**.
  * *Acceptance Criteria:*
    * [ ] Given valid/dirty CSVs for a registered module, when Laravel dispatches an import to the ETL service, then normalized records are returned with zero primary-key duplicates.
    * [ ] Given rows with invalid enums, negative amounts, or missing required fields, when the ETL runs, then bad rows are excluded from clean output and recorded in the Rejection Ledger.
* **US-2 (Module Registration Migration):** As a **system admin**, I want to **import legacy CSVs while registering a new pocket system (e.g., Inventory System) in the Module Registry**, so that **the new module starts with clean, migrated data**.
  * *Acceptance Criteria:*
    * [ ] Given a `module` profile and migration CSVs, when the ETL runs during registration, then clean tables and a Rejection Ledger summary are produced for Laravel to persist.
    * [ ] Given missing or malformed CSVs, when the ETL is invoked, then it returns a structured schema/input error without crashing the Laravel registration flow.
* **US-3 (Auditability & Idempotency):** As an **operator or developer**, I want **every rejected row traced to its source row and re-runs to be idempotent**, so that **data quality issues can be fixed safely without duplicating records**.
  * *Acceptance Criteria:*
    * [x] Given `src/raw_data/*.csv` run twice through `run_pipeline()`, when `load_all()` executes, then the second run inserts `0` new `bam_stage_events`.
    * [x] Given a row failing validation, when quarantined, then `rejection_ledger` records `table_name`, `record_id`, `source_row`, `rule_id`, `error_category`, `field_name`, `raw_value`, and `reason`.

---

## 4. System Rules & Invariants

* **Data Integrity Rules:**
  * Primary keys must be normalized and deduplicated before validation; validated tables must have `0` PK duplicates.
  * `bam_stage_events` is append-only (`INSERT OR IGNORE` on `event_id`); prior stage records are never rewritten.
  * Missing required fields (`NULL_SENTINELS`: `""`, `"n/a"`, `"na"`, `"null"`, `"none"`, `"nan"`, `"-"`, `"--"`) or orphan foreign keys must quarantine the row to `rejection_ledger`—never silently drop it.
  * `_source_row` lineage must be preserved from Extract through Validate for rejection traceability, and stripped before clean CSV/SQLite export.
* **Architectural & Code Rules:**
  * `clean()` operates strictly **per-table, per-cell** (`src/clean/`); `transform()` operates **cross-table** (`src/transform/`).
  * Pure normalizers in `src/clean/normalizers.py` must have zero I/O or database side effects.
  * Use `from __future__ import annotations`, frozen `ETLConfig` dataclasses (`@dataclass(frozen=True)`), and declarative mappings (`_TABLE_CLEANERS`, `STAGE_DEFINITIONS`) over branching `if/elif` chains.
  * All runtime paths and service credentials must be injected via environment variables (`ETLConfig.from_env()`), never hardcoded.
* **Operational Constraints:**
  * External service runs isolated per `run_id` (separate temp input/output directories) so concurrent Laravel imports never collide.
  * Raw CSVs must be read as strings (`keep_default_na=False`) to prevent premature type coercion (e.g., preserving leading zeros in IDs) and mojibake (`â‚±`) must be repaired on read.

---

## 5. Architecture, Schema & Interfaces

### 5.1 Data Flow
1. **Extract / Input (`src/extract/reader.py`):** Reads raw CSVs (`read_all()`, `read_table()`) as strings, repairs encoding artifacts, and attaches `_source_row`. *(Planned: JSON/upload adapter for HTTP service requests.)*
2. **Clean (`src/clean/cleaner.py`, `normalizers.py`):** Normalizes nulls, IDs, fuzzy enum typos (`match_canonical()`), currency, multi-format dates, and free-text item descriptions (`parse_item_description()`), then deduplicates exact and PK duplicates.
3. **Transform (`src/transform/bam.py`):** Resolves cross-table links (`PO -> Deal`, `Invoice -> Deal`) and builds append-only `bam_stage_events` + `bam_deal_summary` projections.
4. **Validate (`src/validate/validator.py`):** Runs stage-ordered schema, math (`total == quantity * unitPrice`), enum, and FK checks; quarantines failures to `rejection_ledger` and re-projects clean outputs.
5. **Load / Output (`src/load/loader.py`):** Exports `output/clean/*.csv`, `output/ledger/rejection_ledger.csv`, and loads SQLite (`output/bam_warehouse.db`). *(Planned: generate structured JSON outputs—`clean_tables`, `inferred_schema` preserving native column names, and `rejection_ledger`—both as `output/json/*.json` artifacts and as HTTP response/callback payloads for Laravel.)*

### 5.2 Data Models & Schema
Defined in [`src/schemas/models.py`](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/schemas/models.py) using Pydantic v2:

**Core Reference Models (7 Tables):** `DealRecord`, `ReviewRecord`, `PurchaseOrderRecord`, `ReceivingReportRecord`, `InvoiceRecord`, `DeliveryRecord`, `PaymentRecord`.

**`bam_stage_events` (Append-Only Event Log):**
| Column / Field | Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `event_id` | `TEXT` | `PRIMARY KEY, NOT NULL` | Deterministic event identifier |
| `deal_id` | `TEXT` | `NOT NULL` | Parent Deal identifier |
| `stage_order` | `INTEGER` | `NOT NULL, CHECK (1..7)` | Canonical stage sequence |
| `stage_name` | `TEXT` | `NOT NULL` | e.g., `DEAL_CREATED`, `PO_ISSUED` |
| `source_table` | `TEXT` | `NOT NULL` | Originating table name |
| `entity_id` | `TEXT` | `NOT NULL` | Record PK in `source_table` |
| `status` | `TEXT` | `NULL` | Normalized stage status |
| `event_date` | `TEXT` | `NULL` | ISO-8601 date string |
| `amount` | `REAL` | `NULL` | Stage monetary amount |
| `details_json` | `TEXT` | `NOT NULL` | Serialized stage payload |

**`rejection_ledger` (Quarantine Log — `RejectionRecord`):**
| Column / Field | Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `table_name` | `TEXT` | `NOT NULL` | Source table of rejected row |
| `record_id` | `TEXT` | `NOT NULL` | Primary/entity ID of record |
| `source_row` | `INTEGER` | `NULL` | 1-based row number in raw CSV |
| `rule_id` | `TEXT` | `NOT NULL` | Validation rule identifier |
| `error_category` | `TEXT` | `NOT NULL` | e.g., `ORPHAN_FOREIGN_KEY`, `TOTAL_MISMATCH` |
| `field_name` | `TEXT` | `NOT NULL` | Failing column name |
| `raw_value` | `TEXT` | `NULL` | Original offending value |
| `reason` | `TEXT` | `NOT NULL` | Human-readable failure reason |
| `detected_at` | `DATETIME` | `NOT NULL` | UTC/ISO detection timestamp |
| `raw_record_json` | `TEXT` | `NOT NULL` | Full JSON snapshot of raw row |

### 5.3 Interfaces & Contracts
* **CLI Entrypoint:**
  ```powershell
  python -m src.main --raw-dir src/raw_data --output-dir output --log-level INFO
  ```
* **Pipeline Function Signature ([`src/pipeline.py`](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/pipeline.py)):**
  ```python
  def run_pipeline(config: ETLConfig | None = None) -> PipelineResult:
  ```
* **Planned External Service & JSON Output Contract:**
  * `POST /etl/run` (multipart CSV upload + `module`, `run_id`) → returns `200 OK` JSON with:
    * `clean_tables`: cleaned records preserving native column names for flexible `module_records` storage.
    * `inferred_schema`: detected column names, inferred types, and candidate `record_key` fields for Module Registry setup.
    * `rejection_ledger`: quarantined rows with `source_row`, `error_category`, `field_name`, and `reason`.
    * `load_summary`: row counts and artifact paths (including generated `output/json/*.json` files).
* **Error Contract:** Missing required files/columns fail fast with structured error details; row-level validation failures are quarantined to `rejection_ledger` without halting valid rows.

---

## 6. Edge Cases & Failure Modes
* **Empty Input:** Empty DataFrames or 0-row CSVs exit cleanly without crashing, returning empty clean outputs and `0` rejections.
* **Malformed / Corrupt Records:** Mojibake (`â‚±`), word numbers (`"two"` → `2`), and typos (`Cehck` → `Check`) are repaired in `clean()`; unrecoverable rows are quarantined in `rejection_ledger` with `raw_record_json` while valid rows proceed.
* **Upstream Cascade Failures:** If a parent `Deal` or `PO` fails validation, downstream child records (`receiving_reports`, `invoices`, `deliveries`, `payments`) are caught and quarantined as `ORPHAN_FOREIGN_KEY`.
* **Re-runs (Idempotency):** Running `run_pipeline()` twice on the same dataset produces `events_inserted == 0` on the second run and identical `bam_deal_summary` state.
* **Concurrent Laravel Imports:** Planned `run_id`-scoped working directories prevent file collisions across simultaneous Manual File Imports and Module Registration runs.

---

## 7. TDD Test Plan (Write Tests Before Implementation)
Follow the **Red -> Green -> Refactor** cycle for every new module profile, validator, or service endpoint.

### 7.1 Unit Tests (`tests/test_clean.py` + upcoming `tests/test_service.py`)
| Test ID | Target Unit | Input / Scenario | Expected Assertion (Green State) | Status |
| :--- | :--- | :--- | :--- | :--- |
| `UT-01` | `clean_null()` / `NULL_SENTINELS` | `"N/A"`, `"-"`, `"null"`, `""` | Normalized to `None` | Done |
| `UT-02` | `match_canonical()` | `"Cehck"`, `"Net3 0"` | Normalized to `"Check"`, `"Net 30"` | Done |
| `UT-03` | `parse_item_description()` | Free-text item + `"two"` quantity | Extracts canonical item name, `quantity=2`, `unit_price` | Done |
| `UT-04` | `clean_table()` | Exact + primary-key duplicate rows | Deduplicates cleanly and reports `clean_stats` | Done |
| `UT-05` | `ModuleProfile` registry | Unknown `--module` name | Raises `ValueError` with supported modules | Planned |

### 7.2 Integration & E2E Tests (`tests/test_pipeline.py` + upcoming `tests/test_service.py`)
| Test ID | Workflow | Setup & Action | Expected Assertion (Green State) | Status |
| :--- | :--- | :--- | :--- | :--- |
| `IT-01` | Full Pipeline (Idempotency) | Run `run_pipeline()` twice on `src/raw_data` in `tmp_path` | Run 1 inserts BAM events; Run 2 has `events_inserted == 0` | Done |
| `IT-02` | Rejection Ledger | Inspect `rejection_ledger` from `src/raw_data` run | Quarantines invalid rows with `error_category` & `source_row`; `0` PK dupes in clean tables | Done |
| `IT-03` | External HTTP Service | `POST /etl/run` with CSVs + `module` | Returns `200 OK` JSON with clean records & `rejection_ledger` | Planned |

---

## 8. Phased Implementation Plan

* **Phase 1: Core Deal-to-Cash Reference Pipeline (Completed)**
  * [x] Modular `src/` layout (`extract`, `clean`, `transform`, `validate`, `load`, `schemas`).
  * [x] `tests/test_clean.py` and `tests/test_pipeline.py` passing (`pytest`).
* **Phase 2: Module Profile Registry (`--module`)**
  * [ ] Write failing unit tests (`UT-05`) for module profile lookup (Red).
  * [ ] Refactor `src/config.py` and `src/pipeline.py` to support pluggable module profiles (keeping `deal_to_cash` as default reference suite) while adding the first target pocket module (e.g., `inventory`) (Green).
* **Phase 3: External HTTP Service Layer (`src/server.py`)**
  * [ ] Write failing integration tests (`IT-03`) for `POST /etl/run` with `run_id`-isolated temp workspaces (Red).
  * [ ] Implement FastAPI endpoint (`src/server.py`) and structured JSON response (`clean_tables`, `rejection_ledger`, `load_summary`) (Green).
* **Phase 4: Laravel Wiring (Manual Import & Module Registration)**
  * [ ] Wire Laravel's Manual File Import and Module Registry registration jobs to call `POST /etl/run` and persist returned clean records + `etl_rejection_ledger`.

---

## 9. Success Criteria & Definition of Done
* **Functional Completeness:**
  * [x] Reference suite (`deal_to_cash`) passes all `test_clean.py` and `test_pipeline.py` assertions.
  * [ ] `US-1` (Manual File Import) and `US-2` (Module Registration Import) verified end-to-end between Laravel and the external Python ETL service.
* **Performance & Reliability Benchmarks:**
  * [x] Zero duplicate `bam_stage_events` or primary keys across consecutive re-runs.
  * [ ] Concurrent `run_id` imports execute in isolated directories with zero cross-request interference.
* **Code & Documentation Quality:**
  * [x] [`dev-docs-guide.md`](file:///C:/Users/Norman/projects/Capstone-Project/etl/dev-docs-guide.md), [`user-guide.md`](file:///C:/Users/Norman/projects/Capstone-Project/etl/user-guide.md), and [`SPEC.md`](file:///C:/Users/Norman/projects/Capstone-Project/etl/SPEC.md) accurately reflect the external service architecture.
  * [ ] Full `pytest` suite passes with 0 errors after Phase 2–3 changes.
