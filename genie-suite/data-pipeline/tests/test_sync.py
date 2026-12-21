from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest

from eios_hh.source import EIOS_HH_TABLE_CONFIGS, SPEED_LAYER_TABLES
from genie.source import SPEED_LAYER_TABLES as GENIE_SPEED_LAYER_TABLES
from ingestion.tenant_config import find_tenant_slug
from sync import transform
from sync.run import plan_steps, run_sync
from sync.transform import TransformFailed

PROJECT_DIR = Path(__file__).resolve().parent.parent


class Recorder:
    def __init__(self) -> None:
        self.events: list[dict[str, Any]] = []
        self.calls: list[str] = []
        self.only_tables: dict[str, tuple[str, ...] | None] = {}

    def emit(self, event: dict[str, Any]) -> None:
        self.events.append(event)

    def ingest(
        self, tenant_slug: str, source_slug: str, only_tables: tuple[str, ...] | None = None
    ) -> None:
        self.calls.append(f"ingest {tenant_slug} {source_slug}")
        self.only_tables[source_slug] = only_tables

    def transform(self, warehouse: str) -> None:
        self.calls.append(f"transform {warehouse}")


def test_find_tenant_slug_matches_tenant_id() -> None:
    assert find_tenant_slug(3) == "hh"
    assert find_tenant_slug(1) == "mk"


def test_find_tenant_slug_rejects_unknown_tenant() -> None:
    with pytest.raises(ValueError, match="tenant_id = 999"):
        find_tenant_slug(999)


def test_plan_ingests_every_source_in_file_order_then_transforms() -> None:
    assert plan_steps("mk") == ("ingest:mp_api", "ingest:mp_db", "ingest:eios", "transform")
    assert plan_steps("hh") == ("ingest:eios_hh", "transform")
    assert plan_steps("kopitiam") == ("ingest:genie", "transform")


def test_run_sync_ingests_then_transforms() -> None:
    recorder = Recorder()

    assert run_sync(3, recorder.emit, ingest=recorder.ingest, transform=recorder.transform)

    assert recorder.calls == ["ingest hh eios_hh", "transform pool_1"]
    assert recorder.events == [
        {"event": "step_started", "step": "ingest:eios_hh"},
        {"event": "step_finished", "step": "ingest:eios_hh"},
        {"event": "step_started", "step": "transform"},
        {"event": "step_finished", "step": "transform"},
    ]


def test_sync_ingests_only_the_tables_todays_figures_read() -> None:
    recorder = Recorder()

    assert run_sync(3, recorder.emit, ingest=recorder.ingest, transform=recorder.transform)

    assert recorder.only_tables == {"eios_hh": SPEED_LAYER_TABLES}
    assert {"txn_order", "txn_order_item", "txn_payment", "txn_payment_line"} <= set(
        SPEED_LAYER_TABLES
    )
    assert len(SPEED_LAYER_TABLES) < len(EIOS_HH_TABLE_CONFIGS)


def test_a_demo_tenant_s_sync_loads_its_genie_source_whole_then_transforms() -> None:
    """The genie loader keeps no cursor, and the speed layer reads both its tables, so a Sync loads the whole Demo."""
    recorder = Recorder()

    assert run_sync(9001, recorder.emit, ingest=recorder.ingest, transform=recorder.transform)

    assert recorder.calls == ["ingest kopitiam genie", "transform pool_1"]
    assert recorder.only_tables == {"genie": ("outlets", "orders")}
    assert GENIE_SPEED_LAYER_TABLES == ("outlets", "orders")


def test_nightly_sync_ingests_every_table() -> None:
    recorder = Recorder()

    assert run_sync(
        3, recorder.emit, all_tables=True, ingest=recorder.ingest, transform=recorder.transform
    )

    assert recorder.only_tables == {"eios_hh": None}


def test_sources_without_a_speed_layer_subset_ingest_every_table() -> None:
    recorder = Recorder()

    assert run_sync(1, recorder.emit, ingest=recorder.ingest, transform=recorder.transform)

    assert recorder.only_tables == {"mp_api": None, "mp_db": None, "eios": None}


def test_run_sync_stops_at_a_failed_ingest() -> None:
    recorder = Recorder()

    def failing_ingest(tenant_slug: str, source_slug: str, **_: object) -> None:
        raise ConnectionError("EIOS unreachable")

    assert not run_sync(3, recorder.emit, ingest=failing_ingest, transform=recorder.transform)

    assert recorder.calls == []
    assert recorder.events[-1] == {
        "event": "failed",
        "step": "ingest:eios_hh",
        "error": "ConnectionError: EIOS unreachable",
    }


def test_run_sync_reports_a_failed_transform() -> None:
    recorder = Recorder()

    def failing_transform(warehouse: str) -> None:
        raise TransformFailed("dbt build failed: model.data_pipeline.fct_orders")

    assert not run_sync(3, recorder.emit, ingest=recorder.ingest, transform=failing_transform)

    assert recorder.events[-1] == {
        "event": "failed",
        "step": "transform",
        "error": "TransformFailed: dbt build failed: model.data_pipeline.fct_orders",
    }


def test_run_sync_reports_an_unknown_tenant_as_a_plan_failure() -> None:
    recorder = Recorder()

    assert not run_sync(999, recorder.emit, ingest=recorder.ingest, transform=recorder.transform)

    assert recorder.calls == []
    assert recorder.events == [
        {
            "event": "failed",
            "step": "plan",
            "error": "No tenants/*.toml has [tenant].tenant_id = 999",
        }
    ]


def record_dbt_commands(monkeypatch: pytest.MonkeyPatch, fail_on: str | None = None) -> list[list[str]]:
    commands: list[list[str]] = []

    def fake_run_dbt(project: str, command: str, args: tuple[str, ...] | list[str] = (), *, target: str) -> None:
        commands.append([target, project, command, *args])
        if command == fail_on:
            raise TransformFailed(f"dbt {command} failed: test.dashboard.some_test")

    monkeypatch.setattr(transform, "run_dbt", fake_run_dbt)
    return commands


def test_sync_refreshes_only_the_speed_layer(monkeypatch: pytest.MonkeyPatch) -> None:
    commands = record_dbt_commands(monkeypatch)

    transform.refresh_speed_layer("pool_1")

    assert commands == [["pool_1", "dashboard", "run", "--select", "tag:speed"]]


def test_batch_build_builds_the_watermark_and_its_readers_after_the_batch_layer(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    commands = record_dbt_commands(monkeypatch)

    transform.build_batch_layer("pool_1")

    # The first build selects nothing that reads the watermark (batch_watermark+), so it passes in a warehouse
    # without one; the second builds and tests the watermark, the speed layer and the serving views.
    assert commands == [
        ["pool_1", "dashboard", "build", "--exclude", "batch_watermark+", "tag:demo"],
        ["pool_1", "dashboard", "build", "--select", "batch_watermark+", "--exclude", "tag:demo"],
    ]


def test_failed_batch_build_leaves_the_watermark(monkeypatch: pytest.MonkeyPatch) -> None:
    commands = record_dbt_commands(monkeypatch, fail_on="build")

    with pytest.raises(TransformFailed):
        transform.build_batch_layer("pool_1")

    assert commands == [["pool_1", "dashboard", "build", "--exclude", "batch_watermark+", "tag:demo"]]


def test_the_demo_data_tests_run_on_their_own_after_the_batch_build(monkeypatch: pytest.MonkeyPatch) -> None:
    commands = record_dbt_commands(monkeypatch)

    transform.check_demo_data("pool_1")

    assert commands == [["pool_1", "dashboard", "test", "--select", "tag:demo"]]


def fail_demo_tests(
    monkeypatch: pytest.MonkeyPatch, rows: dict[str, list[dict[str, Any]]] | Exception
) -> list[tuple[str, str]]:
    """dbt test failing the tests named in `rows`, and dbt show answering with those rows (or raising)."""
    shown: list[tuple[str, str]] = []

    def fake_run_dbt(project: str, command: str, args: Any = (), *, target: str) -> None:
        names = rows if isinstance(rows, dict) else {"assert_demo_tenants_closed_yesterday": []}
        raise TransformFailed("dbt test failed", [f"test.{project}.{name}" for name in names])

    def fake_rows(project: str, target: str) -> dict[str, list[dict[str, Any]]]:
        shown.append((project, target))
        if isinstance(rows, Exception):
            raise rows
        return rows

    monkeypatch.setattr(transform, "run_dbt", fake_run_dbt)
    monkeypatch.setattr(transform, "demo_failure_rows", fake_rows)
    monkeypatch.setattr(transform, "demo_tenant_name", lambda tenant_id: {9001: "kopitiam"}.get(tenant_id))
    return shown


def test_a_stale_demo_tenant_s_failure_names_it_its_last_day_and_the_command(monkeypatch: pytest.MonkeyPatch) -> None:
    shown = fail_demo_tests(
        monkeypatch,
        {
            "assert_demo_tenants_closed_yesterday": [
                {
                    "tenant_id": 9001,
                    "problem": "its orders end 2026-12-02, closed through 2026-12-02; "
                    "yesterday, 2026-12-09, has 0 orders",
                }
            ]
        },
    )

    with pytest.raises(TransformFailed) as failure:
        transform.check_demo_data("pool_1")

    assert str(failure.value) == (
        "A Demo data test failed (dbt test --select tag:demo): Demo Tenant 9001 (kopitiam) in pool_1: its orders end "
        "2026-12-02, closed through 2026-12-02; yesterday, 2026-12-09, has 0 orders. It is behind: extend it with "
        "bin/demo-tenant up kopitiam (on staging, with --stack compose)."
    )
    assert failure.value.failed == ["test.dashboard.assert_demo_tenants_closed_yesterday"]
    assert shown == [("dashboard", "pool_1")]


def test_a_disagreement_is_a_pipeline_bug_and_lists_a_few_rows(monkeypatch: pytest.MonkeyPatch) -> None:
    rows = [{"tenant_id": 9002, "problem": f"on 2026-12-0{day}, raw has 3 orders"} for day in range(1, 8)]
    fail_demo_tests(monkeypatch, {"assert_demo_orders_reach_the_daily_marts": rows})

    with pytest.raises(TransformFailed) as failure:
        transform.check_demo_data("pool_1")

    message = str(failure.value)
    assert message.count("Demo Tenant 9002 in pool_1: on 2026-12-0") == transform.DEMO_ROWS_LISTED
    assert "Its raw orders and its marts disagree: a pipeline bug." in message
    assert "bin/demo-tenant" not in message
    assert message.endswith(
        "assert_demo_orders_reach_the_daily_marts: more rows; dbt show --select "
        "assert_demo_orders_reach_the_daily_marts --limit 100 lists them."
    )


@pytest.mark.parametrize("test", ["assert_demo_orders_have_known_channels", "assert_demo_outlets_have_regions"])
def test_any_other_demo_failure_ends_with_its_own_problem(test: str, monkeypatch: pytest.MonkeyPatch) -> None:
    fail_demo_tests(monkeypatch, {test: [{"tenant_id": 9002, "problem": "a value the map lacks"}]})

    with pytest.raises(TransformFailed) as failure:
        transform.check_demo_data("pool_1")

    assert str(failure.value).endswith(": Demo Tenant 9002 in pool_1: a value the map lacks.")


def test_a_demo_failure_whose_rows_cannot_be_read_still_fails_with_dbt_s_message(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    fail_demo_tests(monkeypatch, TransformFailed("connection refused"))

    with pytest.raises(TransformFailed, match=r"^dbt test failed \(their rows: dbt show --select tag:demo; .*\)$"):
        transform.check_demo_data("pool_1")


def test_a_demo_tenant_s_name_is_its_file_s_slug_with_hyphens() -> None:
    assert transform.demo_tenant_name(9001) == "kopitiam"
    assert transform.demo_tenant_name(987654) is None


def test_a_run_for_another_warehouse_than_the_tenants_fails_before_it_loads() -> None:
    recorder = Recorder()

    assert not run_sync(
        3, recorder.emit, warehouse="silo_hh", ingest=recorder.ingest, transform=recorder.transform
    )

    assert recorder.calls == []
    assert recorder.events == [
        {
            "event": "failed",
            "step": "plan",
            "error": "Tenant 3 is in warehouse pool_1 now (tenants/hh.toml), but this run was queued for "
            "silo_hh: queue it again.",
        }
    ]


def test_dbt_runs_against_the_warehouses_target_with_its_own_target_path(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    invoked: list[list[str]] = []

    class Result:
        success = True

    class FakeRunner:
        def invoke(self, args: list[str]) -> Result:
            invoked.append(args)
            return Result()

    monkeypatch.setattr("dbt.cli.main.dbtRunner", FakeRunner)

    transform.run_dbt("dashboard", "run", ["--select", "tag:speed"], target="pool_1")

    project = transform.project_dir("dashboard")
    assert invoked == [
        [
            "run",
            "--project-dir", str(project),
            "--profiles-dir", str(transform.DBT_DIR),
            "--target", "pool_1",
            "--target-path", str(project / "target" / "pool_1"),
            "--log-path", str(project / "logs" / "pool_1"),
            "--select", "tag:speed",
        ]
    ]


def test_cli_writes_only_events_to_stdout() -> None:
    completed = subprocess.run(
        [sys.executable, "-m", "sync", "--tenant-id", "999"],
        cwd=PROJECT_DIR,
        capture_output=True,
        text=True,
        check=False,
    )

    assert completed.returncode == 1
    assert [json.loads(line) for line in completed.stdout.splitlines()] == [
        {
            "event": "failed",
            "step": "plan",
            "error": "No tenants/*.toml has [tenant].tenant_id = 999",
        }
    ]
