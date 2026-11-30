"""End-to-end orchestration for the Deal-to-Cash BAM ETL pipeline."""

from __future__ import annotations

import logging
from dataclasses import dataclass
from typing import Any

import pandas as pd

from src.clean import clean_all
from src.config import ETLConfig
from src.extract import read_all
from src.load import load_all
from src.transform import transform_all
from src.validate import validate_all

logger = logging.getLogger(__name__)


@dataclass
class PipelineResult:
    """Structured outcome of a full ETL pipeline run."""

    raw_tables: dict[str, pd.DataFrame]
    cleaned_tables: dict[str, pd.DataFrame]
    clean_stats: dict[str, dict[str, int]]
    bam_stage_events: pd.DataFrame
    bam_deal_summary: pd.DataFrame
    valid_tables: dict[str, pd.DataFrame]
    rejection_ledger: pd.DataFrame
    load_summary: dict[str, Any]


def run_pipeline(config: ETLConfig | None = None) -> PipelineResult:
    """Execute Extract -> Clean -> Transform -> Validate -> Load."""
    cfg = config or ETLConfig.from_env()
    logger.info("Starting BAM ETL pipeline (raw_data=%s)", cfg.raw_data_dir)

    # 1. Extract
    raw_tables = read_all(cfg.raw_data_dir)

    # 2. Clean
    cleaned_tables, clean_stats = clean_all(raw_tables)

    # 3. Transform (arrange into append-only BAM stage events & deal summary)
    transformed = transform_all(cleaned_tables)

    # 4. Validate (check underlooked/invalid records & build Rejection Ledger)
    validated = validate_all(transformed)

    # 5. Load (write clean tables, append-only stage events, and ledger to target)
    load_summary = load_all(validated, cfg)

    return PipelineResult(
        raw_tables=raw_tables,
        cleaned_tables=cleaned_tables,
        clean_stats=clean_stats,
        bam_stage_events=validated["bam_stage_events"],
        bam_deal_summary=validated["bam_deal_summary"],
        valid_tables=validated["valid_tables"],
        rejection_ledger=validated["rejection_ledger"],
        load_summary=load_summary,
    )
