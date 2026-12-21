"""Phase B: make the scratch warehouse a shared pool by copying the other Tenants' rows from genie_analytics.

Copies every row of tenants other than 9001 and 9002 into the scratch database's tables of the same name, for the
marts, core.fct_orders and the small core tables the serving views join (dims, fct_speed_*, batch_watermark). Only the
columns both tables have are copied. genie_analytics is only read (\\copy ... to stdout). core.fct_order_items (4.1 GB)
is left out for disk: no page reads it, and no build in the bench rebuilds another Tenant's periods.

Run from anywhere: python3 copy_pool.py
"""

from __future__ import annotations

import subprocess
import time

SOURCE, TARGET = "genie_analytics", "genie_bench_indexes"
SKIP = {"core.fct_order_items"}
TABLES_SQL = """
select n.nspname || '.' || c.relname
from pg_class c join pg_namespace n on n.oid = c.relnamespace
where c.relkind = 'r' and (
    n.nspname = 'marts'
    or (n.nspname = 'core' and (c.relname like 'dim\\_%' or c.relname like 'fct\\_%' or c.relname = 'batch_watermark'))
)
order by 1
"""
COLUMNS_SQL = """
select string_agg(quote_ident(attname), ',' order by attnum)
from pg_attribute where attrelid = '{table}'::regclass and attnum > 0 and not attisdropped
"""


def psql(database: str, sql: str) -> str:
    return subprocess.run(
        ["docker", "exec", "-i", "genie-postgres", "psql", "-U", "postgres", "-d", database, "-At", "-c", sql],
        check=True, capture_output=True, text=True,
    ).stdout.strip()


def columns(database: str, table: str) -> list[str]:
    return (psql(database, COLUMNS_SQL.format(table=table)) or "").split(",")


def main() -> None:
    source_tables = set(psql(SOURCE, TABLES_SQL).splitlines())
    target_tables = set(psql(TARGET, TABLES_SQL).splitlines())
    for table in sorted((source_tables & target_tables) - SKIP):
        target_columns = columns(TARGET, table)
        shared = [column for column in columns(SOURCE, table) if column in target_columns]
        if '"tenant_id"' not in shared and "tenant_id" not in shared:
            print(f"skip {table}: no tenant_id")
            continue
        cols = ",".join(shared)
        started = time.perf_counter()
        out = subprocess.Popen(
            ["docker", "exec", "-i", "genie-postgres", "psql", "-U", "postgres", "-d", SOURCE, "-c",
             f"\\copy (select {cols} from {table} where tenant_id not in (9001, 9002)) to stdout"],
            stdout=subprocess.PIPE,
        )
        loaded = subprocess.run(
            ["docker", "exec", "-i", "genie-postgres", "psql", "-U", "postgres", "-d", TARGET, "-v", "ON_ERROR_STOP=1",
             "-c", f"\\copy {table} ({cols}) from stdin"],
            stdin=out.stdout, capture_output=True, text=True,
        )
        out.wait()
        if loaded.returncode != 0 or out.returncode != 0:
            raise SystemExit(f"{table}: {loaded.stderr.strip()}")
        print(f"{table}: {loaded.stdout.strip()} in {time.perf_counter() - started:.1f} s", flush=True)
    psql(TARGET, "analyze")
    print("analyzed")


if __name__ == "__main__":
    main()
