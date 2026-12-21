"""The Demo data tests (tests/demo/ in each dbt project): tagged so the builds leave them out and the runner's `demo data`
step selects them (sync/transform.py DEMO_SELECTOR), and reading the Demo range from the one macro that holds it."""

from __future__ import annotations

import re
from pathlib import Path

import pytest

from runner.work import FIRST_DEMO_TENANT_ID
from sync.transform import (
    DBT_DIR,
    DEMO_FRESHNESS_TESTS,
    DEMO_RECONCILIATION_TESTS,
    DEMO_SELECTOR,
    Project,
    project_dir,
)

DEMO_TAG = DEMO_SELECTOR.removeprefix("tag:")
DEMO_MACRO = "macro.shared.first_demo_tenant_id"


def parse(project: Project, tmp_path: Path):
    from dbt.cli.main import dbtRunner

    result = dbtRunner().invoke(
        [
            "parse",
            "--project-dir", str(project_dir(project)),
            "--profiles-dir", str(DBT_DIR),
            "--target-path", str(tmp_path / project),
            "--quiet",
        ]
    )
    assert result.success, result.exception
    return result.result


@pytest.mark.parametrize("project", ["dashboard", "cdp"])
def test_the_demo_folder_s_tests_and_only_they_are_tagged_demo(project: Project, tmp_path: Path) -> None:
    manifest = parse(project, tmp_path)
    tests = {node.name: node for node in manifest.nodes.values() if node.resource_type == "test"}
    in_folder = {name for name, node in tests.items() if node.original_file_path.startswith("tests/demo/")}
    tagged = {name for name, node in tests.items() if DEMO_TAG in node.tags}

    assert len(in_folder) >= 2, f"{project} has too few Demo data tests: {sorted(in_folder)}"
    assert tagged == in_folder
    for name in in_folder:
        assert DEMO_MACRO in tests[name].depends_on.macros, f"{name} doesn't read the Demo range from {DEMO_MACRO}"
    assert len(in_folder & DEMO_FRESHNESS_TESTS) == 1, "each project has one freshness test, named in DEMO_FRESHNESS_TESTS"
    assert len(in_folder & DEMO_RECONCILIATION_TESTS) == 1, "each project has one, named in DEMO_RECONCILIATION_TESTS"


def test_the_demo_range_in_dbt_starts_where_the_runner_s_does(tmp_path: Path) -> None:
    macro = parse("cdp", tmp_path).macros[DEMO_MACRO]

    default = re.search(r"var\(\s*'first_demo_tenant_id'\s*,\s*(\d+)\s*\)", macro.macro_sql)

    assert default is not None, macro.macro_sql
    assert int(default.group(1)) == FIRST_DEMO_TENANT_ID
