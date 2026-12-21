"""Benchmark driver for the warehouse-index change: the production load and build code, pointed at a scratch database.

Run from data-pipeline/ with its venv, e.g.:
    .venv/bin/python ../docs/plans/warehouse-indexes/bench/bench.py create-db
    .venv/bin/python ../docs/plans/warehouse-indexes/bench/bench.py load kopitiam_chain 9002 ../.demo-tenants/kopitiam-chain --label before
    .venv/bin/python ../docs/plans/warehouse-indexes/bench/bench.py build --label before-full
    .venv/bin/python ../docs/plans/warehouse-indexes/bench/bench.py migrate --label migrate
    .venv/bin/python ../docs/plans/warehouse-indexes/bench/bench.py size --label after

Every timing is appended to bench/results.jsonl; each build's dbt run_results.json is kept as bench/runs/<label>.json.
Only the scratch database is written: its name is fixed below, and create-db refuses any other.
"""

from __future__ import annotations

import argparse
import json
import os
import shutil
import subprocess
import sys
import time
import tomllib
from pathlib import Path

# One scratch database per bench Tenant, so their rows never share a warehouse. Only genie_bench_* names are allowed.
BENCH_DB = os.environ.get("BENCH_DB", "genie_bench_indexes")
if not BENCH_DB.startswith("genie_bench_") or not BENCH_DB.replace("_", "").isalnum():
    raise SystemExit(f"BENCH_DB must be a genie_bench_* name, got {BENCH_DB!r}")
HERE = Path(__file__).resolve().parent
PIPELINE = Path.cwd()
RESULTS = HERE / "results.jsonl"
RUNS = HERE / "runs"

secrets = tomllib.loads((PIPELINE / ".dlt" / "secrets.toml").read_text())["destination"]["pool_1"]["credentials"]
os.environ.update(
    {
        "DBT_POOL_1_HOST": str(secrets["host"]),
        "DBT_POOL_1_PORT": str(secrets["port"]),
        "DBT_POOL_1_USER": secrets["username"],
        "DBT_POOL_1_PASSWORD": secrets["password"],
        "DBT_POOL_1_DATABASE": BENCH_DB,
        # dlt's local pipeline state apart from the dev checkouts' (~/.dlt), so nothing carries over from genie_analytics.
        "DLT_DATA_DIR": str(Path(os.environ.get("CLAUDE_JOB_DIR", HERE)) / "tmp" / "bench-dlt"),
    }
)
sys.path.insert(0, str(PIPELINE))


def psql(sql: str, database: str = BENCH_DB) -> str:
    return subprocess.run(
        ["docker", "exec", "-i", "genie-postgres", "psql", "-U", "postgres", "-d", database, "-At", "-v",
         "ON_ERROR_STOP=1", "-c", sql],
        check=True, capture_output=True, text=True,
    ).stdout.strip()


def record(label: str, step: str, seconds: float, **extra: object) -> None:
    row = {"label": label, "step": step, "seconds": round(seconds, 2), **extra}
    with RESULTS.open("a") as out:
        out.write(json.dumps(row) + "\n")
    print(json.dumps(row))


def create_db(_: argparse.Namespace) -> None:
    exists = psql(f"select 1 from pg_database where datname = '{BENCH_DB}'", "postgres")
    if exists:
        print(f"{BENCH_DB} exists; drop it first with: bench.py drop-db")
        return
    psql(f"create database {BENCH_DB}", "postgres")
    # The dbt project reads every source, so each non-genie raw schema must exist, if empty; the Dashboard reads
    # pipeline.runs. Their structure only, from genie_analytics (read).
    subprocess.run(
        ["docker", "exec", "genie-postgres", "sh", "-c",
         "pg_dump -U postgres -d genie_analytics --schema-only --no-owner --no-privileges"
         " -n 'raw_*' -N 'raw_*_genie' -N 'raw_*_genie_staging' -n pipeline"
         f" | psql -U postgres -d {BENCH_DB} -v ON_ERROR_STOP=1 -q"],
        check=True,
    )
    print(f"created {BENCH_DB} with the raw and pipeline schemas' structure")


def drop_db(_: argparse.Namespace) -> None:
    psql(f"drop database if exists {BENCH_DB} with (force)", "postgres")
    print(f"dropped {BENCH_DB}")


def load(args: argparse.Namespace) -> None:
    import dlt

    from genie.pipeline import load_genie

    credentials = (
        f"postgresql://{secrets['username']}:{secrets['password']}@{secrets['host']}:{secrets['port']}/{BENCH_DB}"
    )
    started = time.perf_counter()
    load_genie(
        tenant_id=args.tenant_id,
        data_source_id=args.tenant_id,
        dataset_name=f"raw_{args.slug}_genie",
        demo_directory=Path(args.directory).resolve(),
        destination=dlt.destinations.postgres(credentials=credentials),
        pipeline_name=f"bench_{args.slug}_genie",
    )
    seconds = time.perf_counter() - started
    rows = int(psql(f"select count(*) from raw_{args.slug}_genie.orders"))
    record(args.label, f"load {args.slug} {Path(args.directory).name}", seconds, raw_orders=rows)


STUCK_SQL = """
select coalesce(json_agg(json_build_object(
    'pid', pid,
    'seconds', extract(epoch from now() - query_start)::int,
    'wait', concat_ws(':', wait_event_type, wait_event),
    'blocked_by', pg_blocking_pids(pid),
    'blocker_query', (select left(b.query, 200) from pg_stat_activity b where b.pid = (pg_blocking_pids(a.pid))[1]),
    'node', substring(query from 'node_id": "([^"]+)'),
    'query', left(regexp_replace(query, '\\s+', ' ', 'g'), 300)
)), '[]')
from pg_stat_activity a
where datname = '{db}' and state = 'active' and pid <> pg_backend_pid() and now() - query_start > interval '{seconds} seconds'
"""


def why_stuck(query: dict) -> str:
    if query["blocked_by"]:
        return f"waiting on a lock held by pid {query['blocked_by']}"
    if query["wait"].startswith("Lock"):
        return f"waiting on a lock ({query['wait']})"
    if query["wait"]:
        return f"long-running query, waiting on {query['wait']}"
    return "long-running query on CPU (no wait event): look at its plan"


def watch(label: str, stuck_after: int, stop: "threading.Event", found: list[dict]) -> None:
    """Every 5 s: any statement of the build running longer than stuck_after is recorded, with why, and cancelled."""
    while not stop.wait(5):
        try:
            queries = json.loads(psql(STUCK_SQL.format(db=BENCH_DB, seconds=stuck_after)))
        except subprocess.CalledProcessError:
            continue
        for query in queries:
            query["why"] = why_stuck(query)
            found.append(query)
            record(label, "stuck", query.pop("seconds"), **query)
            psql(f"select pg_cancel_backend({query['pid']})")


def build(args: argparse.Namespace) -> None:
    import threading

    from sync.transform import DBT_DIR, WATERMARK_MODEL, TransformFailed, build_warehouse, run_dbt

    if args.threads:
        os.environ["DBT_THREADS"] = str(args.threads)
    stop, stuck = threading.Event(), []
    watcher = threading.Thread(target=watch, args=(args.label, args.stuck_after, stop, stuck), daemon=True)
    watcher.start()
    started = time.perf_counter()
    extra = ["--full-refresh"] if args.full_refresh else []
    outcome, error = "ok", None
    try:
        build_warehouse("pool_1", [*extra, "--exclude", WATERMARK_MODEL])
    except TransformFailed as failed:
        outcome, error = ("stuck" if stuck else "failed"), str(failed)[:300]
    built = time.perf_counter() - started
    keep_run_results(DBT_DIR, f"{args.label}-build")
    try:
        run_dbt("dashboard", "run", ["--select", WATERMARK_MODEL, "tag:speed"], target="pool_1")
    except TransformFailed as failed:
        outcome, error = (outcome if outcome != "ok" else "failed"), error or str(failed)[:300]
    stop.set()
    record(args.label, "build" + (" --full-refresh" if args.full_refresh else ""), built,
           with_watermark_and_speed=round(time.perf_counter() - started, 2), threads=os.environ.get("DBT_THREADS"),
           outcome=outcome, error=error, stuck=len(stuck))


def migrate(args: argparse.Namespace) -> None:
    from sync.transform import run_dbt

    started = time.perf_counter()
    run_dbt("dashboard", "run-operation", ["create_missing_indexes"], target="pool_1")
    record(args.label, "create_missing_indexes", time.perf_counter() - started)


NEW_INDEXES = HERE / "new-indexes.txt"
INDEX_NAMES_SQL = (
    "select schemaname || '.' || indexname from pg_indexes where schemaname in ('core', 'marts', 'staging') order by 1"
)


def indexes_on(args: argparse.Namespace) -> None:
    """The rollout: create_missing_indexes, timed; the indexes it made are kept by name, for indexes-off."""
    before = set(psql(INDEX_NAMES_SQL).splitlines())
    migrate(args)
    made = sorted(set(psql(INDEX_NAMES_SQL).splitlines()) - before)
    known = set(NEW_INDEXES.read_text().split()) if NEW_INDEXES.exists() else set()
    NEW_INDEXES.write_text("\n".join(sorted(known | set(made))) + "\n")
    print(f"made {len(made)} indexes")


def indexes_off(_: argparse.Namespace) -> None:
    """Drops the indexes indexes-on made, so the same tables can be timed without them."""
    names = NEW_INDEXES.read_text().split() if NEW_INDEXES.exists() else []
    started = time.perf_counter()
    for name in names:
        schema, index = name.split(".")
        psql(f'drop index if exists "{schema}"."{index}"')
    NEW_INDEXES.unlink(missing_ok=True)
    print(f"dropped {len(names)} indexes in {time.perf_counter() - started:.1f} s")


def dbt(args: argparse.Namespace) -> None:
    """Any dbt command against the scratch warehouse, e.g. bench.py dbt run --select int_member_identity_links."""
    from sync.transform import run_dbt

    run_dbt("dashboard", args.command, args.rest, target="pool_1")


def keep_run_results(dbt_dir: Path, label: str) -> None:
    RUNS.mkdir(exist_ok=True)
    shutil.copy(dbt_dir / "dashboard" / "target" / "pool_1" / "run_results.json", RUNS / f"{label}.json")


def size(args: argparse.Namespace) -> None:
    by_schema = psql(
        "select n.nspname, sum(pg_total_relation_size(c.oid)) from pg_class c join pg_namespace n on n.oid = c.relnamespace "
        "where c.relkind in ('r', 'm') and n.nspname not in ('pg_catalog', 'information_schema') group by 1 order by 2 desc"
    )
    schemas = {name: int(bytes_) for name, bytes_ in (line.split("|") for line in by_schema.splitlines())}
    total = int(psql(f"select pg_database_size('{BENCH_DB}')"))
    free = subprocess.run(["docker", "exec", "genie-postgres", "df", "-B1", "/var/lib/postgresql"],
                          capture_output=True, text=True).stdout.split("\n")[1].split()[3]
    names = NEW_INDEXES.read_text().split() if NEW_INDEXES.exists() else []
    new_index_bytes = int(psql(
        "select coalesce(sum(pg_relation_size(to_regclass(name))), 0) from unnest(array["
        + (",".join(f"'{name}'" for name in names) or "null") + "]::text[]) as name"
    ))
    record(args.label, "size", 0, database_bytes=total, schemas=schemas, vm_free_bytes=int(free),
           new_index_bytes=new_index_bytes)


def main() -> None:
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(required=True)
    sub.add_parser("create-db").set_defaults(func=create_db)
    sub.add_parser("drop-db").set_defaults(func=drop_db)
    p = sub.add_parser("load")
    p.add_argument("slug")
    p.add_argument("tenant_id", type=int)
    p.add_argument("directory")
    p.add_argument("--label", required=True)
    p.set_defaults(func=load)
    p = sub.add_parser("build")
    p.add_argument("--full-refresh", action="store_true")
    p.add_argument("--threads", type=int, help="DBT_THREADS for this build (default: the profile's)")
    p.add_argument("--stuck-after", type=int, default=120,
                   help="seconds one statement may run before it counts as stuck and is cancelled (default 120)")
    p.add_argument("--label", required=True)
    p.set_defaults(func=build)
    p = sub.add_parser("migrate")
    p.add_argument("--label", required=True)
    p.set_defaults(func=migrate)
    p = sub.add_parser("indexes-on")
    p.add_argument("--label", required=True)
    p.set_defaults(func=indexes_on)
    sub.add_parser("indexes-off").set_defaults(func=indexes_off)
    p = sub.add_parser("dbt")
    p.add_argument("command")
    p.add_argument("rest", nargs=argparse.REMAINDER)
    p.set_defaults(func=dbt)
    p = sub.add_parser("size")
    p.add_argument("--label", required=True)
    p.set_defaults(func=size)
    args = parser.parse_args()
    args.func(args)


if __name__ == "__main__":
    main()
