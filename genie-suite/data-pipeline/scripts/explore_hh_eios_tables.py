"""Discover HH EIOS tables for EiosHhTableConfig drafts.

Uses dlt.secrets under tenants.hh.sources.eios_hh.* — never prints passwords.

Run from data-pipeline/:
  uv run python scripts/explore_hh_eios_tables.py
"""

from __future__ import annotations

import json
import sys
from pathlib import Path
from typing import Any

_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

import dlt
from dlt.common.configuration import resolve_configuration
from dlt.sources.credentials import ConnectionStringCredentials
from dlt.sources.sql_database import engine_from_credentials
from sqlalchemy import inspect, text

from eios_hh.source import credentials_secret_path, resolve_database_credentials
from ingestion.tenant_config import resolve_tenant_source

# Seed anchors from domain knowledge (logical role → database_key, table).
KNOWN_ANCHORS: dict[str, tuple[str, str]] = {
    "products": ("eios_menu", "mst_item"),
    "orders": ("eios_transaction", "txn_order"),
    "order_items": ("eios_transaction", "txn_order_item"),
}

CURSOR_HINTS = (
    "updated",
    "modified",
    "created",
    "insert",
    "change",
    "date",
    "time",
    "ts",
    "datetime",
)

OUTLET_HINTS = ("store", "outlet", "branch", "shop", "location")


def _to_engine_credentials(cred: Any) -> Any:
    if isinstance(cred, dict):
        spec = ConnectionStringCredentials()
        for key, value in cred.items():
            setattr(spec, key, value)
        return resolve_configuration(spec)
    return cred


def _cred_endpoint(cred: Any) -> str:
    if isinstance(cred, dict):
        return (
            f"{cred.get('drivername')}://"
            f"{cred.get('host')}:{cred.get('port')}/"
            f"{cred.get('database')} (user={cred.get('username')})"
        )
    return type(cred).__name__


def _is_mysql(cred: Any) -> bool:
    if not isinstance(cred, dict):
        return False
    return str(cred.get("drivername", "")).startswith("mysql")


def _qualified_table(cred: Any, schema: str | None, table_name: str) -> str:
    if _is_mysql(cred):
        if schema:
            return f"`{schema}`.`{table_name}`"
        return f"`{table_name}`"
    if schema:
        return f"[{schema}].[{table_name}]"
    return f"[{table_name}]"


def _safe_row_count(
    conn: Any, *, cred: Any, schema: str | None, table_name: str
) -> int | None:
    fq = _qualified_table(cred, schema, table_name)
    statements = (
        [f"SELECT COUNT(*) FROM {fq}"]
        if _is_mysql(cred)
        else [f"SELECT COUNT_BIG(*) FROM {fq}", f"SELECT COUNT(*) FROM {fq}"]
    )
    for sql in statements:
        try:
            return int(conn.execute(text(sql)).scalar() or 0)
        except Exception:
            continue
    return None


def _score_cursor(col_name: str, col_type: str) -> int:
    name = col_name.lower()
    typ = col_type.lower()
    score = 0
    if any(h in name for h in CURSOR_HINTS):
        score += 2
    if any(t in typ for t in ("date", "time", "timestamp", "datetime")):
        score += 3
    if name in {"updated_at", "updateddate", "modified_at", "created_at", "createddate"}:
        score += 4
    return score


def _guess_outlet_column(columns: list[dict[str, Any]]) -> str | None:
    for col in columns:
        name = col["name"]
        lower = name.lower()
        if any(h in lower for h in OUTLET_HINTS) and (
            lower.endswith("id") or lower.endswith("_cd") or "code" in lower
        ):
            return name
    return None


def _inspect_database(
    *,
    database_key: str,
    database_name: str,
    secret_base: str,
    cred: Any,
) -> dict[str, Any]:
    secret_path = credentials_secret_path(
        database_name, secret_base_path=secret_base
    )
    engine = engine_from_credentials(_to_engine_credentials(cred))
    insp = inspect(engine)

    schemas = insp.get_schema_names()
    # Prefer dbo (MSSQL) or the database schema / public; fall back to default.
    preferred = []
    for candidate in ("dbo", database_name, "public", "mysql"):
        if candidate in schemas:
            preferred.append(candidate)
    schema_candidates = preferred or [None]

    tables_out: list[dict[str, Any]] = []
    with engine.connect() as conn:
        for schema in schema_candidates:
            try:
                table_names = insp.get_table_names(schema=schema)
            except Exception:
                continue
            for table_name in sorted(table_names):
                try:
                    cols = insp.get_columns(table_name, schema=schema)
                except Exception as exc:
                    tables_out.append(
                        {
                            "table_name": table_name,
                            "schema": schema,
                            "error": str(exc),
                        }
                    )
                    continue

                column_rows = [
                    {
                        "name": c["name"],
                        "type": str(c["type"]),
                        "nullable": c.get("nullable"),
                    }
                    for c in cols
                ]
                pk = []
                try:
                    pk_info = insp.get_pk_constraint(table_name, schema=schema)
                    pk = list(pk_info.get("constrained_columns") or [])
                except Exception:
                    pk = []

                cursor_candidates = sorted(
                    (
                        {
                            "name": c["name"],
                            "type": c["type"],
                            "score": _score_cursor(c["name"], c["type"]),
                        }
                        for c in column_rows
                    ),
                    key=lambda r: (-r["score"], r["name"]),
                )
                best_cursor = next(
                    (c["name"] for c in cursor_candidates if c["score"] >= 3),
                    None,
                )

                # Rough row count (best-effort; skip if denied).
                row_count = _safe_row_count(
                    conn, cred=cred, schema=schema, table_name=table_name
                )

                tables_out.append(
                    {
                        "table_name": table_name,
                        "schema": schema,
                        "primary_key": pk,
                        "incremental_cursor_guess": best_cursor,
                        "outlet_column_guess": _guess_outlet_column(column_rows),
                        "columns": column_rows,
                        "cursor_candidates": [
                            c for c in cursor_candidates if c["score"] > 0
                        ][:8],
                        "row_count": row_count,
                    }
                )

    return {
        "database_key": database_key,
        "database_name": database_name,
        "secret_path": secret_path,
        "endpoint": _cred_endpoint(cred),
        "schemas_seen": schemas,
        "tables": tables_out,
    }


def _draft_configs(discoveries: list[dict[str, Any]]) -> list[dict[str, Any]]:
    drafts: list[dict[str, Any]] = []
    seen: set[tuple[str, str]] = set()

    # Always include known anchors first.
    by_key_table: dict[tuple[str, str], dict[str, Any]] = {}
    for disc in discoveries:
        for t in disc["tables"]:
            by_key_table[(disc["database_key"], t["table_name"])] = {
                **t,
                "database_key": disc["database_key"],
            }

    for role, (db_key, table) in KNOWN_ANCHORS.items():
        info = by_key_table.get((db_key, table))
        if not info:
            drafts.append(
                {
                    "role": role,
                    "table_name": table,
                    "database_key": db_key,
                    "primary_key": [],
                    "incremental_cursor": None,
                    "status": "missing_in_db",
                }
            )
            continue
        drafts.append(
            {
                "role": role,
                "table_name": table,
                "database_key": db_key,
                "primary_key": info.get("primary_key") or [],
                "incremental_cursor": info.get("incremental_cursor_guess"),
                "outlet_column": info.get("outlet_column_guess"),
                "row_count": info.get("row_count"),
                "status": "known_anchor",
            }
        )
        seen.add((db_key, table))

    # Related tables: same prefixes as anchors (mst_*, txn_*).
    prefixes = ("mst_", "txn_", "mas_", "ord_", "inv_", "rcp_", "store")
    for (db_key, table), info in sorted(by_key_table.items()):
        if (db_key, table) in seen:
            continue
        lower = table.lower()
        if not any(lower.startswith(p) or p in lower for p in prefixes):
            continue
        drafts.append(
            {
                "role": "candidate",
                "table_name": table,
                "database_key": db_key,
                "primary_key": info.get("primary_key") or [],
                "incremental_cursor": info.get("incremental_cursor_guess"),
                "outlet_column": info.get("outlet_column_guess"),
                "row_count": info.get("row_count"),
                "status": "prefix_candidate",
            }
        )
        seen.add((db_key, table))

    return drafts


def main() -> None:
    tenant_source = resolve_tenant_source("hh", "eios_hh")
    databases = tenant_source.settings.get("databases")
    if not isinstance(databases, dict) or not databases:
        raise SystemExit("tenants/hh.toml missing [sources.eios_hh.databases]")

    discoveries: list[dict[str, Any]] = []
    errors: list[dict[str, str]] = []

    for database_key, database_name in sorted(databases.items()):
        database_name = str(database_name)
        try:
            cred = resolve_database_credentials(
                database_name, tenant_source=tenant_source
            )
        except Exception as exc:
            # Fallback: try full credentials only under named section
            # (HH may not have the MK-style default merge section).
            alt_path = f"{tenant_source.secret_base_path}.{database_name}.credentials"
            try:
                cred = dlt.secrets[alt_path]
            except Exception:
                errors.append(
                    {
                        "database_key": database_key,
                        "database_name": database_name,
                        "error": f"{type(exc).__name__}: {exc}",
                    }
                )
                continue

        try:
            discoveries.append(
                _inspect_database(
                    database_key=database_key,
                    database_name=database_name,
                    secret_base=tenant_source.secret_base_path,
                    cred=cred,
                )
            )
            print(
                f"OK  {database_key} -> {database_name} "
                f"({_cred_endpoint(cred)})"
            )
        except Exception as exc:
            errors.append(
                {
                    "database_key": database_key,
                    "database_name": database_name,
                    "error": f"{type(exc).__name__}: {exc}",
                }
            )
            print(f"FAIL {database_key} -> {database_name}: {exc}")

    drafts = _draft_configs(discoveries)
    out = {
        "tenant": "hh",
        "source": "eios_hh",
        "secret_base_path": tenant_source.secret_base_path,
        "databases": databases,
        "errors": errors,
        "draft_eios_table_configs": drafts,
        "databases_detail": [
            {
                "database_key": d["database_key"],
                "database_name": d["database_name"],
                "secret_path": d["secret_path"],
                "endpoint": d["endpoint"],
                "schemas_seen": d["schemas_seen"],
                "table_count": len(d["tables"]),
                "tables": [
                    {
                        "table_name": t["table_name"],
                        "schema": t.get("schema"),
                        "primary_key": t.get("primary_key"),
                        "incremental_cursor_guess": t.get(
                            "incremental_cursor_guess"
                        ),
                        "outlet_column_guess": t.get("outlet_column_guess"),
                        "row_count": t.get("row_count"),
                        "columns": [
                            c["name"] for c in t.get("columns", [])
                        ],
                    }
                    for t in d["tables"]
                    if "error" not in t
                ],
            }
            for d in discoveries
        ],
    }

    out_path = _ROOT / "scripts" / "hh_eios_table_discovery.json"
    out_path.write_text(json.dumps(out, indent=2, default=str) + "\n")
    print(f"\nWrote {out_path}")
    print("\nDraft configs (known + prefix candidates):")
    for draft in drafts:
        pk = tuple(draft.get("primary_key") or ())
        print(
            f"  {draft['status']:16} {draft['database_key']:8} "
            f"{draft['table_name']:40} pk={pk!s:40} "
            f"cursor={draft.get('incremental_cursor')!r}"
        )


if __name__ == "__main__":
    main()
