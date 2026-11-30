# Deal-to-Cash BAM ETL — User Guide

## Overview
This ETL pipeline ingests raw Deal-to-Cash CSVs from `src/raw_data/`, cleans and normalizes dirty values, models Business Activity Monitoring (BAM) stages without rewriting prior stage records, quarantines invalid records into a Rejection Ledger, and loads clean outputs into SQLite and CSVs.

## Quick Start

### 1. Activate the Virtual Environment
In **Git Bash**:
```bash
cd ~/projects/Capstone-Project/etl
source .venv/Scripts/activate
```
In **PowerShell**:
```powershell
cd C:\Users\Norman\projects\Capstone-Project\etl
.venv\Scripts\Activate.ps1
```

### 2. Run the ETL Pipeline
```bash
python -m src.main
```
Optional flags:
- `--raw-dir <path>`: Path to raw CSV folder (default: `src/raw_data`)
- `--output-dir <path>`: Path to output folder (default: `output`)
- `--log-level DEBUG`: Verbose logging (`INFO`, `DEBUG`, `WARNING`)

### 3. Visualize the Results in Terminal
From the `etl` root or `etl/src`:
```bash
python -m src.view
# or from inside src/:
python view.py
```
`view.py` displays:
- **BAM Stage Funnel**: Percentage bar chart of deals reaching Stages 1–7.
- **BAM Deal Summary**: Per-deal current stage, completion status, and financial totals.
- **Validated Clean Tables**: Row counts and primary-key duplicate checks.
- **Rejection Ledger**: Breakdown of quarantined records by error category.

---

## Output Artifacts

| Output | Location | Purpose |
| :--- | :--- | :--- |
| SQLite BAM Warehouse | `output/bam_warehouse.db` | Queryable warehouse with clean tables, `bam_stage_events`, `bam_deal_summary`, and `rejection_ledger` |
| BAM Stage Events | `output/clean/bam_stage_events.csv` | Append-only event log (`1..7` stages per `deal_id`) |
| BAM Deal Summary | `output/clean/bam_deal_summary.csv` | Current-stage and financial summary per deal |
| Clean Stage Tables | `output/clean/<table>.csv` | Validated, normalized records for each of the 7 tables |
| Rejection Ledger | `output/ledger/rejection_ledger.csv` | Quarantined records with `rule_id`, `error_category`, `reason`, and `raw_record_json` |

---

## Understanding the Rejection Ledger
Every record that fails validation is excluded from the clean BAM outputs and logged in `rejection_ledger.csv` with its original CSV row number (`source_row`) and full JSON snapshot (`raw_record_json`):

- `ORPHAN_FOREIGN_KEY`: Child record references a `dealId`, `poNumber`, or `invoiceNumber` that does not exist or failed validation upstream.
- `MISSING_REQUIRED_FIELD`: Required identifier, key, or mandatory business field is blank/null.
- `INVALID_QUANTITY`: Item quantity is `<= 0` or unparseable.
- `TOTAL_MISMATCH`: Reported `total` does not match `quantity * unitPrice` (or `review.total` disagrees with `deal` total).
- `INVALID_ENUM` / `NEGATIVE_AMOUNT` / `PAYMENT_MISMATCH`: Out-of-domain enum values, negative monetary amounts, or `amount != paidAmount`.

---

## Configuration (`.env`)
Copy `.env.example` to `.env` if you want to override defaults via environment variables:
- `ETL_RAW_DATA_DIR` (default: `src/raw_data`)
- `ETL_OUTPUT_DIR` (default: `output`)
- `ETL_TARGET_DB` (default: `output/bam_warehouse.db`)
- `ETL_LOG_LEVEL` (default: `INFO`)
