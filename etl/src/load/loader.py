"""Load validated tables, append-only BAM stage events, and rejection ledger to SQLite and CSV."""

from __future__ import annotations

import logging
import sqlite3
from datetime import date
from pathlib import Path
from typing import Any

import pandas as pd

from src.config import ETLConfig

logger = logging.getLogger(__name__)


def _prepare_for_export(df: pd.DataFrame) -> pd.DataFrame:
    """Drop internal lineage columns and convert date objects to ISO strings."""
    if df.empty:
        return df.copy()
    out = df.drop(columns=["_source_row"], errors="ignore").copy()
    for col in out.columns:
        out[col] = out[col].map(lambda v: v.isoformat() if isinstance(v, date) else v)
    return out


def _append_stage_events_sqlite(conn: sqlite3.Connection, events_df: pd.DataFrame) -> int:
    """Insert BAM stage events using INSERT OR IGNORE so prior stage records are never rewritten."""
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS bam_stage_events (
            event_id TEXT PRIMARY KEY,
            deal_id TEXT NOT NULL,
            stage_order INTEGER NOT NULL,
            stage_name TEXT NOT NULL,
            source_table TEXT NOT NULL,
            entity_id TEXT NOT NULL,
            status TEXT,
            event_date TEXT,
            amount REAL,
            details_json TEXT NOT NULL
        )
        """
    )
    if events_df.empty:
        return 0

    rows = [
        (
            row["event_id"],
            row["deal_id"],
            int(row["stage_order"]),
            row["stage_name"],
            row["source_table"],
            row["entity_id"],
            None if pd.isna(row["status"]) else str(row["status"]),
            None if pd.isna(row["event_date"]) else str(row["event_date"]),
            None if pd.isna(row["amount"]) else float(row["amount"]),
            row["details_json"],
        )
        for _, row in events_df.iterrows()
    ]
    before = conn.total_changes
    conn.executemany(
        """
        INSERT OR IGNORE INTO bam_stage_events (
            event_id, deal_id, stage_order, stage_name, source_table,
            entity_id, status, event_date, amount, details_json
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        rows,
    )
    conn.commit()
    return conn.total_changes - before


def load_all(validated: dict[str, Any], config: ETLConfig) -> dict[str, Any]:
    """Persist validated clean tables, BAM stage outputs, and rejection ledger."""
    clean_dir = config.output_dir / "clean"
    ledger_dir = config.output_dir / "ledger"
    clean_dir.mkdir(parents=True, exist_ok=True)
    ledger_dir.mkdir(parents=True, exist_ok=True)
    config.target_db.parent.mkdir(parents=True, exist_ok=True)

    valid_tables: dict[str, pd.DataFrame] = validated["valid_tables"]
    bam_events: pd.DataFrame = validated["bam_stage_events"]
    bam_summary: pd.DataFrame = validated["bam_deal_summary"]
    ledger_df: pd.DataFrame = validated["rejection_ledger"]

    exported_files: dict[str, Path] = {}

    # 1. Export clean CSVs
    for table_name, df in valid_tables.items():
        export_df = _prepare_for_export(df)
        csv_path = clean_dir / f"{table_name}.csv"
        export_df.to_csv(csv_path, index=False)
        exported_files[table_name] = csv_path

    # 2. Export BAM stage events & deal summary CSVs
    events_export = _prepare_for_export(bam_events)
    events_path = clean_dir / "bam_stage_events.csv"
    events_export.to_csv(events_path, index=False)
    exported_files["bam_stage_events"] = events_path

    summary_export = _prepare_for_export(bam_summary)
    summary_path = clean_dir / "bam_deal_summary.csv"
    summary_export.to_csv(summary_path, index=False)
    exported_files["bam_deal_summary"] = summary_path

    # 3. Export Rejection Ledger CSV
    ledger_path = ledger_dir / "rejection_ledger.csv"
    ledger_df.to_csv(ledger_path, index=False)
    exported_files["rejection_ledger"] = ledger_path

    # 4. Load into SQLite BAM Warehouse
    with sqlite3.connect(config.target_db) as conn:
        for table_name, df in valid_tables.items():
            _prepare_for_export(df).to_sql(table_name, conn, if_exists="replace", index=False)

        events_inserted = _append_stage_events_sqlite(conn, events_export)
        summary_export.to_sql("bam_deal_summary", conn, if_exists="replace", index=False)
        ledger_df.to_sql("rejection_ledger", conn, if_exists="replace", index=False)

    logger.info(
        "Loaded %d clean tables, %d new BAM stage events, and %d ledger entries into %s",
        len(valid_tables),
        events_inserted,
        len(ledger_df),
        config.target_db,
    )

    return {
        "target_db": config.target_db,
        "exported_files": exported_files,
        "events_inserted": events_inserted,
        "total_bam_events": len(bam_events),
        "total_deals": len(bam_summary),
        "total_rejections": len(ledger_df),
    }
