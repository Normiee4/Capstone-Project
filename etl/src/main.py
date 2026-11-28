"""CLI entrypoint for running the Deal-to-Cash BAM ETL pipeline."""

from __future__ import annotations

import argparse
import logging
from pathlib import Path

from src.config import ETLConfig
from src.pipeline import run_pipeline
from src.report import format_report


def main() -> None:
    parser = argparse.ArgumentParser(description="Run the Deal-to-Cash BAM ETL pipeline.")
    parser.add_argument("--raw-dir", type=Path, default=Path("src/raw_data"), help="Raw CSV directory")
    parser.add_argument("--output-dir", type=Path, default=Path("output"), help="Output directory")
    parser.add_argument("--log-level", default="INFO", help="Logging level (INFO, DEBUG, WARNING)")
    args = parser.parse_args()

    logging.basicConfig(
        level=getattr(logging, args.log_level.upper(), logging.INFO),
        format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
    )

    config = ETLConfig(
        raw_data_dir=args.raw_dir,
        output_dir=args.output_dir,
        target_db=args.output_dir / "bam_warehouse.db",
        log_level=args.log_level.upper(),
    )
    result = run_pipeline(config)
    print(format_report(result))


if __name__ == "__main__":
    main()
