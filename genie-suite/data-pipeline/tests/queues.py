"""The run queues in tests: a test database per warehouse on the dev Postgres, each with schema `pipeline` as the runner
migrates it (tests/conftest.py makes them), signed in as its superuser.

| Warehouse       | Test database                         |
|-----------------|---------------------------------------|
| `pool_1`        | `genie_runner_testing_pool_1`         |
| `silo_mk`       | `genie_runner_testing_silo_mk`        |
| `cdp_warehouse` | `genie_runner_testing_cdp_warehouse`  |

Databases of their own, not the warehouses' (genie_analytics) or the Dashboard's test database: each test drops and
migrates schema `pipeline` again. Settings: PIPELINE_TEST_DB_HOST (127.0.0.1), PIPELINE_TEST_DB_PORT (54321),
PIPELINE_TEST_DB_USERNAME and PIPELINE_TEST_DB_PASSWORD (postgres).
"""

from __future__ import annotations

import os
from typing import Any

import psycopg2
from psycopg2.extensions import connection as Connection

from runner import runs
from runner.warehouses import Warehouse, named

SERVER = {
    "host": os.environ.get("PIPELINE_TEST_DB_HOST", "127.0.0.1"),
    "port": int(os.environ.get("PIPELINE_TEST_DB_PORT", "54321")),
    "user": os.environ.get("PIPELINE_TEST_DB_USERNAME", "postgres"),
    "password": os.environ.get("PIPELINE_TEST_DB_PASSWORD", "postgres"),
    "connect_timeout": 3,
}
TEST_DATABASES = {
    name: f"genie_runner_testing_{name}" for name in ("pool_1", "silo_mk", "cdp_warehouse")
}
# The one a test that needs any database uses (tests/test_destination.py).
TEST_DATABASE = TEST_DATABASES["pool_1"]

POOL_1, SILO_MK, CDP = named("pool_1"), named("silo_mk"), named("cdp_warehouse")
WAREHOUSES = (CDP, POOL_1, SILO_MK)


def connect_to(warehouse: str | Warehouse) -> Connection:
    name = warehouse if isinstance(warehouse, str) else warehouse.name
    return psycopg2.connect(**SERVER, dbname=TEST_DATABASES[name])


def target_env(*names: str) -> dict[str, str]:
    """The dbt targets' settings that point the warehouses named at their test databases, for the code that signs in
    by its dbt target (runner/warehouses.py): runner/child.py and `python -m runner`."""
    env = {}
    for name in names:
        prefix = f"DBT_{name.upper()}_"
        env |= {
            prefix + "HOST": str(SERVER["host"]),
            prefix + "PORT": str(SERVER["port"]),
            prefix + "DATABASE": TEST_DATABASES[name],
            prefix + "USER": str(SERVER["user"]),
            prefix + "PASSWORD": str(SERVER["password"]),
        }
    return env


def request(connection: Connection, product: str, kind: str, tenant_id: int | None = None) -> tuple[int, bool]:
    with connection, connection.cursor() as cursor:
        return runs.request_run(cursor, product, kind, tenant_id=tenant_id, requested_by="test")


def run_row(connection: Connection, run_id: int) -> dict[str, Any]:
    row = runs.get_run(connection, run_id)
    assert row is not None
    return row


def statuses(connection: Connection) -> dict[int, str]:
    with connection, connection.cursor() as cursor:
        cursor.execute("select id, status from pipeline.runs order by id")
        return dict(cursor.fetchall())
