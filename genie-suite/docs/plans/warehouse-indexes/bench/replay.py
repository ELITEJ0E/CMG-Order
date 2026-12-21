#!/usr/bin/env python3
"""Replay the Dashboard's captured warehouse SQL (capture_dashboard_sql.php) against a database and time it.

Reads a JSONL file of {"page", "endpoint", "variant", "request", "connection", "sql", "bindings", "time_ms"}, puts
each binding into its `?` placeholder as a quoted literal (the driver's own quoting), and runs each statement N times
inside one READ ONLY transaction that is rolled back. Anything that isn't a SELECT or WITH is refused.

Subcommands:
  summary FILE                     what the capture holds: statements per page, tables read, statements with no
                                   tenant_id, core.fct_* reads. Needs no database.
  run FILE [options]               time it. By default each distinct statement (SQL + bindings) runs once cold and
                                   then N more times; a page's total is the sum of its statements' medians.
  compare BEFORE.json AFTER.json   two `run --out` results side by side, by page and by statement.

Examples (from the repo root):
  data-pipeline/.venv/bin/python docs/plans/warehouse-indexes/bench/replay.py summary \
      docs/plans/warehouse-indexes/bench/dashboard-sql-9001.jsonl
  data-pipeline/.venv/bin/python docs/plans/warehouse-indexes/bench/replay.py run \
      docs/plans/warehouse-indexes/bench/dashboard-sql-9001.jsonl --database genie_bench_indexes \
      --runs 5 --variant default --out before-9001.json
  data-pipeline/.venv/bin/python docs/plans/warehouse-indexes/bench/replay.py compare before-9001.json after-9001.json

Connection: --host/--port/--user/--database, defaulting to PGHOST/PGPORT/PGUSER/PGDATABASE, then localhost:54321,
postgres, genie_analytics (the dev stack's genie-postgres). The password comes from PGPASSWORD, else
data-pipeline/dbt/.env's DBT_POOL_1_PASSWORD or DBT_PASSWORD (--env-file), else ~/.pgpass.

Timing modes: `explain` (default) runs EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) and reports the server's Execution
Time (Planning Time apart), and notes each run's sequential scans; `wall` runs the statement itself and times the
round trip with every row fetched.
"""

from __future__ import annotations

import argparse
import json
import os
import re
import statistics
import sys
import time
from collections import Counter, defaultdict
from typing import Any, Callable

try:  # psycopg 3 if it is there, else psycopg2 (what data-pipeline/.venv has).
    import psycopg  # type: ignore[import-not-found]

    DRIVER = "psycopg"
except ImportError:  # pragma: no cover - depends on the venv
    psycopg = None
    try:
        import psycopg2  # type: ignore[import-not-found]
        import psycopg2.extensions  # type: ignore[import-not-found]

        DRIVER = "psycopg2"
    except ImportError:
        psycopg2 = None
        DRIVER = ""


DEFAULT_ENV_FILE = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), "../../../../data-pipeline/dbt/.env"))


# ---------------------------------------------------------------------------------------------------------------
# Reading the capture
# ---------------------------------------------------------------------------------------------------------------


def load(path: str, page: str | None = None, variant: str | None = None) -> list[dict[str, Any]]:
    rows = []
    with open(path, encoding="utf-8") as handle:
        for number, line in enumerate(handle, 1):
            if not line.strip():
                continue
            row = json.loads(line)
            if page and not any(row["page"].startswith(prefix) for prefix in page.split(",")):
                continue
            if variant and row.get("variant", "default") not in variant.split(","):
                continue
            row["line"] = number
            rows.append(row)
    return rows


def page_key(row: dict[str, Any]) -> str:
    return f"{row.get('variant', 'default')}  {row['page']}"


def statement_key(row: dict[str, Any]) -> str:
    return json.dumps([row["sql"], row["bindings"]], separators=(",", ":"))


TABLE = re.compile(r'(?:from|join)\s+"?(core|marts|pipeline|public)"?\s*\.\s*"?([a-z0-9_]+)"?', re.IGNORECASE)


def tables_of(sql: str) -> list[str]:
    return sorted({f"{schema.lower()}.{name.lower()}" for schema, name in TABLE.findall(sql)})


# ---------------------------------------------------------------------------------------------------------------
# Bindings into placeholders, safely
# ---------------------------------------------------------------------------------------------------------------


def substitute(sql: str, bindings: list[Any], quote: Callable[[Any], str]) -> str:
    """Laravel's `?` placeholders, each replaced by its binding quoted by the driver.

    Skips `?` inside quoted strings, quoted identifiers, dollar quotes and comments, and reads PDO's `??` (an
    escaped `?`, as in jsonb's `?` operator) as a plain `?`.
    """
    out: list[str] = []
    index = 0
    i = 0
    n = len(sql)
    while i < n:
        c = sql[i]
        if c in ("'", '"'):
            j = i + 1
            while j < n:
                if sql[j] == c:
                    if j + 1 < n and sql[j + 1] == c:  # doubled quote inside
                        j += 2
                        continue
                    break
                j += 1
            out.append(sql[i : j + 1])
            i = j + 1
        elif c == "-" and sql.startswith("--", i):
            j = sql.find("\n", i)
            j = n if j == -1 else j
            out.append(sql[i:j])
            i = j
        elif c == "/" and sql.startswith("/*", i):
            j = sql.find("*/", i + 2)
            j = n if j == -1 else j + 2
            out.append(sql[i:j])
            i = j
        elif c == "$" and (m := re.match(r"\$([A-Za-z_][A-Za-z0-9_]*)?\$", sql[i:])):
            tag = m.group(0)
            j = sql.find(tag, i + len(tag))
            j = n if j == -1 else j + len(tag)
            out.append(sql[i:j])
            i = j
        elif c == "?":
            if i + 1 < n and sql[i + 1] == "?":
                out.append("?")
                i += 2
                continue
            if index >= len(bindings):
                raise ValueError(f"more placeholders than the {len(bindings)} bindings")
            out.append(quote(bindings[index]))
            index += 1
            i += 1
        else:
            out.append(c)
            i += 1
    if index != len(bindings):
        raise ValueError(f"{len(bindings)} bindings for {index} placeholders")
    return "".join(out)


READ_ONLY = re.compile(r"^\s*(?:(?:--[^\n]*\n)|(?:/\*.*?\*/)|\s|\()*(select|with)\b", re.IGNORECASE | re.DOTALL)


def is_read(sql: str) -> bool:
    return READ_ONLY.match(sql) is not None and ";" not in sql.rstrip().rstrip(";")


# ---------------------------------------------------------------------------------------------------------------
# The database
# ---------------------------------------------------------------------------------------------------------------


class Database:
    """One connection, one READ ONLY transaction, rolled back at the end."""

    def __init__(self, args: argparse.Namespace) -> None:
        params = {
            "host": args.host or os.environ.get("PGHOST") or "localhost",
            "port": int(args.port or os.environ.get("PGPORT") or 54321),
            "user": args.user or os.environ.get("PGUSER") or "postgres",
            "dbname": args.database or os.environ.get("PGDATABASE") or "genie_analytics",
            "application_name": "dashboard-sql-replay",
        }
        password = os.environ.get("PGPASSWORD") or dotenv_password(args.env_file)
        if password:
            params["password"] = password
        self.label = f"{params['user']}@{params['host']}:{params['port']}/{params['dbname']}"
        if DRIVER == "psycopg":
            self.conn = psycopg.connect(**params, autocommit=False)
            self.conn.read_only = True
        elif DRIVER == "psycopg2":
            self.conn = psycopg2.connect(**params)
            self.conn.set_session(readonly=True, autocommit=False)
        else:
            sys.exit("Needs psycopg (3) or psycopg2: run it with data-pipeline/.venv/bin/python.")
        self.cur = self.conn.cursor()
        self.cur.execute("select current_setting('transaction_read_only')")
        if self.cur.fetchone()[0] != "on":
            sys.exit("The transaction is not read-only: stopping.")
        self.cur.execute(f"set local statement_timeout = {int(args.statement_timeout * 1000)}")

    def quote(self, value: Any) -> str:
        if DRIVER == "psycopg":
            from psycopg import sql as pgsql

            return pgsql.Literal(value).as_string(self.conn)
        return self.cur.mogrify("%s", (value,)).decode()

    def explain(self, text: str) -> tuple[float, float, list[str]]:
        self.cur.execute("explain (analyze, buffers, format json) " + text)
        plan = self.cur.fetchone()[0]
        plan = json.loads(plan) if isinstance(plan, str) else plan
        top = plan[0]
        return float(top["Execution Time"]), float(top.get("Planning Time", 0.0)), sorted(set(seq_scans(top["Plan"])))

    def wall(self, text: str) -> tuple[float, float, list[str]]:
        started = time.perf_counter()
        self.cur.execute(text)
        self.cur.fetchall()
        return (time.perf_counter() - started) * 1000, 0.0, []

    def savepoint(self) -> None:
        self.cur.execute("savepoint replay")

    def rollback_to_savepoint(self) -> None:
        self.cur.execute("rollback to savepoint replay")

    def close(self) -> None:
        self.conn.rollback()
        self.conn.close()


def dotenv_password(path: str) -> str | None:
    """The dev stack's password from data-pipeline/dbt/.env (DBT_POOL_1_PASSWORD, else DBT_PASSWORD), if any."""
    values = {}
    if path and os.path.isfile(path):
        with open(path, encoding="utf-8") as handle:
            for line in handle:
                if "=" in line and not line.lstrip().startswith("#"):
                    key, _, value = line.partition("=")
                    values[key.strip()] = value.strip().strip("'\"")
    return values.get("DBT_POOL_1_PASSWORD") or values.get("DBT_PASSWORD") or None


def seq_scans(node: dict[str, Any]) -> list[str]:
    found = []
    if node.get("Node Type") == "Seq Scan":
        found.append(str(node.get("Relation Name", "?")))
    for child in node.get("Plans", []) or []:
        found.extend(seq_scans(child))
    return found


# ---------------------------------------------------------------------------------------------------------------
# Subcommands
# ---------------------------------------------------------------------------------------------------------------


def cmd_summary(args: argparse.Namespace) -> None:
    rows = load(args.file, args.page, args.variant)
    by_page: dict[str, list[dict[str, Any]]] = defaultdict(list)
    for row in rows:
        by_page[page_key(row)].append(row)

    print(f"{len(rows)} statements, {len({statement_key(r) for r in rows})} distinct, "
          f"{len({r['sql'] for r in rows})} distinct SQL texts, {len(by_page)} page captures\n")
    print(f"{'variant  page':<70} {'stmts':>5} {'captured ms':>11} {'no tenant':>9} {'fct':>4}")
    for key in sorted(by_page):
        page_rows = by_page[key]
        print(f"{key:<70} {len(page_rows):>5} {sum(r['time_ms'] for r in page_rows):>11.1f} "
              f"{sum('tenant_id' not in r['sql'] for r in page_rows):>9} "
              f"{sum(any(t.startswith('core.fct_') for t in tables_of(r['sql'])) for r in page_rows):>4}")

    tables: Counter[str] = Counter()
    for row in rows:
        tables.update(tables_of(row["sql"]))
    print("\nTables read (statements):")
    for table, count in tables.most_common():
        print(f"  {count:>6}  {table}")

    print("\nDistinct SQL with no tenant_id:")
    for sql in sorted({r["sql"] for r in rows if "tenant_id" not in r["sql"]}):
        print(f"  {sql[:220]}")

    fct = sorted({(r["page"], t) for r in rows for t in tables_of(r["sql"]) if t.startswith("core.fct_")})
    print("\nPages reading core.fct_* directly:")
    for page, table in fct:
        print(f"  {page:<60} {table}")


def cmd_run(args: argparse.Namespace) -> None:
    rows = load(args.file, args.page, args.variant)
    if not rows:
        sys.exit("No statements match.")
    db = Database(args)
    measure = db.explain if args.mode == "explain" else db.wall
    print(f"Replaying {len(rows)} statements from {args.file} on {db.label} "
          f"({args.mode}, 1 cold + {args.runs} runs, {'every line' if args.no_dedupe else 'each distinct statement once'})",
          file=sys.stderr)

    results: dict[str, dict[str, Any]] = {}
    order: list[tuple[dict[str, Any], str]] = []
    try:
        for done, row in enumerate(rows, 1):
            key = statement_key(row) if not args.no_dedupe else f"{row['line']}"
            order.append((row, key))
            if key in results:
                continue
            if not is_read(row["sql"]):
                results[key] = {"error": "refused: not a single SELECT/WITH statement"}
                continue
            try:
                text = substitute(row["sql"], row["bindings"], db.quote)
            except ValueError as error:
                results[key] = {"error": f"bindings: {error}"}
                continue
            db.savepoint()
            try:
                cold, cold_plan, scans = measure(text)
                runs, plans = [], []
                for _ in range(args.runs):
                    ms, plan_ms, scans = measure(text)
                    runs.append(ms)
                    plans.append(plan_ms)
                results[key] = {
                    "sql": row["sql"],
                    "bindings": row["bindings"],
                    "tables": tables_of(row["sql"]),
                    "cold_ms": round(cold, 3),
                    "median_ms": round(statistics.median(runs), 3) if runs else round(cold, 3),
                    "runs_ms": [round(r, 3) for r in runs],
                    "planning_ms": round(statistics.median(plans), 3) if plans else round(cold_plan, 3),
                    "seq_scans": scans,
                    "captured_ms": row["time_ms"],
                }
            except Exception as error:  # noqa: BLE001 - one bad statement shouldn't end the replay
                db.rollback_to_savepoint()
                results[key] = {"error": f"{type(error).__name__}: {str(error).strip().splitlines()[0]}"}
            if done % 200 == 0:
                print(f"  {done}/{len(rows)}", file=sys.stderr)
    finally:
        db.close()

    pages: dict[str, dict[str, float]] = defaultdict(lambda: {"statements": 0, "cold_ms": 0.0, "median_ms": 0.0, "errors": 0})
    for row, key in order:
        result = results[key]
        page = pages[page_key(row)]
        page["statements"] += 1
        if "error" in result:
            page["errors"] += 1
            continue
        page["cold_ms"] += result["cold_ms"]
        page["median_ms"] += result["median_ms"]

    print(f"\n{'variant  page':<70} {'stmts':>5} {'cold ms':>10} {'median ms':>10} {'errors':>6}")
    for key in sorted(pages):
        page = pages[key]
        print(f"{key:<70} {page['statements']:>5} {page['cold_ms']:>10.1f} {page['median_ms']:>10.1f} {page['errors']:>6}")
    total_cold = sum(p["cold_ms"] for p in pages.values())
    total_median = sum(p["median_ms"] for p in pages.values())
    print(f"{'TOTAL':<70} {sum(p['statements'] for p in pages.values()):>5} {total_cold:>10.1f} {total_median:>10.1f} "
          f"{sum(p['errors'] for p in pages.values()):>6}")

    timed = sorted((r for r in results.values() if "error" not in r), key=lambda r: -r["median_ms"])
    print(f"\nSlowest {min(args.top, len(timed))} distinct statements (median ms, cold ms, seq scans):")
    for result in timed[: args.top]:
        print(f"  {result['median_ms']:>9.1f} {result['cold_ms']:>9.1f}  {','.join(result['seq_scans']) or '-'}")
        print(f"            {result['sql'][:200]}  {json.dumps(result['bindings'])[:120]}")
    errors = [(k, r["error"]) for k, r in results.items() if "error" in r]
    if errors:
        print(f"\n{len(errors)} statements failed:")
        for key, error in errors[:20]:
            print(f"  {error}")

    if args.out:
        with open(args.out, "w", encoding="utf-8") as handle:
            json.dump({
                "file": args.file,
                "database": db.label,
                "mode": args.mode,
                "runs": args.runs,
                "pages": pages,
                "statements": results,
            }, handle, indent=1)
        print(f"\nResults -> {args.out}", file=sys.stderr)


def cmd_compare(args: argparse.Namespace) -> None:
    with open(args.before, encoding="utf-8") as handle:
        before = json.load(handle)
    with open(args.after, encoding="utf-8") as handle:
        after = json.load(handle)
    print(f"before: {before['database']} ({before['mode']})\nafter:  {after['database']} ({after['mode']})\n")
    print(f"{'variant  page':<70} {'before ms':>10} {'after ms':>10} {'x faster':>9}")
    for key in sorted(set(before["pages"]) | set(after["pages"])):
        b = before["pages"].get(key, {}).get("median_ms", 0.0)
        a = after["pages"].get(key, {}).get("median_ms", 0.0)
        print(f"{key:<70} {b:>10.1f} {a:>10.1f} {(b / a if a else float('nan')):>9.1f}")

    deltas = []
    for key, b in before["statements"].items():
        a = after["statements"].get(key)
        if a and "error" not in a and "error" not in b:
            deltas.append((b["median_ms"] - a["median_ms"], b, a))
    deltas.sort(key=lambda d: -d[0])
    print(f"\nBiggest {min(args.top, len(deltas))} gains (before -> after median ms):")
    for delta, b, a in deltas[: args.top]:
        print(f"  {b['median_ms']:>9.1f} -> {a['median_ms']:>8.1f}  {b['sql'][:160]}")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)

    for name in ("summary", "run"):
        p = sub.add_parser(name)
        p.add_argument("file")
        p.add_argument("--page", help="only pages starting with these prefixes (comma-separated)")
        p.add_argument("--variant", help="only these variants (default, 30d, month; comma-separated)")
        if name == "run":
            p.add_argument("--host")
            p.add_argument("--port")
            p.add_argument("--user")
            p.add_argument("--database")
            p.add_argument("--env-file", default=DEFAULT_ENV_FILE,
                           help="where the password is read from when PGPASSWORD is unset (default: data-pipeline/dbt/.env)")
            p.add_argument("--runs", type=int, default=5, help="timed runs after the cold one (default 5)")
            p.add_argument("--mode", choices=("explain", "wall"), default="explain")
            p.add_argument("--no-dedupe", action="store_true", help="run every line, even a statement seen before")
            p.add_argument("--statement-timeout", type=float, default=120.0, help="seconds (default 120)")
            p.add_argument("--top", type=int, default=15)
            p.add_argument("--out", help="write per-page and per-statement results as JSON (for compare)")
    p = sub.add_parser("compare")
    p.add_argument("before")
    p.add_argument("after")
    p.add_argument("--top", type=int, default=20)

    args = parser.parse_args()
    {"summary": cmd_summary, "run": cmd_run, "compare": cmd_compare}[args.command](args)


if __name__ == "__main__":
    main()
