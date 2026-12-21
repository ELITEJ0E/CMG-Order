from __future__ import annotations

import argparse
from typing import Any

import pendulum

from eios.pipeline import backfill_eios, load_eios
from eios.source import normalize_outlet_ids
from eios_hh.pipeline import backfill_eios_hh, load_eios_hh
from eios_hh.source import SPEED_LAYER_TABLES as EIOS_HH_SPEED_LAYER_TABLES
from genie.pipeline import load_genie
from genie.source import SPEED_LAYER_TABLES as GENIE_SPEED_LAYER_TABLES
from mp_api.pipeline import load_mp_api
from mp_db.pipeline import backfill_mp_db, load_mp_db

SUPPORTED_SOURCES = ("mp_api", "eios", "eios_hh", "mp_db", "genie")

# The tables each source's speed layer reads, which a Sync ingests. A source not
# listed has no speed-layer subset yet, so a Sync ingests all of it.
SPEED_LAYER_TABLES: dict[str, tuple[str, ...]] = {
    "eios_hh": EIOS_HH_SPEED_LAYER_TABLES,
    "genie": GENIE_SPEED_LAYER_TABLES,
}


def load_tenant_source(
    tenant_slug: str,
    source_slug: str,
    *,
    incremental_start_date: pendulum.Date | None = None,
    outlet_ids: tuple[str, ...] | None = None,
    skip_tables: tuple[str, ...] | None = None,
    only_tables: tuple[str, ...] | None = None,
) -> Any:
    if source_slug == "mp_api":
        return load_mp_api(
            tenant_slug=tenant_slug,
            incremental_start_date=incremental_start_date,
        )
    if source_slug == "eios":
        return load_eios(
            tenant_slug=tenant_slug,
            incremental_start_date=incremental_start_date,
            outlet_ids=outlet_ids,
        )
    if source_slug == "eios_hh":
        return load_eios_hh(
            tenant_slug=tenant_slug,
            incremental_start_date=incremental_start_date,
            outlet_ids=outlet_ids,
            skip_tables=skip_tables,
            only_tables=only_tables,
        )
    if source_slug == "mp_db":
        return load_mp_db(tenant_slug=tenant_slug)
    if source_slug == "genie":
        # The POS's cursors are change numbers, not dates, so a backfill from any date reads everything again.
        return load_genie(
            tenant_slug=tenant_slug,
            only_tables=only_tables,
            full_reload=incremental_start_date is not None,
        )
    raise ValueError(
        f"Unsupported source {source_slug!r}; expected one of {SUPPORTED_SOURCES}"
    )


def main(argv: list[str] | None = None) -> None:
    parser = argparse.ArgumentParser(
        description="Run one tenant-source DLT ingestion task."
    )
    parser.add_argument(
        "--tenant",
        required=True,
        metavar="SLUG",
        help="Tenant slug (loads tenants/<slug>.toml).",
    )
    parser.add_argument(
        "--source",
        required=True,
        choices=SUPPORTED_SOURCES,
        help="Source slug to run for the tenant.",
    )
    parser.add_argument(
        "--incremental-start",
        metavar="DATE",
        help="Override incremental start date (YYYY-MM-DD).",
    )
    parser.add_argument(
        "--outlets",
        nargs="+",
        metavar="OUTLET_ID",
        help="EIOS / eios_hh: restrict store-scoped tables to these outlet IDs.",
    )
    parser.add_argument(
        "--backfill-start",
        metavar="DATE",
        help="EIOS only: backfill from this date (YYYY-MM-DD).",
    )
    parser.add_argument(
        "--backfill-end",
        metavar="DATE",
        help="EIOS only: backfill until this date (YYYY-MM-DD).",
    )
    parser.add_argument(
        "--chunk-days",
        type=int,
        default=7,
        help="EIOS only: days per backfill chunk (default: 7).",
    )
    table_filter = parser.add_mutually_exclusive_group()
    table_filter.add_argument(
        "--skip-tables",
        nargs="+",
        metavar="TABLE",
        help="eios_hh only: do not extract these resources (destination tables are left as-is).",
    )
    table_filter.add_argument(
        "--only-tables",
        nargs="+",
        metavar="TABLE",
        help="eios_hh only: extract only these resources (other destination tables are left as-is).",
    )
    parser.add_argument(
        "--backfill-start-id",
        type=int,
        metavar="ID",
        help="mp_db only: backfill from this ID.",
    )
    parser.add_argument(
        "--backfill-end-id",
        type=int,
        metavar="ID",
        help="mp_db only: backfill until this ID.",
    )
    parser.add_argument(
        "--chunk-size",
        type=int,
        default=100_000,
        help="mp_db only: IDs per backfill chunk (default: 100000).",
    )
    args = parser.parse_args(argv)

    if args.outlets is not None and args.source not in ("eios", "eios_hh"):
        parser.error("--outlets is only supported with --source eios or eios_hh")

    if args.backfill_start and args.source not in ("eios", "eios_hh"):
        parser.error("--backfill-start is only supported with --source eios or eios_hh")

    if args.backfill_start_id is not None and args.source != "mp_db":
        parser.error("--backfill-start-id is only supported with --source mp_db")

    if args.skip_tables is not None and args.source != "eios_hh":
        parser.error("--skip-tables is only supported with --source eios_hh")

    if args.only_tables is not None and args.source != "eios_hh":
        parser.error("--only-tables is only supported with --source eios_hh")

    outlet_ids = normalize_outlet_ids(args.outlets)
    skip_tables = tuple(args.skip_tables) if args.skip_tables else None
    only_tables = tuple(args.only_tables) if args.only_tables else None

    if args.source == "mp_db" and args.backfill_start_id is not None:
        if args.backfill_end_id is None:
            parser.error("--backfill-end-id is required with --backfill-start-id")
        load_infos = backfill_mp_db(
            args.backfill_start_id,
            args.backfill_end_id,
            chunk_size=args.chunk_size,
            tenant_slug=args.tenant,
        )
        for load_info in load_infos:
            print(load_info)
        return

    if args.source == "eios" and args.backfill_start:
        start_date = pendulum.parse(args.backfill_start).date()
        end_date = (
            pendulum.parse(args.backfill_end).date()
            if args.backfill_end
            else None
        )
        load_infos = backfill_eios(
            start_date,
            end_date,
            chunk_days=args.chunk_days,
            tenant_slug=args.tenant,
            outlet_ids=outlet_ids,
        )
        for load_info in load_infos:
            print(load_info)
        return

    if args.source == "eios_hh" and args.backfill_start:
        start_date = pendulum.parse(args.backfill_start).date()
        end_date = (
            pendulum.parse(args.backfill_end).date()
            if args.backfill_end
            else None
        )
        load_infos = backfill_eios_hh(
            start_date,
            end_date,
            chunk_days=args.chunk_days,
            tenant_slug=args.tenant,
            outlet_ids=outlet_ids,
            skip_tables=skip_tables,
            only_tables=only_tables,
        )
        for load_info in load_infos:
            print(load_info)
        return

    incremental_start_date = (
        pendulum.parse(args.incremental_start).date()
        if args.incremental_start
        else None
    )
    load_info = load_tenant_source(
        args.tenant,
        args.source,
        incremental_start_date=incremental_start_date,
        outlet_ids=outlet_ids,
        skip_tables=skip_tables,
        only_tables=only_tables,
    )
    print(load_info)


if __name__ == "__main__":
    main()
