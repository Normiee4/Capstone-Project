"""Human-readable summary report for ETL pipeline runs."""

from __future__ import annotations

from src.config import TABLE_NAMES
from src.pipeline import PipelineResult


def format_report(result: PipelineResult) -> str:
    """Render a concise tabular report of extraction, cleaning, validation, and BAM stages."""
    lines: list[str] = ["=== BAM ETL Pipeline Run Report ==="]
    lines.append(
        f"{'Table':<20} {'Raw':>6} {'Dupes':>6} {'Cleaned':>8} {'Valid':>7} {'Rejected':>9}"
    )
    lines.append("-" * 62)

    ledger = result.rejection_ledger
    for name in TABLE_NAMES:
        raw_n = len(result.raw_tables[name])
        stats = result.clean_stats[name]
        dupes = stats["exact_dupes_removed"] + stats["pk_dupes_removed"]
        cleaned_n = stats["rows_out"]
        valid_n = len(result.valid_tables[name])
        rej_rows = (
            int(ledger.loc[ledger["table_name"] == name, "record_id"].nunique())
            if not ledger.empty
            else 0
        )
        lines.append(
            f"{name:<20} {raw_n:>6} {dupes:>6} {cleaned_n:>8} {valid_n:>7} {rej_rows:>9}"
        )

    lines.append("")
    lines.append(f"BAM Stage Events : {len(result.bam_stage_events)}")
    lines.append(f"BAM Deals Tracked: {len(result.bam_deal_summary)}")
    if not result.bam_deal_summary.empty:
        complete_n = int(result.bam_deal_summary["is_complete"].sum())
        lines.append(f"Complete Deals   : {complete_n} / {len(result.bam_deal_summary)}")

    if not ledger.empty:
        lines.append("")
        lines.append("Rejection Ledger Breakdown by Category:")
        counts = ledger["error_category"].value_counts()
        for cat, cnt in counts.items():
            lines.append(f"  - {cat}: {cnt}")

    lines.append("")
    lines.append(f"SQLite Warehouse : {result.load_summary['target_db']}")
    lines.append(f"Rejection Ledger : {result.load_summary['exported_files']['rejection_ledger']}")
    return "\n".join(lines)
