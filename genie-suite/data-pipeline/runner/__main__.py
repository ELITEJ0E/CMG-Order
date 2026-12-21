"""`python -m runner`: the data pipeline's runner, and a few commands around its queues.

    python -m runner                       serve: migrate each warehouse's queue, queue the rebuilds a deploy needs
                                           (runner/deploy.py), then run queued runs until stopped (the image's entry
                                           point)
    python -m runner migrate               apply the queue's migrations in each warehouse served, then exit (compose,
                                           `pipeline-migrate`)
    python -m runner request PRODUCT KIND [--tenant-id ID] [--warehouse NAME] [--wait] [--dry-run]
                                           queue a run (or join the same work already queued or running): a Dashboard
                                           Tenant's in the warehouse its file names, a batch build in the --warehouse
                                           named, the CDP's (a Tenant's too) in its own. --dry-run prints the
                                           statements its work would run and queues nothing (kinds with a plan).
                                           --wait exits 0 when the run succeeded, 1 when it failed, and 3
                                           (EXIT_DEMO_DATA_FAILED) when it failed only at `demo data`: its data is
                                           built, a Demo data test failed (runner/work.py, BUILT_ITS_DATA)
    python -m runner status [--limit N]    the latest runs across the warehouses served

The warehouses served are the CDP's, when installed, and the Dashboard's that hold an installed Tenant
(runner/warehouses.py). Settings: runner/settings.py.
"""

from __future__ import annotations

import argparse
import json
import logging
import os
import signal
import sys
import time

from psycopg2.extensions import connection as Connection

from ingestion.tenant_config import TenantFileError
from runner import runs
from runner.db import connect, migrate
from runner.deploy import queue_rebuilds
from runner.service import Runner
from runner.settings import Settings, SettingsError, from_env, load_env
from runner.warehouses import UnknownWarehouse, Warehouse, credentials, read_placements, served
from runner.work import (
    DEMO_DATA_STEP,
    EXIT_DEMO_DATA_FAILED,
    KINDS,
    PLANS,
    TENANT_KINDS,
    Run,
    demo_tenant_refusal,
)
from sync.cdp import WAREHOUSE as CDP_WAREHOUSE


def _served(settings: Settings) -> tuple[dict[int, str], tuple[Warehouse, ...]]:
    placements = read_placements()
    return placements, served(settings.products, settings.tenants, placements)


def _connect(warehouse: Warehouse) -> Connection:
    return connect(credentials(warehouse))


def serve() -> int:
    settings = from_env()
    placements, warehouses = _served(settings)
    runner = Runner(settings, warehouses, _connect, placements)
    for warehouse in warehouses:
        migrate(runner.connection(warehouse.name))
    queue_rebuilds(runner.connection, warehouses, settings.rebuild_on_deploy)

    def stop(signum: int, _frame: object) -> None:
        logging.getLogger(__name__).info("received %s: stopping", signal.Signals(signum).name)
        runner.stopping.set()

    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    runner.serve()
    return 0


def migrate_all() -> int:
    _, warehouses = _served(from_env())
    for warehouse in warehouses:
        connection = _connect(warehouse)
        try:
            versions = migrate(connection)
        finally:
            connection.close()
        print(f"{warehouse.name}: migrated " + (", ".join(versions) or "nothing to do"))
    return 0


def request(args: argparse.Namespace) -> int:
    settings = from_env()
    if args.product not in settings.products:
        print(f"Product {args.product} is not installed here (PIPELINE_PRODUCTS).", file=sys.stderr)
        return 2
    if (args.product, args.kind) not in KINDS:
        kinds = sorted(kind for product, kind in KINDS if product == args.product)
        print(f"{args.product} has no kind {args.kind}; it has {', '.join(kinds)}.", file=sys.stderr)
        return 2
    if (args.kind in TENANT_KINDS) != (args.tenant_id is not None):
        print(f"{args.kind} {'needs' if args.kind in TENANT_KINDS else 'takes no'} --tenant-id.", file=sys.stderr)
        return 2
    refusal = demo_tenant_refusal(args.kind, args.tenant_id)
    if refusal is not None:
        print(refusal, file=sys.stderr)
        return 2
    if args.tenant_id is not None and args.tenant_id not in settings.tenants:
        print(f"Tenant {args.tenant_id} is not installed here (PIPELINE_TENANTS).", file=sys.stderr)
        return 2
    if args.warehouse is not None and (args.kind in TENANT_KINDS or args.product == "cdp"):
        print(f"{args.product} {args.kind} takes no --warehouse: it is queued in its own.", file=sys.stderr)
        return 2
    if args.dry_run and args.wait:
        print("--dry-run queues nothing, so there is nothing to --wait for.", file=sys.stderr)
        return 2
    if args.dry_run and (args.product, args.kind) not in PLANS:
        print(f"{args.product} {args.kind} offers no --dry-run: it has no plan.", file=sys.stderr)
        return 2

    placements, warehouses = _served(settings)
    if args.product == "cdp":
        name = CDP_WAREHOUSE
    elif args.tenant_id is not None:
        name = placements[args.tenant_id]
    else:
        known = sorted(warehouse.name for warehouse in warehouses if warehouse.product == "dashboard")
        if args.warehouse not in known:
            print(f"{args.kind} needs --warehouse, any of {', '.join(known)}.", file=sys.stderr)
            return 2
        name = args.warehouse
    warehouse = next(warehouse for warehouse in warehouses if warehouse.name == name)
    if args.dry_run:
        return dry_run(args, warehouse)

    connection = _connect(warehouse)
    try:
        with connection, connection.cursor() as cursor:
            run_id, queued = runs.request_run(
                cursor, args.product, args.kind, tenant_id=args.tenant_id,
                requested_by="cli", requested_by_user=os.environ.get("USER"),
            )
        print(f"run {run_id} in {name} {'queued' if queued else 'already queued or running: joined it'}")
        if not args.wait:
            return 0
        while True:
            run = runs.get_run(connection, run_id)
            if run["status"] in ("succeeded", "failed"):
                failure = f" at step {run['step']}: {run['error']}" if run["error"] else ""
                print(f"run {run_id} in {name} {run['status']}{failure}")
                if run["status"] == "succeeded":
                    return 0
                if run["step"] == DEMO_DATA_STEP:
                    print(f"run {run_id} built its data, but a Demo data test failed: {run['error']}")
                    return EXIT_DEMO_DATA_FAILED
                return 1
            time.sleep(5)
    finally:
        connection.close()


def dry_run(args: argparse.Namespace, warehouse: Warehouse) -> int:
    """Print the statements the run's work would run, from its kind's plan in a read-only transaction; queue nothing."""
    plan = PLANS[(args.product, args.kind)]
    run = Run(0, args.product, args.kind, args.tenant_id, warehouse=warehouse.name)
    connection = _connect(warehouse)
    try:
        with connection, connection.cursor() as cursor:
            cursor.execute("set transaction read only")
            statements = plan(run, cursor)
    finally:
        connection.close()
    tenant = f" of Tenant {args.tenant_id}" if args.tenant_id is not None else ""
    print(f"dry run: {args.product} {args.kind}{tenant} in {warehouse.name} would run these; nothing queued")
    for statement in statements:
        print(statement)
    return 0


def status(args: argparse.Namespace) -> int:
    _, warehouses = _served(from_env())
    latest = []
    for warehouse in warehouses:
        connection = _connect(warehouse)
        try:
            latest += [{**run, "warehouse": warehouse.name} for run in runs.recent_runs(connection, args.limit)]
        finally:
            connection.close()
    latest.sort(key=lambda run: (run["requested_at"], run["warehouse"], run["id"]))
    for run in latest[-args.limit:]:
        print(json.dumps(run, default=str))
    return 0


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="python -m runner", description="The data pipeline's runner.")
    commands = parser.add_subparsers(dest="command")
    commands.add_parser("serve", help="run queued runs until stopped (the default)")
    commands.add_parser("migrate", help="apply the queue's migrations in each warehouse served")
    request_parser = commands.add_parser("request", help="queue a run")
    request_parser.add_argument("product", choices=sorted({product for product, _ in KINDS}))
    request_parser.add_argument("kind", choices=sorted({kind for _, kind in KINDS}))
    request_parser.add_argument("--tenant-id", type=int)
    request_parser.add_argument("--warehouse", help="the warehouse a batch build builds in, by name (pool_1)")
    request_parser.add_argument("--wait", action="store_true", help="wait for it to finish; exit 1 if it failed, 3 if only its Demo data tests did (its data is built)")
    request_parser.add_argument(
        "--dry-run", action="store_true", help="print the statements its work would run, and queue nothing"
    )
    status_parser = commands.add_parser(
        "status", help="the latest runs across the warehouses, oldest first, one JSON line each"
    )
    status_parser.add_argument("--limit", type=int, default=10)
    args = parser.parse_args(argv)

    logging.basicConfig(level=logging.INFO, stream=sys.stderr, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    load_env()
    try:
        if args.command == "migrate":
            return migrate_all()
        if args.command == "request":
            return request(args)
        if args.command == "status":
            return status(args)
        return serve()
    except (SettingsError, TenantFileError, UnknownWarehouse) as error:
        print(error, file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
