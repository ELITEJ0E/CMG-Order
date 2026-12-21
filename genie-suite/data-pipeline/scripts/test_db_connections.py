"""Test DLT MSSQL source and Postgres destination connections."""

from __future__ import annotations

import sys
from pathlib import Path
from typing import Any

_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

from sqlalchemy import text
from dlt.common.configuration import resolve_configuration
from dlt.destinations.impl.postgres.configuration import PostgresCredentials
from dlt.sources.credentials import ConnectionStringCredentials
from dlt.sources.sql_database import engine_from_credentials

from eios.source import (
    credentials_secret_path,
    resolve_database_credentials,
    resolve_database_name,
)
from ingestion.destination import warehouse_credentials
from ingestion.tenant_config import dashboard_warehouses


def _cred_summary(cred: Any) -> dict[str, Any]:
    if isinstance(cred, dict):
        return {
            "drivername": cred.get("drivername"),
            "host": cred.get("host"),
            "port": cred.get("port"),
            "database": cred.get("database"),
        }
    return {"type": type(cred).__name__}


def _to_engine_credentials(cred: Any) -> Any:
    if isinstance(cred, dict):
        if cred.get("drivername"):
            spec = ConnectionStringCredentials()
            for key, value in cred.items():
                setattr(spec, key, value)
            return resolve_configuration(spec)
        spec = PostgresCredentials()
        for key, value in cred.items():
            setattr(spec, key, value)
        return resolve_configuration(spec)
    return cred


def test_connection(label: str, cred: Any) -> bool:
    summary = _cred_summary(cred)
    endpoint = f"{summary.get('host')}:{summary.get('port')}/{summary.get('database')}"
    try:
        engine = engine_from_credentials(_to_engine_credentials(cred))
        with engine.connect() as conn:
            conn.execute(text("SELECT 1")).scalar()
        print(f"OK  {label} ({endpoint})")
        return True
    except Exception as exc:
        print(f"FAIL {label} ({endpoint}): {exc}")
        return False


def main() -> None:
    results: list[bool] = []

    for db_key in ("orders", "boh", "boh_menu"):
        db_name = resolve_database_name(db_key)
        secret_path = credentials_secret_path(db_name)
        cred = resolve_database_credentials(db_name)
        results.append(test_connection(f"MSSQL {db_key} [{secret_path}]", cred))

    for warehouse in sorted(dashboard_warehouses()):
        results.append(test_connection(f"Warehouse {warehouse}", warehouse_credentials(warehouse)))

    if not all(results):
        raise SystemExit(1)


if __name__ == "__main__":
    main()
