"""Rebuild on deploy: each product's fingerprint (runner/fingerprint.py) and the builds a runner's start queues by it
(runner/deploy.py), in each warehouse's queue (the queues' test databases, tests/queues.py)."""

from __future__ import annotations

import shutil
from pathlib import Path

import pytest
from psycopg2.extensions import connection as Connection

from runner import child, runs
from runner.deploy import REQUESTED_BY, queue_rebuild, queue_rebuilds
from runner.fingerprint import INPUTS, PIPELINE_DIR, MissingInput, fingerprint, input_files
from runner.settings import SettingsError, from_env
from runner.work import DEMO_DATA_STEP, Progress, Run, execute
from queues import CDP, POOL_1, SILO_MK, request, run_row, target_env

# --- The fingerprint ------------------------------------------------------------------------------------------------


@pytest.fixture
def checkout(tmp_path: Path) -> Path:
    """Another checkout of data-pipeline/: every product's inputs, without what dbt writes or caches, plus a few files
    no fingerprint hashes."""
    root = tmp_path / "elsewhere" / "data-pipeline"
    ignore = shutil.ignore_patterns("target", "logs", "dbt_packages", "__pycache__", "*.pyc", ".DS_Store")
    for entry in sorted({entry for inputs in INPUTS.values() for entry in inputs}):
        source, destination = PIPELINE_DIR / entry, root / entry
        destination.parent.mkdir(parents=True, exist_ok=True)
        if source.is_dir():
            shutil.copytree(source, destination, ignore=ignore)
        else:
            shutil.copy2(source, destination)
    for entry in ("tenants/hh.toml", "dbt/profiles.yml", "README.md", "runner/service.py"):
        (root / entry).parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(PIPELINE_DIR / entry, root / entry)
    return root


def write(path: Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)


def test_the_same_files_give_the_same_fingerprint_in_any_checkout(checkout: Path) -> None:
    # This checkout has dbt's packages installed (`dbt deps`) and may have built: none of it counts.
    for product in INPUTS:
        assert fingerprint(product, checkout) == fingerprint(product)


@pytest.mark.parametrize(
    "product, changed",
    [
        ("cdp", "dbt/cdp/models/marts/cdp_refresh.sql"),
        ("cdp", "dbt/cdp/package-lock.yml"),
        ("cdp", "dbt/shared/macros/current_business_date.sql"),
        ("cdp", "cdp/source.py"),
        ("cdp", "ingestion/loader.py"),
        ("cdp", "sync/cdp.py"),
        ("cdp", "uv.lock"),
        ("dashboard", "dbt/dashboard/models/core/fct_speed_orders.sql"),
        ("dashboard", "dbt/dashboard/package-lock.yml"),
        ("dashboard", "dbt/shared/macros/current_business_date.sql"),
        ("dashboard", "eios_hh/source.py"),
        ("dashboard", "ingestion/raw_indexes.py"),
        ("dashboard", "sync/transform.py"),
        ("dashboard", "uv.lock"),
    ],
)
def test_a_change_to_a_hashed_file_changes_the_fingerprint(checkout: Path, product: str, changed: str) -> None:
    before = fingerprint(product, checkout)
    path = checkout / changed
    path.write_text(path.read_text() + "\n")

    assert fingerprint(product, checkout) != before


def test_a_new_renamed_or_removed_file_changes_the_fingerprint(checkout: Path) -> None:
    before = fingerprint("cdp", checkout)
    models = checkout / "dbt/cdp/models/marts"

    write(models / "cdp_new.sql", "select 1")
    added = fingerprint("cdp", checkout)
    (models / "cdp_new.sql").rename(models / "cdp_renamed.sql")
    renamed = fingerprint("cdp", checkout)
    (models / "cdp_renamed.sql").unlink()

    assert len({before, added, renamed}) == 3
    assert fingerprint("cdp", checkout) == before


@pytest.mark.parametrize(
    "unhashed",
    [
        "dbt/cdp/target/compiled/cdp/models/cdp_refresh.sql",
        "dbt/cdp/target/manifest.json",
        "dbt/cdp/logs/dbt.log",
        "dbt/cdp/dbt_packages/dbt_utils/macros/x.sql",
        "dbt/shared/target/manifest.json",
        "dbt/dashboard/target/run_results.json",
        "cdp/__pycache__/source.cpython-312.pyc",
        "ingestion/__pycache__/loader.cpython-312.pyc",
        "dbt/cdp/models/.DS_Store",
        "dbt/profiles.yml",
        "tenants/hh.toml",
        "README.md",
        "runner/service.py",
        "eios/source.py",  # the Dashboard's load code, not the CDP's
        "dbt/dashboard/models/core/fct_speed_orders.sql",
    ],
)
def test_build_output_caches_and_other_files_leave_the_cdp_s_fingerprint_as_it_is(checkout: Path, unhashed: str) -> None:
    before = fingerprint("cdp", checkout)
    path = checkout / unhashed
    write(path, (path.read_text() if path.is_file() else "") + "\nchanged\n")

    assert fingerprint("cdp", checkout) == before


def test_a_folder_named_like_dbt_s_output_inside_a_project_is_hashed(checkout: Path) -> None:
    """Only a project's own target/, logs/ and dbt_packages/ are dbt's; a models/logs/ folder is a project's models."""
    before = fingerprint("cdp", checkout)
    write(checkout / "dbt/cdp/models/logs/cdp_log.sql", "select 1")

    assert fingerprint("cdp", checkout) != before


def test_every_input_exists_and_a_missing_one_fails(checkout: Path) -> None:
    for product, inputs in INPUTS.items():
        assert list(input_files(inputs)), product
    shutil.rmtree(checkout / "cdp")

    with pytest.raises(MissingInput, match="cdp"):
        fingerprint("cdp", checkout)


def test_the_hash_covers_paths_and_contents_only(checkout: Path) -> None:
    before = fingerprint("cdp", checkout)
    lock = checkout / "uv.lock"
    lock.chmod(0o600)
    lock.touch()

    assert fingerprint("cdp", checkout) == before


# --- Queuing the rebuilds -------------------------------------------------------------------------------------------


FINGERPRINTS = {"cdp": "cdp-new", "dashboard": "dashboard-new"}


def build(
    connection: Connection, product: str, kind: str, status: str, fingerprint: str | None, step: str | None = None
) -> int:
    """A settled run of `product`, in the connection's warehouse, that ran with `fingerprint`, ending at `step`."""
    run_id, _ = request(connection, product, kind)
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            update pipeline.runs set status = %s, runner = 'test', started_at = now(), finished_at = now(),
                fingerprint = %s, step = %s
            where id = %s
            """,
            (status, fingerprint, step, run_id),
        )
    return run_id


def active(connection: Connection) -> list[tuple[str, str, str]]:
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "select product, kind, requested_by from pipeline.runs where status in ('queued', 'running') order by id"
        )
        return cursor.fetchall()


def test_a_start_queues_the_cdp_s_build_when_its_fingerprint_changed(cdp: Connection) -> None:
    build(cdp, "cdp", "build", "succeeded", "cdp-old")

    run_id = queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__)

    assert run_id is not None and run_row(cdp, run_id)["status"] == "queued"
    assert active(cdp) == [("cdp", "build", REQUESTED_BY)]


def test_a_start_queues_nothing_when_the_last_successful_build_ran_with_the_same_fingerprint(cdp: Connection) -> None:
    build(cdp, "cdp", "build", "succeeded", "cdp-old")
    build(cdp, "cdp", "build", "succeeded", "cdp-new")

    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) is None
    assert active(cdp) == []


def test_only_a_successful_build_counts(cdp: Connection) -> None:
    build(cdp, "cdp", "build", "succeeded", "cdp-old")
    build(cdp, "cdp", "build", "failed", "cdp-new", step="build")

    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) is not None


def test_a_build_that_failed_only_at_its_demo_data_tests_built_its_data_so_counts(cdp: Connection) -> None:
    """runner/work.py's rule: a run failed at `demo data` built its data. Queuing it again would change nothing."""
    build(cdp, "cdp", "build", "succeeded", "cdp-old")
    build(cdp, "cdp", "build", "failed", "cdp-new", step=DEMO_DATA_STEP)

    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) is None
    assert active(cdp) == []


def test_a_product_never_built_or_built_before_fingerprints_is_built(cdp: Connection) -> None:
    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) is not None

    with cdp, cdp.cursor() as cursor:
        cursor.execute("delete from pipeline.runs")
    build(cdp, "cdp", "build", "succeeded", None)  # from before fingerprints
    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) is not None


def test_a_rebuild_joins_the_same_build_already_queued(cdp: Connection) -> None:
    nightly, _ = request(cdp, "cdp", "build")

    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) == nightly
    assert queue_rebuild(cdp, CDP, FINGERPRINTS.__getitem__) == nightly  # a second start, before it ran
    assert active(cdp) == [("cdp", "build", "test")]


def test_a_start_rebuilds_only_the_products_set_to_rebuild_each_in_its_warehouses(
    queues: dict[str, Connection],
) -> None:
    build(queues["pool_1"], "dashboard", "batch_build", "succeeded", "dashboard-new")
    build(queues["silo_mk"], "dashboard", "batch_build", "succeeded", "dashboard-old")
    warehouses = (CDP, POOL_1, SILO_MK)

    assert queue_rebuilds(queues.__getitem__, warehouses, {"cdp"}, FINGERPRINTS.__getitem__).keys() == {"cdp_warehouse"}
    assert queue_rebuilds(queues.__getitem__, warehouses, set(), FINGERPRINTS.__getitem__) == {}
    assert active(queues["silo_mk"]) == []

    # Configuration, not code: an install that sets it gets the Dashboard's batch build, in each warehouse whose last
    # build there ran with another fingerprint. pool_1 is built already.
    queued = queue_rebuilds(queues.__getitem__, warehouses, {"cdp", "dashboard"}, FINGERPRINTS.__getitem__)
    assert queued.keys() == {"cdp_warehouse", "silo_mk"}
    assert active(queues["silo_mk"]) == [("dashboard", "batch_build", REQUESTED_BY)]
    assert active(queues["pool_1"]) == []


def test_a_run_s_own_process_records_its_fingerprint_and_the_next_start_queues_nothing(
    cdp: Connection, monkeypatch: pytest.MonkeyPatch
) -> None:
    def work(run: Run, progress: Progress) -> None:
        progress.plan(["build"])
        with progress.step("build"):
            pass

    run_id = queue_rebuild(cdp, CDP)
    claimed = runs.claim_next(cdp, {"cdp"}, "runner-a", lambda kind: 60, "cdp_warehouse")
    assert claimed is not None and claimed.id == run_id
    monkeypatch.setattr(child, "load_env", lambda: None)
    monkeypatch.setattr(child, "execute", lambda run, progress: execute(run, progress, {("cdp", "build"): work}))
    for name, value in target_env("cdp_warehouse").items():
        monkeypatch.setenv(name, value)

    assert child.main(["cdp_warehouse", str(run_id), "runner-a"]) == 0

    row = run_row(cdp, run_id)
    assert row["status"] == "succeeded"
    assert row["fingerprint"] == fingerprint("cdp")
    assert queue_rebuild(cdp, CDP) is None


# --- Settings -------------------------------------------------------------------------------------------------------


def test_which_products_rebuild_on_deploy_is_a_setting() -> None:
    assert from_env({"PIPELINE_PRODUCTS": "dashboard,cdp"}).rebuild_on_deploy == frozenset()
    assert from_env(
        {"PIPELINE_PRODUCTS": "dashboard,cdp", "PIPELINE_REBUILD_ON_DEPLOY": "cdp"}
    ).rebuild_on_deploy == {"cdp"}
    with pytest.raises(SettingsError, match="not installed"):
        from_env({"PIPELINE_PRODUCTS": "cdp", "PIPELINE_REBUILD_ON_DEPLOY": "cdp,dashboard"})
    with pytest.raises(SettingsError, match="not installed"):
        from_env({"PIPELINE_PRODUCTS": "cdp", "PIPELINE_REBUILD_ON_DEPLOY": "crm"})
