"""A warehouse's schema `pipeline` (its run queue) and that schema's versioned migrations.

Each warehouse the runner serves has the schema, owned by the warehouse's transform login (`dashboard_transform`,
`cdp_transform`), as the schemas dbt builds are (infra/postgres/grants/warehouse.sql). It is not dbt's: nothing in the
dbt projects makes, drops or grants on it. Each file in migrations/ is applied once per warehouse, in name order, and
recorded in `pipeline.schema_migrations`. The runner applies them to every warehouse it serves when it starts (and
`python -m runner migrate`), signed in as that transform: all of a warehouse's in one transaction, under a lock, so two
runners starting together migrate once. A migration is never edited once applied anywhere: add another.
"""

from __future__ import annotations

import logging
from pathlib import Path

import psycopg2
from psycopg2.extensions import connection as Connection

from runner.warehouses import Database

logger = logging.getLogger(__name__)

MIGRATIONS_DIR = Path(__file__).resolve().parent / "migrations"


def connect(database: Database) -> Connection:
    return psycopg2.connect(**database.connect_kwargs(), application_name="pipeline-runner", connect_timeout=10)


def migrate(connection: Connection) -> list[str]:
    """Apply the migrations not applied yet to the warehouse. Returns their versions."""
    with connection, connection.cursor() as cursor:
        cursor.execute("select pg_advisory_xact_lock(hashtext('pipeline.migrate'))")
        cursor.execute("create schema if not exists pipeline")
        cursor.execute(
            """
            create table if not exists pipeline.schema_migrations (
                version text primary key,
                applied_at timestamptz not null default now()
            )
            """
        )
        cursor.execute("select version from pipeline.schema_migrations")
        applied = {row[0] for row in cursor.fetchall()}
        versions = []
        for path in sorted(MIGRATIONS_DIR.glob("*.sql")):
            if path.stem in applied:
                continue
            cursor.execute(path.read_text())
            cursor.execute("insert into pipeline.schema_migrations (version) values (%s)", (path.stem,))
            versions.append(path.stem)
    for version in versions:
        logger.info("applied migration %s in %s", version, connection.info.dbname)
    return versions
