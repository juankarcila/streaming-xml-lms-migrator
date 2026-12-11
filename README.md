# Streaming XML LMS Migrator & Multi-Cloud Media Pipeline

[![CI](https://github.com/juankarcila/streaming-xml-lms-migrator/actions/workflows/ci.yml/badge.svg)](https://github.com/juankarcila/streaming-xml-lms-migrator/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.2-777BB4?style=flat)](https://www.php.net/)
[![Python Version](https://img.shields.io/badge/Python-%3E%3D3.11-3776AB?style=flat)](https://www.python.org/)
[![License](https://img.shields.io/badge/License-MIT-blue?style=flat)](LICENSE)

Production-hardened constant-memory ETL architecture engineered for large-scale LMS data migrations (`11,000+` academic records) and multi-terabyte (`28+ TB`) cloud video library synchronization without RAM exhaustion, duplicate rows, or fragile third-party SDK locks.

## Architectural Pillars

1. **Constant-Memory XML Streaming (PHP 8.2 `XMLReader` + Python 3.11 `xml.sax`):**
   - Pull-parses and event-streams arbitrarily large legacy SIS/ERP XML dumps node-by-node with XXE (`LIBXML_NONET` / `feature_external_ges=False`) disabled, keeping memory utilization flat regardless of file size.
2. **Idempotent `--dry-run` / `--apply` Migration Engine (`DryRunMigrator` + `SemesterParser`):**
   - Normalizes heterogeneous Roman numeral (`Semestre IV`, `IX`) and numeric term labels, resolves canonical curriculum versions while deprioritizing transitional plans, deduplicates both against target DB keys and in-stream duplicates, and commits bounded batches.
3. **Zero-Dependency Cross-Portal REST JWT Auth (`JwtTokenService`):**
   - Issues and validates RFC 7519 `HS256` tokens using `hash_hmac` and constant-time `hash_equals` for secure `/wp-json/` LMS-to-Portal synchronization.
4. **Resilient Multi-Cloud Media Archival Primitives (`media_pipeline.vimeo_rclone`):**
   - Priority rendition selector (`1080p -> 720p -> 540p`) with explicit raw `source` fallback guard, HTTP 429 `Retry-After` backoff calculator, crash-safe append-only `CheckpointStore` for resumable runs, and shell-safe chunked Rclone upload command generation (`--drive-chunk-size 64M`).

## End-to-End Pipeline Architecture

```mermaid
flowchart LR
    XML["Legacy SIS/ERP XML Exports (11,000+ Records)"] --> Stream["XMLReader (PHP 8.2) / xml.sax (Python 3.11) O(1) RAM"]
    Stream --> Parse["SemesterParser (Roman/Numeric Terms & Canonical Version)"]
    Parse --> Migrator["DryRunMigrator (--dry-run Audit vs --apply Batched Commits)"]
    Migrator --> LMS["WordPress / LMS MySQL Schema (WP-CLI)"]
    LMS <--> JWT["JwtTokenService (HS256 /wp-json/ Cross-Portal Sync)"]
    Vimeo["Vimeo API Catalog (28+ TB Archive)"] --> Select["Quality Selector + HTTP 429 Backoff"]
    Select --> Rclone["Chunked Rclone Cloud Sync (64M Chunks)"]
    Rclone --> Checkpoint["Thread-Safe CheckpointStore (Crash-Safe Resume)"]
```

## WP-CLI Migration Pattern

```bash
# 1. Dry-run audit (zero writes)
wp lms-migrate xml /path/to/curriculum_export.xml

# 2. Apply idempotent batched import
wp lms-migrate xml /path/to/curriculum_export.xml --apply --batch-size=250
```

## Local Verification (Dual Test Suites)

```bash
# PHP 8.2+ lint & PHPUnit
composer install
composer lint
composer test

# Python 3.11+ pytest
python3.11 -m venv .venv
source .venv/bin/activate
pip install -e ".[dev]"
pytest -v
```

## Author

**Juan Camilo Arcila** — Senior WordPress, PHP 8 & Web Performance Engineer  
[studiodigital.co](https://studiodigital.co) | [linkedin.com/in/juankarcila](https://www.linkedin.com/in/juankarcila) | [github.com/juankarcila](https://github.com/juankarcila)
