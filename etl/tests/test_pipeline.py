"""End-to-end integration tests for the BAM ETL pipeline on src/raw_data."""

import sqlite3
from pathlib import Path

from src.config import ETLConfig, TABLE_NAMES
from src.load import load_all
from src.pipeline import run_pipeline


def test_end_to_end_pipeline_on_raw_data(tmp_path: Path) -> None:
    config = ETLConfig(
        raw_data_dir=Path("src/raw_data"),
        output_dir=tmp_path,
        target_db=tmp_path / "bam_warehouse.db",
    )
    result = run_pipeline(config)

    # All 7 tables extracted and deduplicated (53 raw -> 50 unique)
    for name in TABLE_NAMES:
        assert len(result.raw_tables[name]) == 53
        assert result.clean_stats[name]["rows_out"] == 50

    # Rejection ledger populated with expected anomaly categories
    ledger = result.rejection_ledger
    assert not ledger.empty
    categories = set(ledger["error_category"].unique())
    assert {"ORPHAN_FOREIGN_KEY", "MISSING_REQUIRED_FIELD", "INVALID_QUANTITY", "TOTAL_MISMATCH"}.issubset(categories)

    # BAM stage events are unique per event_id and strictly reference valid deals
    events = result.bam_stage_events
    assert not events.empty
    assert events["event_id"].is_unique
    valid_deal_ids = set(result.valid_tables["deals"]["dealId"])
    assert set(events["deal_id"]).issubset(valid_deal_ids)

    # Deals with recorded payments must have a non-null paid_amount (falls back to amount when paidAmount is null)
    paid_deals = result.bam_deal_summary[result.bam_deal_summary["payment_id"].notna()]
    assert not paid_deals.empty
    assert paid_deals["paid_amount"].notna().all()

    # Re-loading the same validated dataset must be append-only (0 new stage events inserted)
    second_load = load_all(
        {
            "valid_tables": result.valid_tables,
            "bam_stage_events": result.bam_stage_events,
            "bam_deal_summary": result.bam_deal_summary,
            "rejection_ledger": result.rejection_ledger,
        },
        config,
    )
    assert second_load["events_inserted"] == 0

    with sqlite3.connect(config.target_db) as conn:
        db_event_count = conn.execute("SELECT COUNT(*) FROM bam_stage_events").fetchone()[0]
        assert db_event_count == len(events)
