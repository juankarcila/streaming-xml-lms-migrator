from pathlib import Path

from media_pipeline.vimeo_rclone import (
    CheckpointStore,
    build_rclone_upload_command,
    compute_retry_after_seconds,
    sanitize_filename,
    select_best_rendition,
)


def test_selects_highest_priority_rendition_and_guards_source_fallback():
    renditions = {
        "source": "https://cdn.example.com/raw.mov",
        "720p": "https://cdn.example.com/720.mp4",
        "540p": "https://cdn.example.com/540.mp4",
    }
    assert select_best_rendition(renditions) == ("720p", "https://cdn.example.com/720.mp4")

    source_only = {"source": "https://cdn.example.com/raw.mov"}
    assert select_best_rendition(source_only, allow_source_fallback=False) is None
    assert select_best_rendition(source_only, allow_source_fallback=True) == (
        "source",
        "https://cdn.example.com/raw.mov",
    )


def test_computes_rate_limit_backoff_and_sanitizes_filenames():
    assert compute_retry_after_seconds("120", default_sleep=75.0) == 120.0
    assert compute_retry_after_seconds("15", default_sleep=75.0) == 75.0
    assert compute_retry_after_seconds(None, default_sleep=60.0) == 60.0
    assert sanitize_filename('Module 01: Intro / Core? <v2>') == "Module 01_ Intro _ Core_ _v2_"


def test_builds_safe_rclone_command_and_persists_checkpoints(tmp_path: Path):
    local_file = tmp_path / "lecture_01.mp4"
    cmd = build_rclone_upload_command(
        local_file=local_file,
        remote_base="cloud_archive:LMS_MEDIA/",
        relative_folder="2026/../Courses/Unit_01",
        chunk_size="64M",
        timeout="30m",
        retries=5,
    )
    assert cmd[0:2] == ["rclone", "copyto"]
    assert cmd[3] == "cloud_archive:LMS_MEDIA/2026/Courses/Unit_01/lecture_01.mp4"
    assert "--drive-chunk-size" in cmd
    assert "64M" in cmd

    store = CheckpointStore(tmp_path / "logs" / "completed.txt")
    assert store.load_completed_ids() == set()
    store.mark_completed("2026-12-11 10:00:00", "9841201", "Lecture 01", "1080p")
    store.mark_completed("2026-12-11 10:02:00", "9841202", "Lecture 02", "720p")
    assert store.load_completed_ids() == {"9841201", "9841202"}
