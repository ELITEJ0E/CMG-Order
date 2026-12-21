"""The runner (runner/): each warehouse's queue, claims across warehouses, timeouts, the stuck-run check, refusals,
placement, the nightly and progress.

The queues' tests run against a test database per warehouse (tests/queues.py), each starting from a freshly migrated
schema `pipeline`; they are skipped when the dev Postgres can't be reached.
"""

from __future__ import annotations

import json
import os
import subprocess
import sys
import threading
import time
from collections.abc import Callable, Iterator
from datetime import date, datetime
from datetime import time as clock
from pathlib import Path
from types import SimpleNamespace
from typing import Any
from zoneinfo import ZoneInfo

import psycopg2
import psycopg2.errors
import pytest
from psycopg2.extensions import connection as Connection

from queues import (
    CDP,
    POOL_1,
    SERVER,
    SILO_MK,
    TEST_DATABASES,
    WAREHOUSES,
    connect_to,
    request,
    run_row,
    statuses,
    target_env,
)
from runner import __main__ as runner_main
from runner import child, runs, work
from runner.db import MIGRATIONS_DIR, migrate
from runner.nightly import due_night, queue_nightly
from runner.service import Runner
from runner.settings import (
    Settings,
    SettingsError,
    from_env,
    parse_nightly_at,
    parse_products,
    parse_tenants,
    parse_timeouts,
)
from runner.warehouses import UnknownWarehouse, Warehouse, credentials, named, read_placements, served
from runner.work import KINDS, PLANS, Progress, Run, RunNotActive, WorkFailed, execute, installed_tenant_ids

KL = ZoneInfo("Asia/Kuala_Lumpur")
# Where the tests' Tenants are, unless a test moves them: today's files put every Tenant in pool_1.
# Each Tenant file's placement: tenants/*.toml, with the Demo Tenant kopitiam (9001).
PLACED = {1: "pool_1", 2: "pool_1", 3: "pool_1", 9001: "pool_1", 9003: "pool_1"}


def settings(**overrides: Any) -> Settings:
    values: dict[str, Any] = {
        "products": frozenset({"dashboard", "cdp"}),
        "tenants": frozenset({2, 3}),
        "poll_seconds": 0.05,
        "heartbeat_seconds": 0.1,
        "stale_seconds": 60,
    }
    values.update(overrides)
    return Settings(**values)


def make_runner(
    *,
    placements: dict[int, str] | None = None,
    warehouses: tuple[Warehouse, ...] = WAREHOUSES,
    connect: Callable[[Warehouse], Connection] = connect_to,
    **kwargs: Any,
) -> Runner:
    """A runner over the test warehouses, with `settings(**...)` for the keywords Runner itself doesn't take."""
    own = {key: kwargs.pop(key) for key in ("spawn", "now", "name") if key in kwargs}
    return Runner(settings(**kwargs), warehouses, connect, PLACED if placements is None else placements, **own)


class Done:
    """A run's process that already exited with `code`: what an inline spawn returns."""

    def __init__(self, code: int = 0) -> None:
        self.pid = -1
        self.returncode = code

    def wait(self, timeout: float | None = None) -> int:
        return self.returncode

    def poll(self) -> int | None:
        return self.returncode


def inline_spawn(works: dict[tuple[str, str], Any], ran: list[Run] | None = None) -> Any:
    """Runs the run's work in this process, as runner/child.py would in its own, with `works` for the real ones."""

    def spawn(run: Run, runner: str) -> Done:
        assert run.warehouse is not None
        connection = connect_to(run.warehouse)
        try:
            loaded = runs.load_run(connection, run.id, runner, run.warehouse)
            assert loaded is not None
            if ran is not None:
                ran.append(loaded)
            progress = Progress(lambda steps, step: runs.save_steps(connection, run.id, runner, steps, step))
            error = execute(loaded, progress, works)
            if error is None:
                runs.succeed(connection, run.id, runner)
            else:
                runs.fail(connection, run.id, runner, error)
        finally:
            connection.close()
        return Done(0)

    return spawn


def python_spawn(code: str) -> Any:
    """A run's process that runs `code` instead of the run's work, in its own session as the real one is."""

    def spawn(run: Run, runner: str) -> subprocess.Popen[bytes]:
        return subprocess.Popen([sys.executable, "-c", code], start_new_session=True)

    return spawn


def alive(pid: int) -> bool:
    try:
        os.kill(pid, 0)
    except ProcessLookupError:
        return False
    return True


def succeed_step(run: Run, progress: Progress) -> None:
    progress.plan(["step"])
    with progress.step("step"):
        pass


# --- Requests and duplicates ----------------------------------------------------------------------------------------


def test_a_request_for_work_already_queued_joins_it(pool: Connection) -> None:
    first, queued = request(pool, "dashboard", "sync", 3)
    again, queued_again = request(pool, "dashboard", "sync", 3)

    assert queued and not queued_again
    assert again == first
    assert statuses(pool) == {first: "queued"}


def test_a_request_for_work_already_running_joins_it(cdp: Connection) -> None:
    first, _ = request(cdp, "cdp", "build")
    assert runs.claim_next(cdp, {"cdp"}, "runner-a", lambda kind: 60, "cdp_warehouse") is not None

    assert request(cdp, "cdp", "build") == (first, False)


def test_once_the_work_settled_a_request_queues_a_new_run(pool: Connection) -> None:
    first, _ = request(pool, "dashboard", "sync", 3)
    runs.claim_next(pool, {"dashboard"}, "runner-a", lambda kind: 60, "pool_1")
    runs.succeed(pool, first, "runner-a")

    second, queued = request(pool, "dashboard", "sync", 3)

    assert queued and second != first


def test_other_tenants_or_kinds_are_other_work(pool: Connection) -> None:
    ids = {
        request(pool, "dashboard", "sync", 3)[0],
        request(pool, "dashboard", "sync", 2)[0],
        request(pool, "dashboard", "full_sync", 3)[0],
        request(pool, "dashboard", "batch_build")[0],
    }

    assert len(ids) == 4
    # Work with no Tenant is the same work too (NULLS NOT DISTINCT).
    assert request(pool, "dashboard", "batch_build")[1] is False


def test_the_same_work_in_another_warehouse_is_other_work(queues: dict[str, Connection]) -> None:
    pool_build, _ = request(queues["pool_1"], "dashboard", "batch_build")
    silo_build, queued = request(queues["silo_mk"], "dashboard", "batch_build")

    assert queued
    assert run_row(queues["pool_1"], pool_build)["status"] == run_row(queues["silo_mk"], silo_build)["status"] == "queued"


def test_the_table_refuses_what_no_runner_can_run(pool: Connection) -> None:
    for product, kind, tenant_id in [
        ("crm", "sync", 3),
        ("cdp", "sync", 3),
        ("dashboard", "sync", None),
        ("dashboard", "batch_build", 3),
        ("cdp", "build", 9001),
        # A reset names a Tenant, and only a Demo Tenant: whoever inserts it (the apps' readers may insert any run).
        ("dashboard", "reset_tenant", None),
        ("cdp", "reset_tenant", None),
        ("dashboard", "reset_tenant", 42),
        ("cdp", "reset_tenant", 42),
        ("dashboard", "reset_tenant", 9000),
    ]:
        with pytest.raises(psycopg2.errors.CheckViolation), pool, pool.cursor() as cursor:
            cursor.execute(
                "insert into pipeline.runs (product, kind, tenant_id, requested_by) values (%s, %s, %s, 'test')",
                (product, kind, tenant_id),
            )
    with pytest.raises(runs.RequestRefused, match="needs Tenant"):
        request(pool, "dashboard", "sync")
    with pytest.raises(runs.RequestRefused, match="needs Tenant"):
        request(pool, "cdp", "reset_tenant")
    with pytest.raises(runs.RequestRefused, match="Demo Tenant only, ID 9001 or above, not Tenant 42"):
        request(pool, "dashboard", "reset_tenant", 42)


def test_a_reset_of_a_demo_tenant_is_queued_like_any_run(queues: dict[str, Connection]) -> None:
    dashboard, queued = request(queues["pool_1"], "dashboard", "reset_tenant", 9001)
    cdp_reset, cdp_queued = request(queues["cdp_warehouse"], "cdp", "reset_tenant", 9001)

    assert queued and cdp_queued
    assert request(queues["pool_1"], "dashboard", "reset_tenant", 9001) == (dashboard, False)
    assert request(queues["cdp_warehouse"], "cdp", "reset_tenant", 9001) == (cdp_reset, False)
    assert request(queues["pool_1"], "dashboard", "sync", 9001)[1] is True


# --- Claims ---------------------------------------------------------------------------------------------------------


def test_a_warehouse_s_runs_are_claimed_oldest_first_one_at_a_time(pool: Connection) -> None:
    sync_3, _ = request(pool, "dashboard", "sync", 3)
    sync_2, _ = request(pool, "dashboard", "sync", 2)

    first = runs.claim_next(pool, {"dashboard"}, "runner-a", lambda kind: 60, "pool_1")
    second = runs.claim_next(pool, {"dashboard"}, "runner-b", lambda kind: 60, "pool_1")

    assert first is not None and (first.id, first.timeout_seconds, first.warehouse) == (sync_3, 60, "pool_1")
    assert second is None
    assert statuses(pool) == {sync_3: "running", sync_2: "queued"}
    # The table holds it too: a second running run in the warehouse is refused.
    with pytest.raises(psycopg2.errors.UniqueViolation), pool, pool.cursor() as cursor:
        cursor.execute("update pipeline.runs set status = 'running', runner = 'x' where id = %s", (sync_2,))

    runs.succeed(pool, sync_3, "runner-a")
    after = runs.claim_next(pool, {"dashboard"}, "runner-a", lambda kind: 60, "pool_1")
    assert after is not None and after.id == sync_2


def test_two_runners_claiming_at_once_never_take_the_same_run_or_two_in_one_warehouse(pool: Connection) -> None:
    sync_3, _ = request(pool, "dashboard", "sync", 3)
    sync_2, _ = request(pool, "dashboard", "sync", 2)

    # Runner A has claimed the oldest run, and not committed yet.
    holder = connect_to("pool_1")
    claimed_by_a = runs._claim_once(holder.cursor(), {"dashboard"}, "runner-a", lambda kind: 60, "pool_1")
    assert claimed_by_a is not None and claimed_by_a.id == sync_3

    # Runner B claims meanwhile: SKIP LOCKED passes A's row, and the next collides with A's on runs_one_running once A
    # commits, so B tries again and sees A's run running.
    claimed_by_b: list[Run | None] = []
    other = connect_to("pool_1")
    thread = threading.Thread(
        target=lambda: claimed_by_b.append(runs.claim_next(other, {"dashboard"}, "runner-b", lambda kind: 60, "pool_1"))
    )
    thread.start()
    time.sleep(0.5)
    holder.commit()
    thread.join(timeout=10)
    holder.close()
    other.close()

    assert not thread.is_alive()
    assert claimed_by_b == [None]
    assert statuses(pool) == {sync_3: "running", sync_2: "queued"}
    assert run_row(pool, sync_3)["runner"] == "runner-a"


def test_a_runner_claims_the_oldest_run_across_its_warehouses(queues: dict[str, Connection]) -> None:
    build, _ = request(queues["cdp_warehouse"], "cdp", "build")
    sync_3, _ = request(queues["pool_1"], "dashboard", "sync", 3)
    runner = make_runner()

    first = runner.claim()
    assert first is not None and (first.id, first.warehouse) == (build, "cdp_warehouse")
    second = runner.claim()
    assert second is not None and (second.id, second.warehouse) == (sync_3, "pool_1")
    assert runner.claim() is None


def test_runs_in_two_warehouses_run_at_once_one_per_warehouse(queues: dict[str, Connection]) -> None:
    placements = {1: "silo_mk", 2: "pool_1", 3: "pool_1"}
    pool_build, _ = request(queues["pool_1"], "dashboard", "batch_build")
    sync_3, _ = request(queues["pool_1"], "dashboard", "sync", 3)
    sync_1, _ = request(queues["silo_mk"], "dashboard", "sync", 1)

    claims = [make_runner(placements=placements, name=f"runner-{n}").claim() for n in "abc"]

    assert [(run.id, run.warehouse) for run in claims if run is not None] == [
        (pool_build, "pool_1"),
        (sync_1, "silo_mk"),
    ]
    assert claims[2] is None
    # Tenant 3's Sync waits for pool_1's build; Tenant 1's, in its silo, runs alongside.
    assert statuses(queues["pool_1"]) == {pool_build: "running", sync_3: "queued"}


def test_a_warehouse_that_can_t_be_reached_holds_up_no_other(queues: dict[str, Connection]) -> None:
    sync_3, _ = request(queues["pool_1"], "dashboard", "sync", 3)

    def connect(warehouse: Warehouse) -> Connection:
        if warehouse.name == "silo_mk":
            raise psycopg2.OperationalError("connection refused")
        return connect_to(warehouse)

    runner = make_runner(connect=connect)
    runner.housekeeping()
    claimed = runner.claim()

    assert claimed is not None and claimed.id == sync_3


# --- Running a run --------------------------------------------------------------------------------------------------


def test_a_run_records_each_step_and_succeeds(cdp: Connection) -> None:
    def work(run: Run, progress: Progress) -> None:
        progress.plan(["load", "build"])
        with progress.step("load"):
            pass
        with progress.step("build"):
            pass

    build, _ = request(cdp, "cdp", "build")
    ran: list[Run] = []
    runner = make_runner(spawn=inline_spawn({("cdp", "build"): work}, ran))

    assert runner.run_once() is not None

    row = run_row(cdp, build)
    assert row["status"] == "succeeded"
    assert [(step["step"], step["status"]) for step in row["steps"]] == [("load", "succeeded"), ("build", "succeeded")]
    assert row["finished_at"] is not None and row["error"] is None
    assert ran[0].warehouse == "cdp_warehouse"


def test_a_failed_step_fails_the_run_with_its_error(cdp: Connection) -> None:
    def work(run: Run, progress: Progress) -> None:
        progress.plan(["load", "build"])
        with progress.step("load"):
            raise WorkFailed("No credentials.")

    build, _ = request(cdp, "cdp", "build")
    make_runner(spawn=inline_spawn({("cdp", "build"): work})).run_once()

    row = run_row(cdp, build)
    assert (row["status"], row["step"], row["error"]) == ("failed", "load", "No credentials.")
    assert [(step["step"], step["status"]) for step in row["steps"]] == [("load", "failed"), ("build", "pending")]


def test_the_run_s_own_process_records_it_in_its_warehouse(cdp: Connection, monkeypatch: pytest.MonkeyPatch) -> None:
    """runner/child.py: the process the runner starts for a run, signed in by the warehouse's dbt target."""
    build, _ = request(cdp, "cdp", "build")
    claimed = runs.claim_next(cdp, {"cdp"}, "runner-a", lambda kind: 60, "cdp_warehouse")
    assert claimed is not None
    monkeypatch.setattr(child, "load_env", lambda: None)
    monkeypatch.setattr(child, "execute", lambda run, progress: execute(run, progress, {("cdp", "build"): succeed_step}))
    for name, value in target_env("cdp_warehouse").items():
        monkeypatch.setenv(name, value)

    assert child.main(["cdp_warehouse", str(build), "runner-b"]) == 0  # not its run: nothing done
    assert run_row(cdp, build)["status"] == "running"
    assert child.main(["cdp_warehouse", str(build), "runner-a"]) == 0
    assert run_row(cdp, build)["status"] == "succeeded"


def test_a_run_past_its_timeout_is_stopped_and_failed(cdp: Connection) -> None:
    build, _ = request(cdp, "cdp", "build")
    started: list[int] = []
    spawn = python_spawn("import time; time.sleep(30)")

    def tracked(run: Run, runner: str) -> subprocess.Popen[bytes]:
        process = spawn(run, runner)
        started.append(process.pid)
        return process

    runner = make_runner(timeouts={"build": 1}, spawn=tracked)
    began = time.monotonic()
    runner.run_once()

    assert time.monotonic() - began < 10
    row = run_row(cdp, build)
    assert (row["status"], row["error"], row["timeout_seconds"]) == ("failed", "Timed out after 1 seconds.", 1)
    assert not alive(started[0])


def test_a_run_whose_process_dies_fails(pool: Connection) -> None:
    sync_3, _ = request(pool, "dashboard", "sync", 3)
    make_runner(spawn=python_spawn("raise SystemExit(3)")).run_once()

    row = run_row(pool, sync_3)
    assert (row["status"], row["error"]) == ("failed", "The run's process exited with code 3 before it finished.")


def test_stopping_the_runner_stops_and_fails_its_run(cdp: Connection) -> None:
    build, _ = request(cdp, "cdp", "build")
    runner = make_runner(spawn=python_spawn("import time; time.sleep(30)"))
    threading.Timer(0.5, runner.stopping.set).start()

    runner.run_once()

    row = run_row(cdp, build)
    assert (row["status"], row["error"]) == ("failed", "The runner stopped while the run was running.")


def test_a_runner_heartbeats_its_run_while_it_runs(cdp: Connection) -> None:
    build, _ = request(cdp, "cdp", "build")
    runner = make_runner(spawn=python_spawn("import time; time.sleep(1)"))
    beats: list[datetime] = []
    watcher = threading.Thread(
        target=lambda: [
            (beats.append(run_row(connect_to("cdp_warehouse"), build)["heartbeat_at"]), time.sleep(0.3))
            for _ in range(3)
        ]
    )
    watcher.start()
    runner.run_once()
    watcher.join()

    assert len(set(beats)) > 1


# --- The stuck-run check --------------------------------------------------------------------------------------------


def test_a_running_run_whose_heartbeat_stopped_is_failed(queues: dict[str, Connection]) -> None:
    pool, cdp = queues["pool_1"], queues["cdp_warehouse"]
    stuck, _ = request(pool, "dashboard", "sync", 3)
    alive_run, _ = request(cdp, "cdp", "build")
    runs.claim_next(pool, {"dashboard"}, "crashed-runner", lambda kind: 600, "pool_1")
    runs.claim_next(cdp, {"cdp"}, "live-runner", lambda kind: 600, "cdp_warehouse")
    runs.save_steps(pool, stuck, "crashed-runner", [{"step": "ingest:eios_hh", "status": "running"}], "ingest:eios_hh")
    with pool, pool.cursor() as cursor:
        cursor.execute("update pipeline.runs set heartbeat_at = now() - interval '5 minutes' where id = %s", (stuck,))

    make_runner(stale_seconds=120).housekeeping()

    row = run_row(pool, stuck)
    assert row["status"] == "failed"
    assert row["error"].startswith("The runner stopped while the run was running: no heartbeat since ")
    assert row["steps"][0]["status"] == "failed"
    assert run_row(cdp, alive_run)["status"] == "running"
    # The crashed runner, back from the dead, changes nothing.
    assert runs.succeed(pool, stuck, "crashed-runner") is False
    assert run_row(pool, stuck)["status"] == "failed"


def test_a_running_run_far_past_its_timeout_is_failed_even_with_a_heartbeat(cdp: Connection) -> None:
    wedged, _ = request(cdp, "cdp", "build")
    runs.claim_next(cdp, {"cdp"}, "wedged-runner", lambda kind: 60, "cdp_warehouse")
    with cdp, cdp.cursor() as cursor:
        cursor.execute("update pipeline.runs set started_at = now() - interval '10 minutes' where id = %s", (wedged,))

    make_runner(stale_seconds=120).housekeeping()

    assert (run_row(cdp, wedged)["status"], run_row(cdp, wedged)["error"]) == ("failed", "Timed out after 60 seconds.")


def test_a_run_settled_elsewhere_stops_its_work(cdp: Connection) -> None:
    build, _ = request(cdp, "cdp", "build")
    runs.claim_next(cdp, {"cdp"}, "runner-a", lambda kind: 60, "cdp_warehouse")
    runs.fail(cdp, build, "runner-a", "Timed out after 60 seconds.")
    progress = Progress(lambda steps, step: runs.save_steps(cdp, build, "runner-a", steps, step))

    with pytest.raises(RunNotActive):
        progress.plan(["load"])


# --- Refusals and the queue's limits --------------------------------------------------------------------------------


def test_a_run_for_a_product_not_installed_is_refused(queues: dict[str, Connection]) -> None:
    sync_3, _ = request(queues["pool_1"], "dashboard", "sync", 3)
    build, _ = request(queues["cdp_warehouse"], "cdp", "build")
    runner = make_runner(products=frozenset({"cdp"}), spawn=inline_spawn({("cdp", "build"): succeed_step}))

    ran = runner.run_once()

    assert ran is not None and ran.id == build
    row = run_row(queues["pool_1"], sync_3)
    assert (row["status"], row["error"]) == ("failed", "Product dashboard is not installed here (PIPELINE_PRODUCTS).")
    assert row["runner"] is None and row["started_at"] is None


def test_a_run_of_another_product_than_its_warehouse_s_is_refused(queues: dict[str, Connection]) -> None:
    misplaced, _ = request(queues["pool_1"], "cdp", "build")
    also, _ = request(queues["cdp_warehouse"], "dashboard", "batch_build")

    make_runner().housekeeping()

    assert run_row(queues["pool_1"], misplaced)["error"] == "Warehouse pool_1 holds dashboard runs, not cdp's."
    assert run_row(queues["cdp_warehouse"], also)["error"] == "Warehouse cdp_warehouse holds cdp runs, not dashboard's."


def test_a_run_for_a_tenant_not_installed_is_refused(pool: Connection) -> None:
    sync_1, _ = request(pool, "dashboard", "sync", 1)
    sync_3, _ = request(pool, "dashboard", "sync", 3)

    make_runner(tenants=frozenset({3})).housekeeping()

    assert run_row(pool, sync_1)["error"] == "Tenant 1 is not installed here (PIPELINE_TENANTS)."
    assert run_row(pool, sync_3)["status"] == "queued"


def test_a_tenant_s_run_queued_in_another_warehouse_than_its_file_names_is_refused(
    queues: dict[str, Connection],
) -> None:
    placements = {1: "silo_mk", 2: "pool_1", 3: "pool_1"}
    wrong, _ = request(queues["pool_1"], "dashboard", "sync", 1)
    right, _ = request(queues["silo_mk"], "dashboard", "sync", 1)

    make_runner(tenants=frozenset({1, 2, 3}), placements=placements).housekeeping()

    assert run_row(queues["pool_1"], wrong)["error"] == "Tenant 1 is in warehouse silo_mk (tenants/*.toml), not pool_1."
    assert run_row(queues["silo_mk"], right)["status"] == "queued"


def test_a_cdp_run_of_a_tenant_is_in_the_cdp_s_warehouse_wherever_the_tenant_s_file_puts_it(
    queues: dict[str, Connection],
) -> None:
    reset, _ = request(queues["cdp_warehouse"], "cdp", "reset_tenant", 9001)

    make_runner(tenants=frozenset({9001})).housekeeping()  # 9001's file puts it in pool_1

    assert run_row(queues["cdp_warehouse"], reset)["status"] == "queued"

    make_runner(tenants=frozenset({2, 3})).housekeeping()

    assert run_row(queues["cdp_warehouse"], reset)["error"] == "Tenant 9001 is not installed here (PIPELINE_TENANTS)."


def test_a_dashboard_reset_queued_in_another_warehouse_than_the_tenant_s_is_refused(
    queues: dict[str, Connection],
) -> None:
    wrong, _ = request(queues["silo_mk"], "dashboard", "reset_tenant", 9001)
    right, _ = request(queues["pool_1"], "dashboard", "reset_tenant", 9001)

    make_runner(tenants=frozenset({9001})).housekeeping()

    expected = "Tenant 9001 is in warehouse pool_1 (tenants/*.toml), not silo_mk."
    assert run_row(queues["silo_mk"], wrong)["error"] == expected
    assert run_row(queues["pool_1"], right)["status"] == "queued"


def test_the_runner_refuses_a_reset_of_a_tenant_below_the_demo_tenants() -> None:
    """The table holds no such run (0003), so the runner's own refusal is asked directly."""
    runner = make_runner(tenants=frozenset({1, 2, 3}))
    expected = "reset_tenant names a Demo Tenant only, ID 9001 or above, not Tenant 3."

    assert runner.refusal(POOL_1, "dashboard", "reset_tenant", 3) == expected
    assert runner.refusal(CDP, "cdp", "reset_tenant", 3) == expected
    assert runner.refusal(CDP, "cdp", "reset_tenant", None) == (
        "reset_tenant names a Demo Tenant only, ID 9001 or above, not no Tenant."
    )
    assert runner.refusal(POOL_1, "dashboard", "sync", 3) is None


def test_a_run_that_waited_too_long_is_given_up(queues: dict[str, Connection]) -> None:
    old, _ = request(queues["cdp_warehouse"], "cdp", "build")
    fresh, _ = request(queues["pool_1"], "dashboard", "sync", 3)
    with queues["cdp_warehouse"], queues["cdp_warehouse"].cursor() as cursor:
        cursor.execute("update pipeline.runs set requested_at = now() - interval '7 hours' where id = %s", (old,))

    make_runner(max_wait_seconds=6 * 3600).housekeeping()

    expected = "Waited in the queue for more than 21600 seconds, so it was not run."
    assert run_row(queues["cdp_warehouse"], old)["error"] == expected
    assert run_row(queues["pool_1"], fresh)["status"] == "queued"


# --- Warehouses and placement ---------------------------------------------------------------------------------------


def test_placement_is_each_tenant_s_file() -> None:
    assert read_placements() == PLACED


def test_an_install_serves_its_tenants_warehouses_and_the_cdp_s() -> None:
    placements = {1: "silo_mk", 2: "pool_1", 3: "pool_1"}

    assert served({"dashboard", "cdp"}, {1, 2, 3}, placements) == (CDP, POOL_1, SILO_MK)
    assert served({"dashboard"}, {3}, placements) == (POOL_1,)
    assert served({"cdp"}, {1, 2, 3}, placements) == (CDP,)
    assert served({"dashboard"}, set(), placements) == ()
    assert named("cdp_warehouse").product == "cdp" and named("silo_hh").product == "dashboard"


def test_a_warehouse_is_signed_in_to_as_its_dbt_target_says(tmp_path: Path) -> None:
    profiles = tmp_path / "profiles.yml"
    profiles.write_text(
        """
dashboard:
  outputs:
    pool_1:
      host: "{{ env_var('DBT_POOL_1_HOST', '127.0.0.1') }}"
      port: "{{ env_var('DBT_POOL_1_PORT', '5432') | int }}"
      user: "{{ env_var('DBT_POOL_1_USER', 'dashboard_transform') }}"
      password: "{{ env_var('DBT_POOL_1_PASSWORD', '') }}"
      dbname: "{{ env_var('DBT_POOL_1_DATABASE', 'genie_analytics') }}"
    silo_mk:
      host: db.internal
      port: 6432
      user: "{{ env_var('DBT_SILO_MK_USER') }}"
      dbname: genie_mk
cdp:
  outputs:
    cdp_warehouse:
      host: "{{ env_var('DBT_CDP_WAREHOUSE_HOST', '127.0.0.1') }}"
      user: cdp_transform
      password: "{{ env_var('DBT_CDP_WAREHOUSE_PASSWORD', '') }}"
      dbname: genie_cdp_warehouse
"""
    )
    env_file = tmp_path / ".env"
    env_file.write_text("DBT_POOL_1_PASSWORD=from-file\nDBT_POOL_1_HOST=file-host\n")

    def sign_in(warehouse: Warehouse, env: dict[str, str]) -> Any:
        return credentials(warehouse, env, profiles=profiles, env_file=env_file)

    pool_1 = sign_in(POOL_1, {"DBT_POOL_1_HOST": "postgres", "DBT_POOL_1_PORT": "5433"})
    assert (pool_1.host, pool_1.port, pool_1.dbname, pool_1.user, pool_1.password) == (
        "postgres",  # the environment wins over dbt/.env
        5433,
        "genie_analytics",
        "dashboard_transform",
        "from-file",
    )
    assert sign_in(named("silo_mk"), {"DBT_SILO_MK_USER": "mk_transform"}).connect_kwargs() == {
        "host": "db.internal",
        "port": 6432,
        "dbname": "genie_mk",
        "user": "mk_transform",
    }
    cdp_warehouse = sign_in(CDP, {})
    assert (cdp_warehouse.dbname, cdp_warehouse.user, cdp_warehouse.password) == (
        "genie_cdp_warehouse",
        "cdp_transform",
        None,
    )
    with pytest.raises(UnknownWarehouse, match="needs DBT_SILO_MK_USER"):
        sign_in(named("silo_mk"), {})
    with pytest.raises(UnknownWarehouse, match="silo_hh has no target in dbt profile dashboard"):
        sign_in(named("silo_hh"), {})


def test_the_profiles_sign_in_to_each_warehouse_as_its_transform(tmp_path: Path) -> None:
    """dbt/profiles.yml as it is, with nothing set: each warehouse's transform login, the queue's owner."""

    def sign_in(warehouse: Warehouse) -> tuple[str, str]:
        found = credentials(warehouse, {}, env_file=tmp_path / "none")
        return found.dbname, found.user

    assert sign_in(POOL_1) == ("genie_analytics", "dashboard_transform")
    assert sign_in(CDP) == ("genie_cdp_warehouse", "cdp_transform")


# --- Migrations -----------------------------------------------------------------------------------------------------


def test_the_migrations_run_once_in_each_warehouse(queues: dict[str, Connection]) -> None:
    versions = [path.stem for path in sorted(MIGRATIONS_DIR.glob("*.sql"))]
    assert versions[0] == "0001_runs"

    for connection in queues.values():
        assert migrate(connection) == []
        with connection, connection.cursor() as cursor:
            cursor.execute("select version from pipeline.schema_migrations order by version")
            assert [row[0] for row in cursor.fetchall()] == versions
            cursor.execute(
                "select relname from pg_class where relnamespace = 'pipeline'::regnamespace and relkind = 'r' order by 1"
            )
            assert [row[0] for row in cursor.fetchall()] == ["nightlies", "runs", "schema_migrations"]


@pytest.fixture
def as_reader(queues: dict[str, Connection]) -> Iterator[Callable[..., list[tuple[Any, ...]]]]:
    """Runs SQL in a warehouse as dashboard_reader, read-write as the Dashboard queues a Sync, each statement in a
    transaction of its own that is rolled back. The reader may connect to the Dashboard's test warehouses, not the
    CDP's, as warehouse.sql grants it; the migration grants it the rest."""
    pool = queues["pool_1"]
    with pool, pool.cursor() as cursor:
        cursor.execute("select 1 from pg_roles where rolname = 'dashboard_reader'")
        if cursor.fetchone() is None:
            pytest.skip("No login dashboard_reader on the dev Postgres: run bin/setup.")
    for name, connection in queues.items():
        database = TEST_DATABASES[name]
        with connection, connection.cursor() as cursor:
            # As warehouse.sql closes a warehouse: only its own logins may connect.
            cursor.execute(f"revoke all on database {database} from public")
            if name == "cdp_warehouse":
                cursor.execute(f"revoke connect on database {database} from dashboard_reader")
            else:
                cursor.execute(f"grant connect on database {database} to dashboard_reader")
            cursor.execute("drop schema pipeline cascade")
        migrate(connection)

    def execute(sql: str, warehouse: str = "pool_1") -> list[tuple[Any, ...]]:
        connection = queues[warehouse]
        try:
            with connection.cursor() as cursor:
                cursor.execute("set transaction read write")
                cursor.execute("set local role dashboard_reader")
                cursor.execute(sql)
                return cursor.fetchall() if cursor.description else []
        finally:
            connection.rollback()

    yield execute


def test_the_dashboard_s_reader_can_queue_a_run_and_read_every_run(
    queues: dict[str, Connection], as_reader: Callable[..., list[tuple[Any, ...]]]
) -> None:
    request(queues["pool_1"], "dashboard", "batch_build")

    inserted = as_reader(
        """
        insert into pipeline.runs (product, kind, tenant_id, requested_by, requested_by_user)
        values ('dashboard', 'sync', 3, 'dashboard', '42')
        on conflict do nothing
        returning id
        """
    )
    assert len(inserted) == 1
    assert as_reader("select product, kind, status, steps from pipeline.runs") == [
        ("dashboard", "batch_build", "queued", [])
    ]
    # A Demo Tenant's reset too, and no other Tenant's: the table is the guard.
    assert len(as_reader(
        "insert into pipeline.runs (product, kind, tenant_id, requested_by) "
        "values ('dashboard', 'reset_tenant', 9001, 'dashboard') returning id"
    )) == 1
    with pytest.raises(psycopg2.errors.CheckViolation):
        as_reader(
            "insert into pipeline.runs (product, kind, tenant_id, requested_by) "
            "values ('dashboard', 'reset_tenant', 3, 'dashboard')"
        )
    # Nothing in the CDP's warehouse.
    with pytest.raises(psycopg2.errors.InsufficientPrivilege):
        as_reader("select * from pipeline.runs", "cdp_warehouse")


@pytest.mark.parametrize(
    "sql",
    [
        "insert into pipeline.runs (product, kind, requested_by, status) values ('cdp', 'build', 'x', 'succeeded')",
        "insert into pipeline.runs (product, kind, requested_by, runner) values ('cdp', 'build', 'x', 'me')",
        "update pipeline.runs set status = 'failed'",
        "update pipeline.runs set requested_by = 'x'",
        "delete from pipeline.runs",
        "truncate pipeline.runs",
        "select * from pipeline.nightlies",
        "insert into pipeline.nightlies (night) values ('2026-11-27')",
        "select * from pipeline.schema_migrations",
        "create table pipeline.mine (id int)",
        "alter table pipeline.runs add column mine int",
        "select pg_advisory_xact_lock(1) from pipeline.runs for update",
    ],
)
def test_the_dashboard_s_reader_can_do_nothing_else(
    pool: Connection, as_reader: Callable[..., list[tuple[Any, ...]]], sql: str
) -> None:
    request(pool, "dashboard", "batch_build")

    with pytest.raises(psycopg2.errors.InsufficientPrivilege):
        as_reader(sql)


def test_the_cdp_s_reader_can_queue_its_build_and_do_nothing_else(queues: dict[str, Connection]) -> None:
    """The CDP queues its build as cdp_reader (its Sync Now), as warehouse.sql and 0002 grant it in its warehouse."""
    connection = queues["cdp_warehouse"]
    database = TEST_DATABASES["cdp_warehouse"]
    with connection, connection.cursor() as cursor:
        cursor.execute("select 1 from pg_roles where rolname = 'cdp_reader'")
        if cursor.fetchone() is None:
            pytest.skip("No login cdp_reader on the dev Postgres: run bin/setup.")
        cursor.execute(f"revoke all on database {database} from public")
        cursor.execute(f"grant connect on database {database} to cdp_reader")
        cursor.execute("drop schema pipeline cascade")
    migrate(connection)

    def as_cdp_reader(sql: str) -> list[tuple[Any, ...]]:
        try:
            with connection.cursor() as cursor:
                cursor.execute("set transaction read write")
                cursor.execute("set local role cdp_reader")
                cursor.execute(
                    """
                    insert into pipeline.runs (product, kind, tenant_id, requested_by, requested_by_user)
                    values ('cdp', 'build', null, 'cdp', '42')
                    on conflict do nothing
                    returning id
                    """
                )
                assert cursor.fetchone() is not None
                cursor.execute(sql)
                return cursor.fetchall() if cursor.description else []
        finally:
            connection.rollback()

    assert as_cdp_reader("select product, kind, status, requested_by_user from pipeline.runs") == [
        ("cdp", "build", "queued", "42")
    ]
    assert as_cdp_reader(
        "insert into pipeline.runs (product, kind, tenant_id, requested_by) "
        "values ('cdp', 'reset_tenant', 9001, 'cdp') returning tenant_id"
    ) == [(9001,)]
    with pytest.raises(psycopg2.errors.CheckViolation):
        as_cdp_reader(
            "insert into pipeline.runs (product, kind, tenant_id, requested_by) "
            "values ('cdp', 'reset_tenant', 3, 'cdp')"
        )
    for sql in (
        "update pipeline.runs set status = 'failed'",
        "delete from pipeline.runs",
        "select * from pipeline.nightlies",
    ):
        with pytest.raises(psycopg2.errors.InsufficientPrivilege):
            as_cdp_reader(sql)


# --- The nightly ----------------------------------------------------------------------------------------------------


def test_the_nightly_is_due_from_its_time_for_three_hours() -> None:
    at = clock(3, 0)

    assert due_night(datetime(2026, 11, 27, 2, 59, tzinfo=KL), at, KL) is None
    assert due_night(datetime(2026, 11, 27, 3, 0, tzinfo=KL), at, KL) == date(2026, 11, 27)
    assert due_night(datetime(2026, 11, 26, 20, 30, tzinfo=ZoneInfo("UTC")), at, KL) == date(2026, 11, 27)
    assert due_night(datetime(2026, 11, 27, 5, 59, tzinfo=KL), at, KL) == date(2026, 11, 27)
    assert due_night(datetime(2026, 11, 27, 6, 0, tzinfo=KL), at, KL) is None


def test_the_nightly_queues_each_tenant_s_load_then_the_warehouse_s_build_once_a_night(
    queues: dict[str, Connection],
) -> None:
    night = date(2026, 11, 27)
    pool, cdp = queues["pool_1"], queues["cdp_warehouse"]

    run_ids = queue_nightly(pool, night, POOL_1, [3, 2])
    queue_nightly(cdp, night, CDP, [])

    with pool, pool.cursor() as cursor:
        cursor.execute("select product, kind, tenant_id, requested_by from pipeline.runs order by id")
        assert cursor.fetchall() == [
            ("dashboard", "full_sync", 2, "nightly"),
            ("dashboard", "full_sync", 3, "nightly"),
            ("dashboard", "batch_build", None, "nightly"),
        ]
    with cdp, cdp.cursor() as cursor:
        cursor.execute("select product, kind, tenant_id, requested_by from pipeline.runs order by id")
        assert cursor.fetchall() == [("cdp", "build", None, "nightly")]
    assert run_ids is not None and len(run_ids) == 3
    assert queue_nightly(pool, night, POOL_1, [2, 3]) is None
    assert len(statuses(pool)) == 3


def test_the_nightly_runs_each_warehouse_s_loads_before_its_build_across_warehouses(
    queues: dict[str, Connection], monkeypatch: pytest.MonkeyPatch
) -> None:
    """The runner's own trigger, end to end, with an injected executor: each warehouse queues its nightly once, and each
    warehouse's batch build runs after the loads of the Tenants in it and builds that warehouse (the real batch build
    work, with dbt replaced)."""
    import sync.transform

    order: list[str] = []
    built: list[str] = []
    checked: list[str] = []
    monkeypatch.setattr(sync.transform, "build_batch_layer", built.append)
    monkeypatch.setattr(sync.transform, "check_demo_data", checked.append)

    def record(run: Run, progress: Progress) -> None:
        order.append(f"{run.product} {run.kind} {run.tenant_id or run.warehouse}")
        succeed_step(run, progress)

    def batch_build(run: Run, progress: Progress) -> None:
        order.append(f"{run.product} {run.kind} {run.warehouse}")
        KINDS[("dashboard", "batch_build")](run, progress)

    works = {**{key: record for key in KINDS}, ("dashboard", "batch_build"): batch_build}
    placements = {1: "silo_mk", 2: "pool_1", 3: "pool_1"}

    def at_night(name: str) -> Runner:
        return make_runner(
            nightly_at=clock(3, 0),
            tenants=frozenset({1, 2, 3}),
            placements=placements,
            spawn=inline_spawn(works),
            now=lambda: datetime(2026, 11, 27, 3, 1, tzinfo=KL),
            name=name,
        )

    # A manual Sync asked for before the nightly runs first.
    request(queues["pool_1"], "dashboard", "sync", 3)
    runner = at_night("runner-a")
    while runner.run_once() is not None:
        pass
    # Another runner, at the same night: nothing queued again.
    assert at_night("runner-b").run_once() is None

    assert order == [
        "dashboard sync 3",
        "cdp build cdp_warehouse",
        "dashboard full_sync 2",
        "dashboard full_sync 3",
        "dashboard batch_build pool_1",
        "dashboard full_sync 1",
        "dashboard batch_build silo_mk",
    ]
    assert built == ["pool_1", "silo_mk"]
    assert checked == ["pool_1", "silo_mk"]
    for connection in queues.values():
        assert set(statuses(connection).values()) == {"succeeded"}


# --- The command line -----------------------------------------------------------------------------------------------


@pytest.fixture
def command_line(queues: dict[str, Connection], monkeypatch: pytest.MonkeyPatch) -> Callable[..., int]:
    """`python -m runner …` against the test warehouses: pool_1 and cdp_warehouse, by their dbt targets."""
    monkeypatch.setattr(runner_main, "load_env", lambda: None)
    for name, value in {
        **target_env("pool_1", "cdp_warehouse"),
        "PIPELINE_PRODUCTS": "dashboard,cdp",
        "PIPELINE_TENANTS": "2,3",
    }.items():
        monkeypatch.setenv(name, value)
    return lambda *args: runner_main.main(list(args))


def test_migrate_migrates_each_warehouse_served(
    queues: dict[str, Connection], command_line: Callable[..., int], capsys: pytest.CaptureFixture[str]
) -> None:
    for name in ("pool_1", "cdp_warehouse"):
        with queues[name], queues[name].cursor() as cursor:
            cursor.execute("drop schema pipeline cascade")

    assert command_line("migrate") == 0
    assert command_line("migrate") == 0

    assert capsys.readouterr().out.splitlines() == [
        "cdp_warehouse: migrated 0001_runs, 0002_cdp_reader_queues_builds, 0003_reset_tenant",
        "pool_1: migrated 0001_runs, 0002_cdp_reader_queues_builds, 0003_reset_tenant",
        "cdp_warehouse: migrated nothing to do",
        "pool_1: migrated nothing to do",
    ]


def test_a_request_goes_to_its_warehouse_and_status_reads_them_all(
    queues: dict[str, Connection], command_line: Callable[..., int], capsys: pytest.CaptureFixture[str]
) -> None:
    assert command_line("request", "cdp", "build") == 0
    assert command_line("request", "dashboard", "sync", "--tenant-id", "3") == 0
    assert command_line("request", "dashboard", "batch_build", "--warehouse", "pool_1") == 0
    assert command_line("request", "dashboard", "batch_build") == 2
    assert command_line("request", "dashboard", "batch_build", "--warehouse", "silo_mk") == 2
    assert command_line("request", "dashboard", "sync", "--tenant-id", "3", "--warehouse", "pool_1") == 2
    assert command_line("request", "dashboard", "sync", "--tenant-id", "1") == 2
    capsys.readouterr()

    assert [(row["product"], row["kind"]) for row in runs.recent_runs(queues["cdp_warehouse"], 10)] == [("cdp", "build")]
    assert [(row["kind"], row["tenant_id"]) for row in runs.recent_runs(queues["pool_1"], 10)] == [
        ("batch_build", None),
        ("sync", 3),
    ]
    assert command_line("status", "--limit", "2") == 0
    listed = [json.loads(line) for line in capsys.readouterr().out.splitlines()]
    assert [(row["warehouse"], row["kind"]) for row in listed] == [("pool_1", "sync"), ("pool_1", "batch_build")]


def test_a_reset_goes_to_the_cdp_s_warehouse_or_the_tenant_s(
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("PIPELINE_TENANTS", "2,3,9001")

    assert command_line("request", "cdp", "reset_tenant", "--tenant-id", "9001") == 0  # its file says pool_1
    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001") == 0
    capsys.readouterr()
    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "3") == 2
    assert "Demo Tenant only, ID 9001 or above, not Tenant 3" in capsys.readouterr().err
    assert command_line("request", "cdp", "reset_tenant") == 2
    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--warehouse", "pool_1") == 2

    assert [(row["kind"], row["tenant_id"]) for row in runs.recent_runs(queues["cdp_warehouse"], 10)] == [
        ("reset_tenant", 9001)
    ]
    assert [(row["kind"], row["tenant_id"]) for row in runs.recent_runs(queues["pool_1"], 10)] == [
        ("reset_tenant", 9001)
    ]


def test_a_dry_run_prints_the_kind_s_plan_and_queues_nothing(
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("PIPELINE_TENANTS", "2,3,9001")
    planned: list[Run] = []

    def plan(run: Run, cursor: Any) -> list[str]:
        planned.append(run)
        cursor.execute("select count(*) from pipeline.runs")  # a plan may read
        return [cursor.mogrify("delete from raw_cdp.members where tenant_id = %s", (run.tenant_id,)).decode(), "build"]

    monkeypatch.setitem(work.PLANS, ("cdp", "reset_tenant"), plan)

    assert command_line("request", "cdp", "reset_tenant", "--tenant-id", "9001", "--dry-run") == 0

    assert capsys.readouterr().out.splitlines() == [
        "dry run: cdp reset_tenant of Tenant 9001 in cdp_warehouse would run these; nothing queued",
        "delete from raw_cdp.members where tenant_id = 9001",
        "build",
    ]
    assert planned == [Run(0, "cdp", "reset_tenant", 9001, warehouse="cdp_warehouse")]
    assert all(statuses(connection) == {} for connection in queues.values())


def test_a_dry_run_needs_a_plan_and_can_t_write(
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("PIPELINE_TENANTS", "2,3,9001")
    monkeypatch.delitem(work.PLANS, ("dashboard", "reset_tenant"), raising=False)

    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--dry-run") == 2
    assert "dashboard reset_tenant offers no --dry-run: it has no plan." in capsys.readouterr().err

    def writes(run: Run, cursor: Any) -> list[str]:
        cursor.execute("insert into pipeline.runs (product, kind, requested_by) values ('dashboard', 'sync', 'x')")
        return []

    monkeypatch.setitem(work.PLANS, ("dashboard", "reset_tenant"), writes)
    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--dry-run", "--wait") == 2
    with pytest.raises(psycopg2.errors.ReadOnlySqlTransaction):
        command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--dry-run")
    assert all(statuses(connection) == {} for connection in queues.values())


@pytest.mark.parametrize(
    ("status", "step", "code"),
    [
        ("succeeded", None, 0),
        ("failed", work.DEMO_DATA_STEP, work.EXIT_DEMO_DATA_FAILED),
        ("failed", "build", 1),
        ("failed", None, 1),
    ],
)
def test_request_wait_exits_by_how_the_run_ended(
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
    status: str,
    step: str | None,
    code: int,
) -> None:
    assert work.EXIT_DEMO_DATA_FAILED == 3
    monkeypatch.setattr(
        runner_main.runs, "get_run", lambda connection, run_id: {"status": status, "step": step, "error": "boom"}
    )

    assert command_line("request", "cdp", "build", "--wait") == code

    out = capsys.readouterr().out
    assert ("built its data, but a Demo data test failed: boom" in out) == (code == 3)


# --- Settings -------------------------------------------------------------------------------------------------------


def test_the_installed_products_are_required_and_known() -> None:
    assert parse_products("dashboard, cdp") == {"dashboard", "cdp"}
    assert parse_products("cdp") == {"cdp"}
    with pytest.raises(SettingsError, match="Set PIPELINE_PRODUCTS"):
        parse_products("")
    with pytest.raises(SettingsError, match="unknown products"):
        parse_products("dashboard,crm")


def test_the_installed_tenants_default_to_every_tenant_file() -> None:
    assert installed_tenant_ids() == (1, 2, 3, 9001, 9003)
    assert parse_tenants(None) == {1, 2, 3, 9001, 9003}
    assert parse_tenants("3") == {3}
    with pytest.raises(SettingsError, match="no tenants"):
        parse_tenants("3,99")


def test_the_nightly_time_and_timeouts_are_parsed() -> None:
    assert parse_nightly_at(None) is None
    assert parse_nightly_at("03:00") == clock(3, 0)
    with pytest.raises(SettingsError):
        parse_nightly_at("3am")
    assert parse_timeouts("sync=600, build=7200") == {"sync": 600, "build": 7200}
    assert parse_timeouts("reset_tenant=600") == {"reset_tenant": 600}
    with pytest.raises(SettingsError):
        parse_timeouts("ingest=60")


def test_settings_come_from_the_environment() -> None:
    loaded = from_env({"PIPELINE_PRODUCTS": "cdp", "PIPELINE_TIMEOUTS": "build=60"})

    assert loaded.products == {"cdp"}
    assert loaded.timeout_for("build") == 60
    assert loaded.timeout_for("sync") == 1800
    assert loaded.nightly_at is None


# --- The work -------------------------------------------------------------------------------------------------------


def test_a_tenant_s_sync_records_the_sync_s_steps(monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.run

    real_run_sync = sync.run.run_sync
    calls: list[str] = []
    monkeypatch.setattr(
        sync.run,
        "run_sync",
        lambda tenant_id, emit, all_tables, warehouse: real_run_sync(
            tenant_id,
            emit,
            all_tables=all_tables,
            warehouse=warehouse,
            ingest=lambda tenant, source, only_tables=None: calls.append(f"ingest {source} {only_tables is None}"),
            transform=lambda warehouse: calls.append(f"transform {warehouse}"),
        ),
    )
    saved: list[list[dict[str, Any]]] = []
    progress = Progress(lambda steps, step: saved.append([dict(entry) for entry in steps]) or True)

    assert execute(Run(1, "dashboard", "full_sync", 3, warehouse="pool_1"), progress) is None

    assert calls == ["ingest eios_hh True", "transform pool_1"]
    assert saved[0] == [{"step": "ingest:eios_hh", "status": "pending"}, {"step": "transform", "status": "pending"}]
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("ingest:eios_hh", "succeeded"),
        ("transform", "succeeded"),
    ]


def test_a_failed_sync_fails_the_run_at_its_step(monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.run

    real_run_sync = sync.run.run_sync

    def failing_transform(warehouse: str) -> None:
        raise RuntimeError("dbt failed")

    monkeypatch.setattr(
        sync.run,
        "run_sync",
        lambda tenant_id, emit, all_tables, warehouse: real_run_sync(
            tenant_id,
            emit,
            all_tables=all_tables,
            warehouse=warehouse,
            ingest=lambda *args, **kwargs: None,
            transform=failing_transform,
        ),
    )
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "dashboard", "sync", 3, warehouse="pool_1"), progress)

    assert error == "RuntimeError: dbt failed"
    assert progress.current == "transform"


def test_the_cdp_build_fails_without_credentials(monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.cdp

    monkeypatch.setattr(sync.cdp, "load_cdp_raw", lambda: False)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "cdp", "build", warehouse="cdp_warehouse"), progress)

    assert error is not None and error.startswith("No [sources.cdp.*] credentials")
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("load", "failed"),
        ("build", "pending"),
        ("demo data", "pending"),
    ]


def test_a_batch_build_runs_the_demo_data_tests_after_its_build(monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.transform

    calls: list[str] = []
    monkeypatch.setattr(sync.transform, "build_batch_layer", lambda warehouse: calls.append(f"build {warehouse}"))
    monkeypatch.setattr(sync.transform, "check_demo_data", lambda warehouse: calls.append(f"demo data {warehouse}"))
    progress = Progress(lambda steps, step: True)

    assert execute(Run(1, "dashboard", "batch_build", warehouse="pool_1"), progress) is None
    assert calls == ["build pool_1", "demo data pool_1"]
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("build", "succeeded"),
        ("demo data", "succeeded"),
    ]


def failing_demo_data(warehouse: str | None = None) -> None:
    from sync.transform import TransformFailed

    raise TransformFailed(
        "A Demo data test failed (dbt test --select tag:demo): Demo Tenant 9001 (kopitiam) is behind."
    )


def test_failed_demo_data_tests_fail_the_batch_build_after_its_build(monkeypatch: pytest.MonkeyPatch) -> None:
    """The watermark moved in `build`; the run fails at `demo data`, so the failure shows, and the run built its data
    (work.BUILT_ITS_DATA)."""
    import sync.transform

    built: list[str] = []
    monkeypatch.setattr(sync.transform, "build_batch_layer", built.append)
    monkeypatch.setattr(sync.transform, "check_demo_data", failing_demo_data)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "dashboard", "batch_build", warehouse="pool_1"), progress)

    assert error == (
        "TransformFailed: A Demo data test failed (dbt test --select tag:demo): Demo Tenant 9001 (kopitiam) is behind."
    )
    assert built == ["pool_1"]
    assert progress.current == work.DEMO_DATA_STEP
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("build", "succeeded"),
        ("demo data", "failed"),
    ]


def test_failed_demo_data_tests_fail_the_cdp_build_after_its_build(monkeypatch: pytest.MonkeyPatch) -> None:
    """Every CDP build runs them, whoever asked for it (the CDP's Sync Now too: its pill follows the rule)."""
    import sync.cdp

    calls: list[str] = []
    monkeypatch.setattr(sync.cdp, "load_cdp_raw", lambda: calls.append("load") or True)
    monkeypatch.setattr(sync.cdp, "build_cdp_marts", lambda: calls.append("build"))
    monkeypatch.setattr(sync.cdp, "check_cdp_demo_data", failing_demo_data)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "cdp", "build", warehouse="cdp_warehouse"), progress)

    assert error is not None and "Demo Tenant 9001 (kopitiam) is behind" in error
    assert calls == ["load", "build"]
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("load", "succeeded"),
        ("build", "succeeded"),
        ("demo data", "failed"),
    ]


def test_a_run_that_failed_at_demo_data_built_its_data(pool: Connection) -> None:
    """The rule, as deploy.py reads it: succeeded, or failed at `demo data`; failed anywhere else did not."""
    outcomes = {
        ("succeeded", "build"): True,
        ("failed", work.DEMO_DATA_STEP): True,
        ("failed", "build"): False,
        ("failed", None): False,
        ("queued", None): False,
    }
    with pool, pool.cursor() as cursor:
        for (status, step), built in outcomes.items():
            cursor.execute(
                f"select {work.BUILT_ITS_DATA} from (select %s as status, %s as step) as runs", (status, step)
            )
            assert cursor.fetchone()[0] is built, (status, step)


def test_a_reset_s_work_is_a_demo_tenant_s_only(monkeypatch: pytest.MonkeyPatch) -> None:
    for product, warehouse in (("cdp", "cdp_warehouse"), ("dashboard", "pool_1")):
        progress = Progress(lambda steps, step: True)
        assert execute(Run(1, product, "reset_tenant", 3, warehouse=warehouse), progress) == (
            "reset_tenant names a Demo Tenant only, ID 9001 or above, not Tenant 3."
        )
    with pytest.raises(WorkFailed, match="not no Tenant"):
        work.demo_tenant(Run(1, "cdp", "reset_tenant"))
    assert work.demo_tenant(Run(1, "cdp", "reset_tenant", 9001)) == 9001


@pytest.fixture
def raw_cdp(cdp: Connection) -> Iterator[Connection]:
    """cdp_warehouse's test database with an empty schema `raw_cdp`, dropped again after the test (the test databases
    are shared)."""
    with cdp, cdp.cursor() as cursor:
        cursor.execute("drop schema if exists raw_cdp, raw_cdp_staging cascade")
        cursor.execute("create schema raw_cdp")
    yield cdp
    with cdp, cdp.cursor() as cursor:
        cursor.execute("drop schema if exists raw_cdp, raw_cdp_staging cascade")


def make_raw_cdp_table(
    connection: Connection, table: str, tenants: dict[int, int], dataset: str = "raw_cdp"
) -> None:
    """`<dataset>.<table>` with a row per id, of the Tenant given."""
    with connection, connection.cursor() as cursor:
        cursor.execute(f"create schema if not exists {dataset}")
        cursor.execute(f"create table {dataset}.{table} (id int, tenant_id bigint)")
        for row_id, tenant_id in tenants.items():
            cursor.execute(f"insert into {dataset}.{table} values (%s, %s)", (row_id, tenant_id))


def raw_cdp_rows(connection: Connection, table: str, dataset: str = "raw_cdp") -> dict[int, int]:
    with connection, connection.cursor() as cursor:
        cursor.execute(f"select id, tenant_id from {dataset}.{table} order by id")
        return dict(cursor.fetchall())


# Two of the tables a reset empties, loaded with Tenant 9001's rows and Tenant 1's; the others never loaded.
MEMBERS = {1: 9001, 2: 1, 3: 9001}
ORDERS = {1: 9001, 2: 1}


def test_a_cdp_reset_deletes_the_tenant_s_rows_only_and_skips_a_table_not_loaded(raw_cdp: Connection) -> None:
    make_raw_cdp_table(raw_cdp, "members", MEMBERS)
    make_raw_cdp_table(raw_cdp, "pos_orders", ORDERS)

    assert work.delete_raw_cdp_rows(raw_cdp, 9001) == {
        "raw_cdp.members": 2,
        "raw_cdp.member_consents": None,
        "raw_cdp.pos_orders": 1,
        "raw_cdp.pos_order_lines": None,
        "raw_cdp.pos_order_payments": None,
        "raw_cdp.segment_memberships": None,
        "raw_cdp_staging.members": None,
        "raw_cdp_staging.member_consents": None,
        "raw_cdp_staging.pos_orders": None,
        "raw_cdp_staging.pos_order_lines": None,
        "raw_cdp_staging.pos_order_payments": None,
        "raw_cdp_staging.segment_memberships": None,
    }
    assert raw_cdp_rows(raw_cdp, "members") == {2: 1}
    assert raw_cdp_rows(raw_cdp, "pos_orders") == {2: 1}


def test_a_cdp_reset_also_deletes_the_tenant_s_rows_from_dlt_s_staging_twin(raw_cdp: Connection) -> None:
    make_raw_cdp_table(raw_cdp, "members", MEMBERS)
    make_raw_cdp_table(raw_cdp, "pos_order_payments", ORDERS, "raw_cdp_staging")  # no raw twin; members has none

    deleted = work.delete_raw_cdp_rows(raw_cdp, 9001)

    assert deleted["raw_cdp.members"] == 2
    assert deleted["raw_cdp_staging.members"] is None  # a staging table not there is skipped, no error
    assert deleted["raw_cdp_staging.pos_order_payments"] == 1
    assert raw_cdp_rows(raw_cdp, "pos_order_payments", "raw_cdp_staging") == {2: 1}


def test_a_cdp_reset_that_fails_part_way_deletes_nothing(raw_cdp: Connection) -> None:
    make_raw_cdp_table(raw_cdp, "members", MEMBERS)
    make_raw_cdp_table(raw_cdp, "pos_orders", ORDERS)
    with raw_cdp, raw_cdp.cursor() as cursor:
        cursor.execute("create table raw_cdp.pos_order_lines (id int)")  # no tenant_id: its delete fails

    with pytest.raises(psycopg2.errors.UndefinedColumn):
        work.delete_raw_cdp_rows(raw_cdp, 9001)

    assert raw_cdp_rows(raw_cdp, "members") == MEMBERS
    assert raw_cdp_rows(raw_cdp, "pos_orders") == ORDERS


@pytest.fixture
def cdp_loader(raw_cdp: Connection, monkeypatch: pytest.MonkeyPatch) -> Connection:
    """`raw_cdp` (above), with the CDP warehouse's loader signed in to its test database, as its superuser."""
    from ingestion.destination import warehouse_credentials

    for field, value in {
        "HOST": SERVER["host"],
        "PORT": SERVER["port"],
        "DATABASE": TEST_DATABASES["cdp_warehouse"],
        "USERNAME": SERVER["user"],
        "PASSWORD": SERVER["password"],
    }.items():
        monkeypatch.setenv(f"DESTINATION__CDP_WAREHOUSE__CREDENTIALS__{field}", str(value))
    # The loader's login is the test database's, never the dev warehouse's.
    assert warehouse_credentials("cdp_warehouse").database == TEST_DATABASES["cdp_warehouse"]
    return raw_cdp


def test_a_cdp_reset_deletes_then_builds(cdp_loader: Connection, monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.cdp

    raw_cdp = cdp_loader
    make_raw_cdp_table(raw_cdp, "members", MEMBERS)
    built: list[dict[int, int]] = []
    monkeypatch.setattr(sync.cdp, "build_cdp_marts", lambda: built.append(raw_cdp_rows(raw_cdp, "members")))
    progress = Progress(lambda steps, step: True)

    assert execute(Run(1, "cdp", "reset_tenant", 9001, warehouse="cdp_warehouse"), progress) is None

    assert built == [{2: 1}]  # the build saw the rows deleted
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("delete", "succeeded"),
        ("build", "succeeded"),
    ]

    def failing_build() -> None:
        raise RuntimeError("dbt failed")

    monkeypatch.setattr(sync.cdp, "build_cdp_marts", failing_build)
    progress = Progress(lambda steps, step: True)
    error = execute(Run(2, "cdp", "reset_tenant", 9001, warehouse="cdp_warehouse"), progress)
    assert error == "RuntimeError: dbt failed"
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("delete", "succeeded"),
        ("build", "failed"),
    ]

    progress = Progress(lambda steps, step: True)
    assert execute(Run(3, "cdp", "reset_tenant", 9001, warehouse="pool_1"), progress) == (
        "The CDP resets in cdp_warehouse only, not pool_1."
    )
    assert progress.steps == []


def test_a_cdp_reset_whose_delete_fails_never_builds(cdp_loader: Connection, monkeypatch: pytest.MonkeyPatch) -> None:
    import sync.cdp

    make_raw_cdp_table(cdp_loader, "members", MEMBERS)
    with cdp_loader, cdp_loader.cursor() as cursor:
        cursor.execute("create table raw_cdp.pos_order_lines (id int)")  # no tenant_id: its delete fails
    built: list[bool] = []
    monkeypatch.setattr(sync.cdp, "build_cdp_marts", lambda: built.append(True))
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "cdp", "reset_tenant", 9001, warehouse="cdp_warehouse"), progress)

    assert error is not None and error.startswith("UndefinedColumn:")
    assert progress.current == "delete"
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("delete", "failed"),
        ("build", "pending"),
    ]
    assert built == []
    assert raw_cdp_rows(cdp_loader, "members") == MEMBERS


def test_a_cdp_reset_deletes_signed_in_as_the_loader(monkeypatch: pytest.MonkeyPatch) -> None:
    """The transform can't write raw (ADR-044): the delete signs in with dlt's credentials for the warehouse."""
    import ingestion.destination

    asked: list[str] = []
    signed_in: list[dict[str, Any]] = []

    def loader_credentials(warehouse: str) -> Any:
        asked.append(warehouse)
        return SimpleNamespace(
            host="loader-host",
            port=6543,
            database="loader_db",
            username="the_loader",
            password="secret",
            connect_timeout=7,
        )

    def connect(**kwargs: Any) -> Any:
        signed_in.append(kwargs)
        raise psycopg2.OperationalError("not connecting in this test")

    monkeypatch.setattr(ingestion.destination, "warehouse_credentials", loader_credentials)
    monkeypatch.setattr(psycopg2, "connect", connect)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "cdp", "reset_tenant", 9001, warehouse="cdp_warehouse"), progress)

    assert error == "OperationalError: not connecting in this test"
    assert asked == ["cdp_warehouse"]
    assert [{key: kwargs[key] for key in ("user", "password", "host", "port", "dbname")} for kwargs in signed_in] == [
        {"user": "the_loader", "password": "secret", "host": "loader-host", "port": 6543, "dbname": "loader_db"}
    ]


def test_a_cdp_reset_s_dry_run_prints_its_deletes_and_changes_nothing(
    raw_cdp: Connection,
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("PIPELINE_TENANTS", "2,3,9001")
    make_raw_cdp_table(raw_cdp, "members", MEMBERS)
    make_raw_cdp_table(raw_cdp, "pos_orders", ORDERS)
    make_raw_cdp_table(raw_cdp, "pos_order_payments", ORDERS, "raw_cdp_staging")

    assert command_line("request", "cdp", "reset_tenant", "--tenant-id", "9001", "--dry-run") == 0

    assert capsys.readouterr().out.splitlines() == [
        "dry run: cdp reset_tenant of Tenant 9001 in cdp_warehouse would run these; nothing queued",
        "delete from raw_cdp.members where tenant_id = 9001;",
        "-- raw_cdp.member_consents: no such table yet, skipped",
        "delete from raw_cdp.pos_orders where tenant_id = 9001;",
        "-- raw_cdp.pos_order_lines: no such table yet, skipped",
        "-- raw_cdp.pos_order_payments: no such table yet, skipped",
        "-- raw_cdp.segment_memberships: no such table yet, skipped",
        "-- raw_cdp_staging.members: no such table yet, skipped",
        "-- raw_cdp_staging.member_consents: no such table yet, skipped",
        "-- raw_cdp_staging.pos_orders: no such table yet, skipped",
        "-- raw_cdp_staging.pos_order_lines: no such table yet, skipped",
        "delete from raw_cdp_staging.pos_order_payments where tenant_id = 9001;",
        "-- raw_cdp_staging.segment_memberships: no such table yet, skipped",
        "-- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)",
    ]
    assert raw_cdp_rows(raw_cdp, "members") == MEMBERS
    assert raw_cdp_rows(raw_cdp, "pos_orders") == ORDERS
    assert all(statuses(connection) == {} for connection in queues.values())


# The schemas a Dashboard reset's tests make in pool_1's test database: dbt's, and Kopitiam's raw dataset (Tenant 9001,
# tenants/kopitiam.toml) with dlt's `_staging` twin.
RESET_SCHEMAS = ("core", "marts", "staging", "raw_kopitiam_genie", "raw_kopitiam_genie_staging")
# Tenant 9001's rows and Tenant 1's, by table (and one view over a table), as id: tenant_id::text.
WAREHOUSE_ROWS = {
    "core.dim_outlets": {1: "9001", 2: "1"},
    "marts.fct_orders": {1: "9001", 2: "9001", 3: "1"},
    "marts.v_orders": {1: "9001", 2: "9001", 3: "1"},
    "staging.seed_display_aliases": {1: "9001", 2: "1"},
}
WAREHOUSE_ROWS_AFTER = {
    "core.dim_outlets": {2: "1"},
    "marts.fct_orders": {3: "1"},
    "marts.v_orders": {3: "1"},
    "staging.seed_display_aliases": {2: "1"},
}


@pytest.fixture
def dashboard_warehouse(pool: Connection) -> Iterator[Connection]:
    """pool_1's test database with Tenant 9001's rows and Tenant 1's in core, marts and staging (one table with
    tenant_id as text, one view, one table without a tenant_id), and Kopitiam's raw schemas; all dropped again after the
    test (the test databases are shared)."""

    def drop() -> None:
        with pool, pool.cursor() as cursor:
            for schema in RESET_SCHEMAS:
                cursor.execute(f"drop schema if exists {schema} cascade")

    drop()
    with pool, pool.cursor() as cursor:
        for schema in RESET_SCHEMAS:
            cursor.execute(f"create schema {schema}")
        cursor.execute("create table core.dim_outlets (id int, tenant_id bigint)")
        cursor.execute("insert into core.dim_outlets values (1, 9001), (2, 1)")
        cursor.execute("create table core.dim_dates (day int)")
        cursor.execute("insert into core.dim_dates values (1)")
        cursor.execute("create table marts.fct_orders (id int, tenant_id bigint)")
        cursor.execute("insert into marts.fct_orders values (1, 9001), (2, 9001), (3, 1)")
        cursor.execute("create view marts.v_orders as select * from marts.fct_orders")
        cursor.execute("create table staging.seed_display_aliases (id int, tenant_id text)")
        cursor.execute("insert into staging.seed_display_aliases values (1, '9001'), (2, '1')")
        cursor.execute("create table raw_kopitiam_genie.orders (id int)")
        cursor.execute("create table raw_kopitiam_genie_staging.orders (id int)")
    yield pool
    drop()


def warehouse_rows(connection: Connection) -> dict[str, dict[int, str]]:
    rows = {}
    with connection, connection.cursor() as cursor:
        for name in WAREHOUSE_ROWS:
            cursor.execute(f"select id, tenant_id::text from {name} order by id")
            rows[name] = dict(cursor.fetchall())
    return rows


def raw_schemas(connection: Connection) -> set[str]:
    with connection, connection.cursor() as cursor:
        cursor.execute("select nspname from pg_namespace where nspname like 'raw\\_kopitiam\\_genie%'")
        return {row[0] for row in cursor.fetchall()}


def finished_run(connection: Connection, kind: str, tenant_id: int) -> int:
    run_id, _ = request(connection, "dashboard", kind, tenant_id)
    with connection, connection.cursor() as cursor:
        cursor.execute("update pipeline.runs set status = 'failed', finished_at = now() where id = %s", (run_id,))
    return run_id


def refuse_deletes_from_staging(connection: Connection) -> None:
    """A trigger that fails the delete from staging, the last schema a reset deletes from."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "create function staging.refuse() returns trigger language plpgsql as $$ begin raise exception 'refused'; "
            "end $$"
        )
        cursor.execute(
            "create trigger refuse before delete on staging.seed_display_aliases for each row "
            "execute function staging.refuse()"
        )


@pytest.fixture
def dlt_pipelines(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> Path:
    """dlt's pipelines dir, a temporary one, with Kopitiam's genie pipeline's folder and another Tenant's."""
    import dlt.common.pipeline

    pipelines = tmp_path / "pipelines"
    (pipelines / "kopitiam_genie").mkdir(parents=True)
    (pipelines / "kopitiam_genie" / "state.json").write_text("{}")
    (pipelines / "hh_eios_hh").mkdir()
    monkeypatch.setattr(dlt.common.pipeline, "get_dlt_pipelines_dir", lambda: str(pipelines))
    return pipelines


@pytest.fixture
def dashboard_logins(
    dashboard_warehouse: Connection, dlt_pipelines: Path, monkeypatch: pytest.MonkeyPatch
) -> Connection:
    """`dashboard_warehouse` (above), with pool_1's transform (its dbt target) and loader (dlt's destination) signed in
    to its test database, as its superuser."""
    from ingestion.destination import warehouse_credentials

    for name, value in target_env("pool_1").items():
        monkeypatch.setenv(name, value)
    for field, value in {
        "HOST": SERVER["host"],
        "PORT": SERVER["port"],
        "DATABASE": TEST_DATABASES["pool_1"],
        "USERNAME": SERVER["user"],
        "PASSWORD": SERVER["password"],
    }.items():
        monkeypatch.setenv(f"DESTINATION__POOL_1__CREDENTIALS__{field}", str(value))
    # Both logins are the test database's, never the dev warehouse's.
    assert credentials(POOL_1).dbname == TEST_DATABASES["pool_1"]
    assert warehouse_credentials("pool_1").database == TEST_DATABASES["pool_1"]
    return dashboard_warehouse


def test_a_dashboard_reset_deletes_the_tenant_s_rows_only(dashboard_warehouse: Connection) -> None:
    pool = dashboard_warehouse
    finished_run(pool, "sync", 9001)
    other, _ = request(pool, "dashboard", "sync", 1)
    this, _ = request(pool, "dashboard", "reset_tenant", 9001)

    assert work.delete_tenant_rows(pool, 9001, this) == {
        "core.dim_outlets": 1,
        "marts.fct_orders": 2,
        "staging.seed_display_aliases": 1,
        "pipeline.runs": 1,
    }
    assert warehouse_rows(pool) == WAREHOUSE_ROWS_AFTER
    assert statuses(pool) == {other: "queued", this: "queued"}
    assert raw_schemas(pool) == {"raw_kopitiam_genie", "raw_kopitiam_genie_staging"}


def test_a_dashboard_reset_that_fails_part_way_deletes_nothing(dashboard_warehouse: Connection) -> None:
    pool = dashboard_warehouse
    refuse_deletes_from_staging(pool)
    finished = finished_run(pool, "sync", 9001)

    with pytest.raises(psycopg2.errors.RaiseException, match="refused"):
        work.delete_tenant_rows(pool, 9001, 0)

    assert warehouse_rows(pool) == WAREHOUSE_ROWS
    assert statuses(pool) == {finished: "failed"}


def test_a_dashboard_reset_waits_for_the_tenant_s_other_runs(dashboard_warehouse: Connection) -> None:
    pool = dashboard_warehouse
    waiting, _ = request(pool, "dashboard", "sync", 9001)
    this, _ = request(pool, "dashboard", "reset_tenant", 9001)

    with pytest.raises(WorkFailed, match=rf"^Tenant 9001 has run {waiting} \(dashboard sync\) queued: wait for it"):
        work.delete_tenant_rows(pool, 9001, this)

    assert warehouse_rows(pool) == WAREHOUSE_ROWS
    assert statuses(pool) == {waiting: "queued", this: "queued"}


# A role that is no superuser, for the reset's privilege check (roles are the server's: dropped after each test).
RESET_LOGIN = "genie_runner_testing_reset"


@pytest.fixture
def reset_login(dashboard_warehouse: Connection) -> Iterator[Connection]:
    """A connection to pool_1's test database as RESET_LOGIN (`set role`), with usage on core, marts, staging and
    pipeline, and select and delete on their tables but two: it can't delete from marts.fct_orders, and has no
    privilege at all on marts.mart_members (Tenant 9001's row 1), as a table a superuser's dbt build left owned by
    postgres on dev."""
    pool = dashboard_warehouse

    def drop_role() -> None:
        with pool, pool.cursor() as cursor:
            cursor.execute("select 1 from pg_roles where rolname = %s", (RESET_LOGIN,))
            if cursor.fetchone() is not None:
                cursor.execute(f"drop owned by {RESET_LOGIN}")
                cursor.execute(f"drop role {RESET_LOGIN}")

    drop_role()
    with pool, pool.cursor() as cursor:
        cursor.execute(f"create role {RESET_LOGIN} nologin")
        cursor.execute(f"grant usage on schema core, marts, staging, pipeline to {RESET_LOGIN}")
        cursor.execute(f"grant select, delete on all tables in schema core, marts, staging, pipeline to {RESET_LOGIN}")
        cursor.execute(f"revoke delete on marts.fct_orders from {RESET_LOGIN}")
        cursor.execute("create table marts.mart_members (id int, tenant_id bigint)")
        cursor.execute("insert into marts.mart_members values (1, 9001)")
    connection = connect_to("pool_1")
    with connection, connection.cursor() as cursor:
        cursor.execute(f"set role {RESET_LOGIN}")
    yield connection
    connection.close()
    drop_role()


def test_a_dashboard_reset_refuses_a_table_its_login_can_t_delete_from(
    reset_login: Connection, dashboard_warehouse: Connection
) -> None:
    pool = dashboard_warehouse
    finished = finished_run(pool, "sync", 9001)
    owner = SERVER["user"]
    refusal = (
        f"{RESET_LOGIN} can't delete from marts.fct_orders (owner {owner}), marts.mart_members (owner {owner}), so the "
        f"reset deletes nothing rather than leave Tenant 9001's rows there. Make {RESET_LOGIN} own each, as the "
        f"superuser (alter table marts.fct_orders owner to {RESET_LOGIN}; alter table marts.mart_members owner to "
        f"{RESET_LOGIN};), or rebuild them as {RESET_LOGIN}; then reset again."
    )

    with pytest.raises(WorkFailed) as raised:
        work.delete_tenant_rows(reset_login, 9001, 0)
    assert str(raised.value) == refusal
    with reset_login, reset_login.cursor() as cursor:
        cursor.execute("set transaction read only")
        plan = work.dashboard_reset_plan(Run(0, "dashboard", "reset_tenant", 9001, warehouse="pool_1"), cursor)
    assert plan == [f"-- refused: {refusal}"]
    assert warehouse_rows(pool) == WAREHOUSE_ROWS
    assert statuses(pool) == {finished: "failed"}

    # Once it may delete from every table, the same login resets the Tenant, the table it couldn't see included.
    with pool, pool.cursor() as cursor:
        cursor.execute(f"grant delete on marts.fct_orders to {RESET_LOGIN}")
        cursor.execute(f"grant select, delete on marts.mart_members to {RESET_LOGIN}")
    assert work.delete_tenant_rows(reset_login, 9001, 0) == {
        "core.dim_outlets": 1,
        "marts.fct_orders": 2,
        "marts.mart_members": 1,
        "staging.seed_display_aliases": 1,
        "pipeline.runs": 1,
    }
    assert warehouse_rows(pool) == WAREHOUSE_ROWS_AFTER


def test_a_dashboard_reset_deletes_from_a_partitioned_table_not_its_partitions(dashboard_warehouse: Connection) -> None:
    pool = dashboard_warehouse
    with pool, pool.cursor() as cursor:
        cursor.execute("create table marts.fct_visits (id int, tenant_id bigint) partition by list (tenant_id)")
        cursor.execute("create table marts.fct_visits_9001 partition of marts.fct_visits for values in (9001)")
        cursor.execute("create table marts.fct_visits_others partition of marts.fct_visits default")
        cursor.execute("insert into marts.fct_visits values (1, 9001), (2, 1)")
        assert [name for name, _ in work.tenant_row_deletes(cursor, 9001)] == [
            "core.dim_outlets",
            "marts.fct_orders",
            "marts.fct_visits",
            "staging.seed_display_aliases",
        ]

    assert work.delete_tenant_rows(pool, 9001, 0)["marts.fct_visits"] == 1
    with pool, pool.cursor() as cursor:
        cursor.execute("select id, tenant_id from marts.fct_visits order by id")
        assert cursor.fetchall() == [(2, 1)]


def test_a_dashboard_reset_deletes_drops_and_forgets_dlt_s_state(
    dashboard_logins: Connection, dlt_pipelines: Path
) -> None:
    pool = dashboard_logins
    finished_run(pool, "sync", 9001)
    this, _ = request(pool, "dashboard", "reset_tenant", 9001)
    run = Run(this, "dashboard", "reset_tenant", 9001, warehouse="pool_1")

    # A second run finishes a reset as well as the first: requesting it again is how a failed one is finished.
    for _ in range(2):
        progress = Progress(lambda steps, step: True)
        assert execute(run, progress) is None
        assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
            ("delete", "succeeded"),
            ("raw", "succeeded"),
            ("dlt state", "succeeded"),
        ]
        assert warehouse_rows(pool) == WAREHOUSE_ROWS_AFTER
        assert raw_schemas(pool) == set()
        assert not (dlt_pipelines / "kopitiam_genie").exists()
        assert (dlt_pipelines / "hh_eios_hh").is_dir()
        assert statuses(pool) == {this: "queued"}

    progress = Progress(lambda steps, step: True)
    assert execute(Run(this, "dashboard", "reset_tenant", 9001, warehouse="silo_mk"), progress) == (
        "Tenant 9001 is in warehouse pool_1, not silo_mk."
    )
    assert progress.steps == []


def test_a_dashboard_reset_whose_delete_fails_never_drops_or_forgets(
    dashboard_logins: Connection, dlt_pipelines: Path
) -> None:
    pool = dashboard_logins
    refuse_deletes_from_staging(pool)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "dashboard", "reset_tenant", 9001, warehouse="pool_1"), progress)

    assert error is not None and error.startswith("RaiseException: refused")
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("delete", "failed"),
        ("raw", "pending"),
        ("dlt state", "pending"),
    ]
    assert warehouse_rows(pool) == WAREHOUSE_ROWS
    assert raw_schemas(pool) == {"raw_kopitiam_genie", "raw_kopitiam_genie_staging"}
    assert (dlt_pipelines / "kopitiam_genie" / "state.json").is_file()


def test_a_dashboard_reset_deletes_as_the_transform_and_drops_as_the_loader(monkeypatch: pytest.MonkeyPatch) -> None:
    """The transform can't write raw, nor the loader dbt's schemas (ADR-044): `delete` signs in with the warehouse's
    dbt target, `raw` with dlt's credentials for it."""
    import ingestion.destination
    import runner.db

    for name, value in target_env("pool_1").items():
        monkeypatch.setenv(name, value)
    transform: list[str] = []
    asked: list[str] = []
    loader: list[dict[str, Any]] = []

    def connect_transform(database: Any) -> Any:
        transform.append(database.user)
        return SimpleNamespace(close=lambda: None)

    def loader_credentials(warehouse: str) -> Any:
        asked.append(warehouse)
        return SimpleNamespace(
            host="loader-host", port=6543, database="loader_db", username="the_loader", password="secret",
            connect_timeout=7,
        )

    def connect(**kwargs: Any) -> Any:
        loader.append(kwargs)
        raise psycopg2.OperationalError("not connecting in this test")

    monkeypatch.setattr(runner.db, "connect", connect_transform)
    monkeypatch.setattr(work, "delete_tenant_rows", lambda connection, tenant_id, run_id: {})
    monkeypatch.setattr(ingestion.destination, "warehouse_credentials", loader_credentials)
    monkeypatch.setattr(psycopg2, "connect", connect)
    progress = Progress(lambda steps, step: True)

    error = execute(Run(1, "dashboard", "reset_tenant", 9001, warehouse="pool_1"), progress)

    assert error == "OperationalError: not connecting in this test"
    assert transform == [SERVER["user"]]  # pool_1's dbt target, as target_env set it
    assert asked == ["pool_1"]
    assert [{key: kwargs[key] for key in ("user", "password", "host", "port", "dbname")} for kwargs in loader] == [
        {"user": "the_loader", "password": "secret", "host": "loader-host", "port": 6543, "dbname": "loader_db"}
    ]
    assert [(entry["step"], entry["status"]) for entry in progress.steps] == [
        ("delete", "succeeded"),
        ("raw", "failed"),
        ("dlt state", "pending"),
    ]


def test_a_dashboard_reset_refuses_a_tenant_with_a_real_source(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    import ingestion.tenant_config

    tenants = {
        "demo": '[tenant]\ntenant_id = 9002\nwarehouse = "pool_1"\n[sources.genie]\ndata_source_id = 9002\n'
        "[sources.eios]\ndata_source_id = 9102\n",
        "bare": '[tenant]\ntenant_id = 9003\nwarehouse = "pool_1"\n',
        "odd": '[tenant]\ntenant_id = 9004\nwarehouse = "pool_1"\n[sources.genie]\ndata_source_id = 9004\n'
        'dataset_name = "core"\n',
    }
    for slug, text in tenants.items():
        (tmp_path / f"{slug}.toml").write_text(text)
    monkeypatch.setattr(ingestion.tenant_config, "TENANTS_DIR", tmp_path)

    for tenant_id, refusal in {
        9002: "Tenant 9002 (tenants/demo.toml) loads eios, not only genie: only a Tenant whose every source is "
        "generated can be reset.",
        9003: "Tenant 9003 (tenants/bare.toml) has no source, so it is no Demo Tenant: not reset.",
        9004: "Tenant 9004 (tenants/odd.toml) loads into core, which is no raw dataset (raw_…): not dropping it.",
        9005: "No tenants/*.toml has Tenant 9005, so there is nothing to reset.",
    }.items():
        progress = Progress(lambda steps, step: True)
        assert execute(Run(1, "dashboard", "reset_tenant", tenant_id, warehouse="pool_1"), progress) == refusal
        assert progress.steps == []


def test_dlt_s_state_is_removed_only_from_its_pipeline_s_folder(tmp_path: Path) -> None:
    for directory in (tmp_path / "other", Path("/kopitiam_genie"), Path("pipelines/kopitiam_genie")):
        with pytest.raises(WorkFailed, match="it isn't a dlt pipeline folder named kopitiam_genie"):
            work.remove_dlt_state(directory, "kopitiam_genie")
    folder = tmp_path / "kopitiam_genie"
    assert work.remove_dlt_state(folder, "kopitiam_genie") is False
    folder.mkdir()
    (folder / "state.json").write_text("{}")
    assert work.remove_dlt_state(folder, "kopitiam_genie") is True
    assert not folder.exists()


def test_a_dashboard_reset_s_dry_run_prints_its_statements_and_changes_nothing(
    dashboard_warehouse: Connection,
    dlt_pipelines: Path,
    queues: dict[str, Connection],
    command_line: Callable[..., int],
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    pool = dashboard_warehouse
    monkeypatch.setenv("PIPELINE_TENANTS", "2,3,9001")
    header = "dry run: dashboard reset_tenant of Tenant 9001 in pool_1 would run these; nothing queued"

    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--dry-run") == 0

    assert capsys.readouterr().out.splitlines() == [
        header,
        "-- checks passed: Tenant 9001 (tenants/kopitiam.toml) loads only genie, in pool_1; no other run of it is "
        "queued or running",
        "-- step delete, as the transform, in one transaction:",
        """delete from "core"."dim_outlets" where tenant_id::text = '9001';""",
        """delete from "marts"."fct_orders" where tenant_id::text = '9001';""",
        """delete from "staging"."seed_display_aliases" where tenant_id::text = '9001';""",
        "delete from pipeline.runs where tenant_id = 9001 and status in ('succeeded', 'failed');",
        "-- step raw, as the loader, in one transaction:",
        'drop schema if exists "raw_kopitiam_genie", "raw_kopitiam_genie_staging" cascade;',
        f"-- step dlt state: remove {dlt_pipelines / 'kopitiam_genie'}",
    ]
    assert warehouse_rows(pool) == WAREHOUSE_ROWS
    assert raw_schemas(pool) == {"raw_kopitiam_genie", "raw_kopitiam_genie_staging"}
    assert (dlt_pipelines / "kopitiam_genie").is_dir()
    assert all(statuses(connection) == {} for connection in queues.values())

    waiting, _ = request(pool, "dashboard", "sync", 9001)
    assert command_line("request", "dashboard", "reset_tenant", "--tenant-id", "9001", "--dry-run") == 0
    assert capsys.readouterr().out.splitlines() == [
        header,
        f"-- refused: Tenant 9001 has run {waiting} (dashboard sync) queued: wait for it, then reset again.",
    ]
    assert warehouse_rows(pool) == WAREHOUSE_ROWS


def test_every_kind_the_table_allows_has_work() -> None:
    assert set(KINDS) == {
        ("dashboard", "sync"),
        ("dashboard", "full_sync"),
        ("dashboard", "batch_build"),
        ("dashboard", "reset_tenant"),
        ("cdp", "build"),
        ("cdp", "reset_tenant"),
    }
    assert set(PLANS) <= set(KINDS)
    assert ("cdp", "reset_tenant") in PLANS
    assert ("dashboard", "reset_tenant") in PLANS


def test_the_runner_never_imports_dlt_or_dbt() -> None:
    """The runner stays small and up: dlt and dbt load only in a run's own process."""
    code = "import sys, runner.service, runner.__main__; print(any(m.split('.')[0] in ('dlt', 'dbt') for m in sys.modules))"
    result = subprocess.run(
        [sys.executable, "-c", code], capture_output=True, text=True, check=True, cwd=Path(__file__).parent.parent
    )

    assert result.stdout.strip() == "False"


def test_a_run_s_process_is_told_its_warehouse(monkeypatch: pytest.MonkeyPatch) -> None:
    import runner.service

    seen: list[list[str]] = []
    monkeypatch.setattr(runner.service.subprocess, "Popen", lambda args, **kwargs: seen.append(args[1:]))

    runner.service.spawn_child(Run(7, "cdp", "build", warehouse="cdp_warehouse"), "runner-a")

    assert seen == [["-m", "runner.child", "cdp_warehouse", "7", "runner-a"]]
