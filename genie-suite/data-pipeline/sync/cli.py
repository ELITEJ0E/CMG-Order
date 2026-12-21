"""Command line for `python -m sync`.

stdout carries only JSON lines, one per event:

    {"event": "step_started", "step": "ingest:eios_hh"}
    {"event": "step_finished", "step": "ingest:eios_hh"}
    {"event": "step_started", "step": "transform"}
    {"event": "step_finished", "step": "transform"}
    {"event": "failed", "step": "transform", "error": "TransformFailed: ..."}

Steps are `ingest:<source>` per source in tenants/<slug>.toml, reading only the
tables today's figures need unless `--all-tables` (the nightly Sync), then
`transform`, which refreshes the speed layer (the runner's nightly
`dashboard batch_build` builds closed days). A failure before the first step reports step `plan`. Exit
code 0 means every step finished, 1 means a step failed.
"""

from __future__ import annotations

import argparse
import json
import logging
import os
import sys
from typing import Any, TextIO

from sync.run import run_sync


def take_stdout_for_events() -> TextIO:
    """Keep the real stdout for events and point fd 1 at stderr.

    dlt, dbt and any native library then write their output to stderr, whatever
    stream object they captured, so stdout stays machine-readable.
    """
    sys.stdout.flush()
    events = os.fdopen(os.dup(sys.stdout.fileno()), "w", buffering=1)
    os.dup2(sys.stderr.fileno(), sys.stdout.fileno())
    return events


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        description="Sync one Tenant: dlt ingestion of each source, then the speed layer refresh."
    )
    parser.add_argument("--tenant-id", type=int, required=True, metavar="ID")
    parser.add_argument(
        "--all-tables",
        action="store_true",
        help="Ingest every table, not only those today's figures read (the nightly Sync).",
    )
    args = parser.parse_args(argv)

    logging.basicConfig(level=logging.INFO, stream=sys.stderr)
    events = take_stdout_for_events()

    def emit(event: dict[str, Any]) -> None:
        events.write(json.dumps(event) + "\n")

    return 0 if run_sync(args.tenant_id, emit, all_tables=args.all_tables) else 1
