from __future__ import annotations

import ast
from pathlib import Path

import pytest

from ingestion.loader import LOADER_FILE_FORMAT

ROOT = Path(__file__).resolve().parents[1]
PIPELINES = sorted(ROOT.glob("*/pipeline.py"))

# Runs that load no rows, so how they reach Postgres doesn't matter; they stay on dlt's default, which every
# destination takes (the tests load these into duckdb, which has no csv).
NO_ROWS = {("cdp/pipeline.py", "create_empty_tables")}


def _runs(path: Path) -> list[tuple[str, ast.Call]]:
    """Each ``<pipeline>.run(...)`` call in the file, with the function it is in."""
    runs = []
    for function in ast.walk(ast.parse(path.read_text())):
        if isinstance(function, ast.FunctionDef):
            for node in ast.walk(function):
                if isinstance(node, ast.Call) and isinstance(node.func, ast.Attribute) and node.func.attr == "run":
                    runs.append((function.name, node))
    return runs


def test_the_loader_is_copy() -> None:
    assert LOADER_FILE_FORMAT == "csv"


def test_every_pipeline_is_checked() -> None:
    assert {path.parent.name for path in PIPELINES} >= {"cdp", "eios", "eios_hh", "mp_api", "mp_db"}


@pytest.mark.parametrize("path", PIPELINES, ids=lambda path: path.parent.name)
def test_every_load_goes_through_copy(path: Path) -> None:
    """INSERT ... VALUES got Postgres killed on staging (24 Nov 2026); see ingestion/loader.py."""
    relative = path.relative_to(ROOT).as_posix()
    runs = [(function, call) for function, call in _runs(path) if (relative, function) not in NO_ROWS]
    assert runs, f"{relative} has no pipeline.run"
    for function, call in runs:
        formats = [keyword.value for keyword in call.keywords if keyword.arg == "loader_file_format"]
        assert [ast.unparse(value) for value in formats] == ["LOADER_FILE_FORMAT"], (
            f"{relative}:{call.lineno} in {function}() must pass loader_file_format=LOADER_FILE_FORMAT"
        )
