"""CSV extraction utilities with UTF-8/mojibake safety and row-level lineage."""

from __future__ import annotations

import logging
from pathlib import Path

import pandas as pd

from src.config import TABLE_NAMES

logger = logging.getLogger(__name__)


def _fix_mojibake(value: str) -> str:
    """Repair common UTF-8-as-CP1252 mojibake (e.g., 'â‚±' -> '₱') in raw CSV text."""
    if "â‚±" in value:
        return value.replace("â‚±", "₱")
    return value


def read_table(file_path: Path, table_name: str | None = None) -> pd.DataFrame:
    """Read a single raw CSV file as strings, preserving sentinel blanks and row numbers."""
    if not file_path.exists():
        raise FileNotFoundError(f"Raw data file not found: {file_path}")

    df = pd.read_csv(
        file_path,
        dtype=str,
        keep_default_na=False,
        encoding="utf-8-sig",
    )

    for col in df.columns:
        df[col] = df[col].map(lambda v: _fix_mojibake(v) if isinstance(v, str) else v)

    # 1-based CSV data row number (excluding header) for auditability in the ledger
    df["_source_row"] = range(1, len(df) + 1)
    logger.info("Extracted %d raw rows from %s (%s)", len(df), table_name or file_path.stem, file_path)
    return df


def read_all(raw_data_dir: Path | str = Path("src/raw_data")) -> dict[str, pd.DataFrame]:
    """Read all expected BAM stage CSVs from raw_data_dir into a dict of DataFrames."""
    base_dir = Path(raw_data_dir)
    if not base_dir.exists() or not base_dir.is_dir():
        raise FileNotFoundError(f"Raw data directory not found: {base_dir}")

    tables: dict[str, pd.DataFrame] = {}
    for table_name in TABLE_NAMES:
        csv_path = base_dir / f"{table_name}.csv"
        tables[table_name] = read_table(csv_path, table_name=table_name)

    return tables
