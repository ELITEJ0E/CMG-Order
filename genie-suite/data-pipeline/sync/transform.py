from __future__ import annotations

import os
from collections.abc import Sequence
from pathlib import Path
from typing import Any, Literal

# profiles.yml and .env, which both dbt projects use; each project is a directory here.
DBT_DIR = Path(__file__).resolve().parent.parent / "dbt"

# A product's dbt project: `dashboard` builds the Dashboard's warehouses, `cdp`
# the CDP's marts (sync/cdp.py). Neither reads what the other builds.
Project = Literal["dashboard", "cdp"]

FAILED_STATUSES = {"error", "fail", "runtime error"}

# The watermark and everything that reads it: the speed layer, the serving views over both layers, and their tests.
# The batch build builds them after the batch layer, which never reads the watermark.
WATERMARK_SELECTOR = "batch_watermark+"
# Speed layer tables, recomputed in full from raw on every refresh.
SPEED_SELECTOR = "tag:speed"
# The Demo data tests (tests/demo/ in each project): each Demo Tenant's raw orders against its marts, and its last
# Closed Day. Both builds exclude them; the runner runs them after, as the run's step `demo data` (runner/work.py).
DEMO_SELECTOR = "tag:demo"
# The Demo data tests that fail when a Demo Tenant stopped getting new days: its files were not extended.
DEMO_FRESHNESS_TESTS = frozenset({"assert_demo_tenants_closed_yesterday", "assert_demo_tenants_reach_the_as_of_date"})
# The ones that compare a Demo Tenant's raw orders with its marts. Any other test's rows say themselves what to fix.
DEMO_RECONCILIATION_TESTS = frozenset({"assert_demo_orders_reach_the_daily_marts", "assert_demo_orders_reach_cdp_orders_daily"})
# The rows of each failed Demo data test a failure's message lists, at most.
DEMO_ROWS_LISTED = 5


class TransformFailed(RuntimeError):
    """A dbt command that did not pass. `failed` names the nodes that failed (unique IDs), when dbt said."""

    def __init__(self, message: str, failed: Sequence[str] = ()) -> None:
        super().__init__(message)
        self.failed = list(failed)


def project_dir(project: Project) -> Path:
    return DBT_DIR / project


def read_env_file(path: Path) -> dict[str, str]:
    """The settings in an env file (KEY=value lines); none when there is no file."""
    if not path.is_file():
        return {}
    values = {}
    for line in path.read_text().splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        values[key.strip()] = value.strip().strip("\"'")
    return values


def load_env_file(path: Path) -> None:
    """Fill in DBT_* settings from dbt/.env; variables already set win."""
    for key, value in read_env_file(path).items():
        os.environ.setdefault(key, value)


def run_dbt(project: Project, command: str, args: Sequence[str] = (), *, target: str) -> None:
    """Run one dbt command over a project in one warehouse, raising TransformFailed unless it all passed.

    `target` is the warehouse's name, a target of the project's profile in dbt/profiles.yml: `pool_1`, or the CDP's
    `cdp_warehouse`. Each warehouse keeps its own `target/<name>/` and `logs/<name>/` in the project, so builds in two
    warehouses never share dbt's partial parse or compiled SQL.
    """
    result = invoke_dbt(project, command, args, target=target)
    if result.success:
        return
    if result.exception is not None:
        raise TransformFailed(str(result.exception)) from result.exception

    failed = [
        node_result.node.unique_id
        for node_result in getattr(result.result, "results", [])
        if str(node_result.status) in FAILED_STATUSES
    ]
    raise TransformFailed(f"dbt {command} failed: " + (", ".join(failed) or "see the dbt log"), failed)


def invoke_dbt(project: Project, command: str, args: Sequence[str] = (), *, target: str) -> Any:
    """One dbt command over a project in one warehouse, as run_dbt runs it; dbt's result (`dbtRunnerResult`), whatever
    it was."""
    from dbt.cli.main import dbtRunner

    load_env_file(DBT_DIR / ".env")
    directory = project_dir(project)
    return dbtRunner().invoke(
        [
            command,
            "--project-dir", str(directory),
            "--profiles-dir", str(DBT_DIR),
            "--target", target,
            "--target-path", str(directory / "target" / target),
            "--log-path", str(directory / "logs" / target),
            *args,
        ]
    )


def build_warehouse(warehouse: str, extra_args: Sequence[str] = ()) -> None:
    """`dbt build` over the Dashboard's whole project in one warehouse, for every Tenant in it (a dbt run is scoped to a
    database, never to a Tenant).

    `extra_args` go to dbt as they are, such as `--full-refresh --select ...`.
    """
    run_dbt("dashboard", "build", extra_args, target=warehouse)


def refresh_speed_layer(warehouse: str) -> None:
    """Recompute today's figures (every open business day of every Tenant in the warehouse) from raw.

    What a Sync runs after ingesting: seconds, against minutes for the batch build.
    """
    run_dbt("dashboard", "run", ["--select", SPEED_SELECTOR], target=warehouse)


def build_batch_layer(warehouse: str) -> None:
    """The nightly build of one warehouse: close the business days that ended, then advance the watermark.

    Two builds, split at the watermark. The first builds and tests the batch
    layer, none of which reads the watermark. The watermark moves only when that
    passed, so a failed batch model or test leaves the closed days where they
    were and the speed layer keeps covering the rest. The second builds and
    tests the watermark and all that reads it: the speed layer, so it drops the
    days that just closed, and the serving views. Nothing in the first build
    needs a watermark, so a warehouse with none (a new one, or a dev warehouse
    whose core was dropped) builds the same way. The Demo data tests are left
    out: the runner runs them after this (check_demo_data), so they never hold
    back a watermark. The CDP's models are another project (sync/cdp.py).
    """
    build_warehouse(warehouse, ["--exclude", WATERMARK_SELECTOR, DEMO_SELECTOR])
    run_dbt("dashboard", "build", ["--select", WATERMARK_SELECTOR, "--exclude", DEMO_SELECTOR], target=warehouse)


def check_demo_data(warehouse: str) -> None:
    """The Demo data tests of the Dashboard's project in one warehouse, after its batch build (run_demo_data_tests)."""
    run_demo_data_tests("dashboard", warehouse)


def run_demo_data_tests(project: Project, target: str) -> None:
    """`dbt test --select tag:demo` over a project in one warehouse. They only read; with no Demo Tenant there, they
    pass.

    Raises TransformFailed saying, per failed test's row, which Demo Tenant and what is wrong, and for a Demo that is
    behind, the command that extends it. The rows come from `dbt show` of the same tests, which only reads too.
    """
    try:
        run_dbt(project, "test", ["--select", DEMO_SELECTOR], target=target)
    except TransformFailed as error:
        if not error.failed:
            raise
        try:
            rows = demo_failure_rows(project, target)
        except Exception as show_error:  # noqa: BLE001 - the tests' own failure is the one to report
            raise TransformFailed(
                f"{error} (their rows: dbt show --select {DEMO_SELECTOR}; it failed here: {show_error})", error.failed
            ) from error
        failed_names = {unique_id.rsplit(".", 1)[-1] for unique_id in error.failed}
        message = describe_demo_failures({name: rows.get(name, []) for name in sorted(failed_names)}, target)
        raise TransformFailed(message, error.failed) from error


def demo_failure_rows(project: Project, target: str) -> dict[str, list[dict[str, Any]]]:
    """Each Demo data test's rows (its failures), by test name, through `dbt show`: it runs each test's select and
    writes nothing."""
    result = invoke_dbt(
        project, "show", ["--select", DEMO_SELECTOR, "--limit", str(DEMO_ROWS_LISTED + 1), "--quiet"], target=target
    )
    if not result.success:
        raise TransformFailed(str(result.exception) if result.exception else "dbt show failed: see the dbt log")
    rows: dict[str, list[dict[str, Any]]] = {}
    for node_result in result.result.results:
        table = node_result.agate_table
        rows[node_result.node.name] = [dict(zip(table.column_names, row)) for row in table.rows]
    return rows


def demo_tenant_name(tenant_id: int) -> str | None:
    """The Demo Tenant's name in demo-tenants.yaml, from its tenants/<slug>.toml (the slug is the name with `_` for
    `-`: the Registry's names are `[a-z0-9-]`); None without a file."""
    from ingestion.tenant_config import find_tenant_slug

    try:
        return find_tenant_slug(tenant_id).replace("_", "-")
    except ValueError:
        return None


def describe_demo_failures(rows_by_test: dict[str, list[dict[str, Any]]], target: str) -> str:
    """A failed Demo data run's message: a line per failed test's row (at most DEMO_ROWS_LISTED each), naming the Demo
    Tenant and the problem in the test's own words, and what to do."""
    lines = []
    for test, rows in rows_by_test.items():
        if not rows:
            lines.append(f"{test} failed in {target}; its rows: dbt show --select {test}.")
            continue
        for row in rows[:DEMO_ROWS_LISTED]:
            tenant_id = int(row["tenant_id"])
            name = demo_tenant_name(tenant_id)
            who = f"Demo Tenant {tenant_id}" + (f" ({name})" if name else "")
            if test in DEMO_FRESHNESS_TESTS:
                fix = (
                    f"It is behind: extend it with bin/demo-tenant up {name or '<its name in demo-tenants.yaml>'} "
                    "(on staging, with --stack compose)."
                )
            elif test in DEMO_RECONCILIATION_TESTS:
                fix = "Its raw orders and its marts disagree: a pipeline bug."
            else:
                fix = ""
            lines.append(f"{who} in {target}: {row['problem']}. {fix}".rstrip())
        if len(rows) > DEMO_ROWS_LISTED:
            lines.append(f"{test}: more rows; dbt show --select {test} --limit 100 lists them.")
    return "A Demo data test failed (dbt test --select tag:demo): " + " ".join(lines)
