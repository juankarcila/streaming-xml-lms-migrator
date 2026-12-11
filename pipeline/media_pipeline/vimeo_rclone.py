"""Resilient multi-cloud Vimeo-to-Rclone archival primitives (28+ TB scale pattern).

Provides:
- Quality-priority stream selection with guarded source fallback
- HTTP 429 Retry-After backoff calculation
- Thread-safe checkpoint store for idempotent crash-safe resumes
- Safe Rclone chunked cloud upload command construction
"""

from __future__ import annotations

import re
from dataclasses import dataclass
from pathlib import Path
from threading import Lock


@dataclass(frozen=True)
class MediaAsset:
    video_id: str
    title: str
    folder_path: str
    renditions: dict[str, str]


DEFAULT_QUALITY_PRIORITY = ("1080p", "720p", "540p", "360p", "240p")


def select_best_rendition(
    renditions: dict[str, str],
    quality_priority: tuple[str, ...] = DEFAULT_QUALITY_PRIORITY,
    allow_source_fallback: bool = False,
) -> tuple[str, str] | None:
    """Choose the highest-priority downloadable stream URL, guarding raw source fallback."""
    normalized = {k.strip().lower(): v.strip() for k, v in renditions.items() if v and v.strip()}

    for quality in quality_priority:
        q = quality.strip().lower()
        if q == "source" and not allow_source_fallback:
            continue
        if q in normalized:
            return q, normalized[q]

    if allow_source_fallback and "source" in normalized:
        return "source", normalized["source"]

    return None


def compute_retry_after_seconds(header_value: str | None, default_sleep: float = 75.0) -> float:
    """Compute a safe rate-limit backoff honoring server Retry-After headers."""
    try:
        parsed = float(header_value) if header_value is not None else 0.0
    except (TypeError, ValueError):
        parsed = 0.0
    return max(parsed, default_sleep)


def sanitize_filename(raw_title: str, max_length: int = 120) -> str:
    """Sanitize video titles for cross-platform Linux/macOS/Cloud filesystem safety."""
    cleaned = re.sub(r'[<>:"/\\|?*\x00-\x1f]', "_", raw_title.strip())
    cleaned = re.sub(r"\s+", " ", cleaned).strip(" .")
    if not cleaned:
        return "untitled_asset"
    return cleaned[:max_length].rstrip(" .")


def build_rclone_upload_command(
    local_file: Path,
    remote_base: str,
    relative_folder: str,
    chunk_size: str = "64M",
    timeout: str = "30m",
    retries: int = 3,
) -> list[str]:
    """Build a deterministic, shell-injection-safe rclone copyto argument list."""
    clean_base = remote_base.rstrip("/")
    clean_rel = "/".join(seg for seg in relative_folder.replace("\\", "/").split("/") if seg and seg != "..")
    target = f"{clean_base}/{clean_rel}/{local_file.name}" if clean_rel else f"{clean_base}/{local_file.name}"

    return [
        "rclone",
        "copyto",
        str(local_file),
        target,
        "--drive-chunk-size",
        chunk_size,
        "--timeout",
        timeout,
        "--retries",
        str(max(1, retries)),
        "--stats-one-line",
    ]


class CheckpointStore:
    """Thread-safe append-only completion log allowing crash-safe resume across multi-TB runs."""

    def __init__(self, log_path: Path) -> None:
        self._log_path = log_path
        self._lock = Lock()

    def load_completed_ids(self) -> set[str]:
        if not self._log_path.exists():
            return set()
        completed: set[str] = set()
        pattern = re.compile(r"\]\s*([A-Za-z0-9_-]+)\s*\|")
        with self._log_path.open("r", encoding="utf-8") as fh:
            for line in fh:
                match = pattern.search(line)
                if match:
                    completed.add(match.group(1))
        return completed

    def mark_completed(self, timestamp: str, asset_id: str, title: str, quality: str) -> None:
        self._log_path.parent.mkdir(parents=True, exist_ok=True)
        with self._lock:
            with self._log_path.open("a", encoding="utf-8") as fh:
                fh.write(f"[{timestamp}] {asset_id} | {title} | {quality}\n")
