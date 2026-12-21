"""The Dashboard's warehouse readers: who may read which built table (dashboard/dbt_project.yml, `grants:`)."""

from __future__ import annotations

from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
MODELS = yaml.safe_load((ROOT / "data-pipeline" / "dbt" / "dashboard" / "dbt_project.yml").read_text())["models"][
    "dashboard"
]


def test_the_dashboard_reads_every_table_in_core_and_marts() -> None:
    for layer in ("core", "marts"):
        assert MODELS[layer]["+grants"] == {"select": ["dashboard_reader"]}


def test_no_table_grants_another_reader() -> None:
    """The Dashboard is the warehouse's one reader: the AI Engine reads through it (ADR-042)."""
    extra = {
        name: config["+grants"]
        for layer in ("core", "marts")
        for name, config in MODELS[layer].items()
        if not name.startswith("+") and isinstance(config, dict) and "+grants" in config
    }

    assert extra == {}
