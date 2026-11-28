"""Central configuration and domain catalogs for the Deal-to-Cash BAM ETL pipeline."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

# Canonical stage order for Business Activity Monitoring (Deal-to-Cash)
STAGE_DEFINITIONS: dict[str, tuple[int, str, str]] = {
    "deals": (1, "DEAL_CREATED", "dealId"),
    "reviews": (2, "DEAL_REVIEWED", "dealId"),
    "purchase_orders": (3, "PO_ISSUED", "poNumber"),
    "receiving_reports": (4, "GOODS_RECEIVED", "rrNumber"),
    "invoices": (5, "INVOICE_ISSUED", "invoiceNumber"),
    "deliveries": (6, "DELIVERY_TRACKED", "deliveryId"),
    "payments": (7, "PAYMENT_RECORDED", "paymentId"),
}

TABLE_NAMES: list[str] = list(STAGE_DEFINITIONS.keys())

# Canonical product catalog and unit prices (PHP)
ITEMS_CATALOG: dict[str, float] = {
    "Laptop 14in i5": 38000.0,
    "Laptop 15in i7": 52000.0,
    "Inkjet Printer": 6500.0,
    "Toner Cartridge": 2300.0,
    "Wireless Mouse": 450.0,
    "24in Monitor": 7800.0,
    "UPS 650VA": 3200.0,
    "Router AC1200": 2900.0,
}

# Canonical enum values for typo/casing normalization
CANONICAL_MODES: list[str] = ["Cash", "Check", "Bank Transfer"]
CANONICAL_TERMS: list[str] = ["COD", "Net 15", "Net 30", "Net 60"]
TAX_RATES: dict[str, float] = {
    "INC": 0.0,
    "INC+EWT2": 0.02,
    "ZERO": 0.0,
    "EXEMPT": 0.0,
}
CANONICAL_VAT_TYPES: list[str] = ["INC", "ZERO", "EXEMPT"]
CANONICAL_SOURCE_TYPES: list[str] = ["Customer Order", "Restock", "Reserved"]
CANONICAL_SLOTS: list[str] = ["AM", "PM"]
CANONICAL_YN: list[str] = ["Y", "N"]

CANONICAL_STATUSES: dict[str, list[str]] = {
    "deals": ["Agreed", "Negotiation"],
    "purchase_orders": ["Generated", "Received", "Partially Received"],
    "receiving_reports": ["Complete", "Partial"],
    "deliveries": ["Scheduled", "Delivered"],
}

# Strings treated as missing/null values during cleaning
NULL_SENTINELS: frozenset[str] = frozenset(
    {"", "n/a", "na", "null", "none", "nan", "-", "--"}
)


PROJECT_ROOT: Path = Path(__file__).resolve().parent.parent


@dataclass(frozen=True)
class ETLConfig:
    """Runtime paths and settings for an ETL execution."""

    raw_data_dir: Path = PROJECT_ROOT / "src" / "raw_data"
    output_dir: Path = PROJECT_ROOT / "output"
    target_db: Path = PROJECT_ROOT / "output" / "bam_warehouse.db"
    log_level: str = "INFO"

    @classmethod
    def from_env(cls) -> ETLConfig:
        """Build configuration from environment variables with safe defaults."""
        output_dir = Path(os.getenv("ETL_OUTPUT_DIR", str(PROJECT_ROOT / "output")))
        return cls(
            raw_data_dir=Path(os.getenv("ETL_RAW_DATA_DIR", str(PROJECT_ROOT / "src" / "raw_data"))),
            output_dir=output_dir,
            target_db=Path(os.getenv("ETL_TARGET_DB", str(output_dir / "bam_warehouse.db"))),
            log_level=os.getenv("ETL_LOG_LEVEL", "INFO"),
        )
