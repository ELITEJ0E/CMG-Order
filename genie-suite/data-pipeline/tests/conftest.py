"""Fixtures for the tests of the run queues (tests/queues.py): skipped when the dev Postgres can't be reached."""

from __future__ import annotations

from collections.abc import Iterator

import psycopg2
import pytest
from psycopg2.extensions import connection as Connection

from queues import SERVER, TEST_DATABASES, connect_to
from runner.db import migrate


@pytest.fixture(scope="session")
def test_database() -> None:
    """Every warehouse's test database, made when missing."""
    try:
        server = psycopg2.connect(**SERVER, dbname="postgres")
    except psycopg2.OperationalError as error:
        pytest.skip(f"No dev Postgres for the queue's tests: {error}")
    server.autocommit = True
    with server.cursor() as cursor:
        for database in TEST_DATABASES.values():
            cursor.execute("select 1 from pg_database where datname = %s", (database,))
            if cursor.fetchone() is None:
                cursor.execute(f"create database {database}")
    server.close()


@pytest.fixture
def queues(test_database: None) -> Iterator[dict[str, Connection]]:
    """A connection to each warehouse's freshly migrated queue, by warehouse name."""
    connections = {name: connect_to(name) for name in TEST_DATABASES}
    for connection in connections.values():
        with connection, connection.cursor() as cursor:
            cursor.execute("drop schema if exists pipeline cascade")
        migrate(connection)
    yield connections
    for connection in connections.values():
        connection.close()


@pytest.fixture
def pool(queues: dict[str, Connection]) -> Connection:
    """pool_1's queue: the Dashboard's."""
    return queues["pool_1"]


@pytest.fixture
def cdp(queues: dict[str, Connection]) -> Connection:
    """cdp_warehouse's queue: the CDP's."""
    return queues["cdp_warehouse"]
