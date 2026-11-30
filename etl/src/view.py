"""Terminal visualizer for the Deal-to-Cash BAM ETL warehouse outputs."""

from __future__ import annotations

import sqlite3
import sys
from pathlib import Path

# Allow running directly as `python view.py` from inside `src/`
_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

import pandas as pd

from src.config import ETLConfig, STAGE_DEFINITIONS, TABLE_NAMES
from src.pipeline import run_pipeline

pd.set_option("display.width", 220)
pd.set_option("display.max_columns", None)


def _print_stage_funnel(events_df: pd.DataFrame, total_deals: int) -> None:
    print("\n=== BAM Stage Funnel (Deals Reaching Each Stage) ===")
    if events_df.empty or total_deals == 0:
        print("No BAM stage events available.")
        return

    counts = (
        events_df.groupby(["stage_order", "stage_name"])["deal_id"]
        .nunique()
        .reset_index(name="deals")
        .sort_values("stage_order")
    )
    bar_width = 30
    for _, row in counts.iterrows():
        deals = int(row["deals"])
        pct = (deals / total_deals) * 100
        filled = int((deals / total_deals) * bar_width)
        bar = "#" * filled + "-" * (bar_width - filled)
        print(
            f"  Stage {int(row['stage_order'])} {row['stage_name']:<18} [{bar}] {deals:>2}/{total_deals} ({pct:5.1f}%)"
        )


def view_warehouse(db_path: Path | None = None) -> None:
    """Display BAM stage funnel, deal summary, clean tables, and rejection ledger."""
    cfg = ETLConfig.from_env()
    target_db = db_path or cfg.target_db

    if not target_db.exists():
        print(f"Warehouse not found at {target_db}; running ETL pipeline first...")
        run_pipeline(cfg)

    with sqlite3.connect(target_db) as conn:
        events_df = pd.read_sql_query("SELECT * FROM bam_stage_events", conn)
        summary_df = pd.read_sql_query("SELECT * FROM bam_deal_summary", conn)
        ledger_df = pd.read_sql_query("SELECT * FROM rejection_ledger", conn)

        _print_stage_funnel(events_df, len(summary_df))

        print(f"\n=== BAM Deal Summary ({len(summary_df)} deals, showing first 10) ===")
        cols = [
            "deal_id",
            "client_id",
            "current_stage_order",
            "current_stage_name",
            "stage_count",
            "is_complete",
            "invoiced_total",
            "paid_amount",
            "unpaid_amount",
        ]
        print(summary_df[cols].head(10).to_string(index=False))

        print("\n=== Validated Clean Tables ===")
        for name in TABLE_NAMES:
            df = pd.read_sql_query(f"SELECT * FROM {name}", conn)
            pk = STAGE_DEFINITIONS[name][2]
            dupes = int(df.duplicated(subset=[pk]).sum()) if pk in df.columns else 0
            print(f"  - {name:<20} {len(df):>3} valid rows | PK dupes: {dupes}")

        print(f"\n=== Rejection Ledger ({len(ledger_df)} entries) ===")
        if not ledger_df.empty:
            print(ledger_df["error_category"].value_counts().to_string())
            print("\nSample rejected records:")
            sample_cols = ["table_name", "record_id", "error_category", "field_name", "raw_value", "reason"]
            print(ledger_df[sample_cols].head(10).to_string(index=False))


if __name__ == "__main__":
    view_warehouse()
