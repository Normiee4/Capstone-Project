# Deal-to-Cash BAM ETL — Developer Docs Guide

## Architecture Overview

The ETL pipeline operates as an **independent external Python service** separate from the Laravel backend. It runs a 5-stage modular design to clean, transform, validate, and load incoming migration CSVs or external integration payloads (with the 7 Deal-to-Cash BAM tables serving as the reference/test suite):

```text
raw_data/*.csv
   │
   ▼  1. Extract  (src/extract/reader.py)
Raw DataFrames (+ _source_row lineage)
   │
   ▼  2. Clean    (src/clean/cleaner.py, normalizers.py)
Normalized DataFrames (nulls, IDs, typos, dates, currency, dedup)
   │
   ▼  3. Transform (src/transform/bam.py)
Append-only bam_stage_events + bam_deal_summary projection
   │
   ▼  4. Validate (src/validate/validator.py)
Valid Stage Tables + Refreshed BAM Outputs + Rejection Ledger
   │
   ▼  5. Load     (src/load/loader.py)
SQLite (output/bam_warehouse.db) + Clean CSVs + Ledger CSV
```

---

## Module Reference

| Module | Responsibility | Key Entrypoints |
| :--- | :--- | :--- |
| [src/config.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/config.py) | `ETLConfig`, `STAGE_DEFINITIONS`, `ITEMS_CATALOG`, canonical enums, `NULL_SENTINELS` | `ETLConfig.from_env()` |
| [src/schemas/models.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/schemas/models.py) | Pydantic v2 contracts for all 7 tables, `BamStageEvent`, `BamDealSummary`, `RejectionRecord` | `DealRecord`, `BamStageEvent` |
| [src/extract/reader.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/extract/reader.py) | Reads all 7 CSVs as strings (`keep_default_na=False`), repairs `â‚±` mojibake, adds `_source_row` | `read_all()`, `read_table()` |
| [src/clean/normalizers.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/clean/normalizers.py) | Pure helpers for nulls, IDs, fuzzy typo matching, currency, multi-format dates, and free-text item parsing | `parse_item_description()`, `match_canonical()` |
| [src/clean/cleaner.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/clean/cleaner.py) | Declarative `_TABLE_CLEANERS` mapping, item enrichment, exact + PK deduplication | `clean_all()`, `clean_table()` |
| [src/transform/bam.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/transform/bam.py) | Resolves `dealId` across stages (`PO -> Deal`, `Invoice -> Deal`) and builds `bam_stage_events` + `bam_deal_summary` | `transform_all()`, `build_bam_outputs()` |
| [src/validate/validator.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/validate/validator.py) | Stage-ordered schema, math, and FK validation; builds `rejection_ledger` and re-projects clean BAM outputs | `validate_all()`, `validate_table()` |
| [src/load/loader.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/load/loader.py) | Exports CSVs and loads SQLite using `INSERT OR IGNORE` for `bam_stage_events` | `load_all()` |
| [src/pipeline.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/pipeline.py) | Orchestrates Extract → Clean → Transform → Validate → Load | `run_pipeline()` |
| [src/report.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/report.py) | Formats tabular CLI summary report | `format_report()` |

---

## Key Design Decisions

### Why `clean()` and `transform()` are separate
- **`clean()`** operates **per table, per cell**: it standardizes formatting, fixes typos (`Cehck` → `Check`, `Net3 0` → `Net 30`), converts word numbers (`"two"` → `2`), and removes duplicates.
- **`transform()`** operates **across tables**: it links child entities (`receiving_reports` via `poNumber`, `deliveries`/`payments` via `invoiceNumber`) back to `dealId` and models the lifecycle as immutable stage events.

### How BAM avoids rewriting records on new stages
Instead of updating a single wide row per deal every time a new stage arrives, `bam_stage_events` stores one row per `(deal_id, stage_name, entity_id)` with `event_id` as `PRIMARY KEY`. In `src/load/loader.py`, SQLite writes use:
```sql
INSERT OR IGNORE INTO bam_stage_events (...) VALUES (...)
```
Existing stage records are never modified; new stages simply append new rows, and `bam_deal_summary` projects the latest state.

---

## Extending the Pipeline
1. **Add a new enum or catalog item**: Update `ITEMS_CATALOG` or `CANONICAL_*` in [src/config.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/config.py).
2. **Add a new column cleaner**: Add the column callable to `_TABLE_CLEANERS` in [src/clean/cleaner.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/clean/cleaner.py).
3. **Add a new validation rule**: Add the check in `validate_table()` in [src/validate/validator.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/validate/validator.py) using `_make_rejection(...)`.
4. **Connect a new downstream target (e.g., PostgreSQL / API)**: Add a target writer in [src/load/loader.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/src/load/loader.py) consuming `validated["valid_tables"]` and `validated["bam_stage_events"]`.

---

## Running Tests
```bash
pytest
```
- [tests/test_clean.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/tests/test_clean.py): Unit tests for null sentinels, ID normalization, typo matching, currency/date parsing, item text extraction, and deduplication.
- [tests/test_pipeline.py](file:///C:/Users/Norman/projects/Capstone-Project/etl/tests/test_pipeline.py): End-to-end test on `src/raw_data` verifying deduplication, Rejection Ledger categories, BAM event uniqueness, and idempotent (`events_inserted == 0`) re-loading.
