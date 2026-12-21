from __future__ import annotations

from collections.abc import Mapping
from typing import Any

from dlt.common.configuration import resolve_configuration
from dlt.common.configuration.specs import ConnectionStringCredentials
from dlt.sources.sql_database import engine_from_credentials
from sqlalchemy.engine import Engine


def create_database_engine(credentials: str | Mapping[str, Any] | Any) -> Engine:
    """One SQLAlchemy engine for a source database, to share across its sql_table resources.

    Given credentials instead of an engine, sql_table creates an engine per table and
    disposes it once the table is read, so every table pays for its own login. Against
    a remote SQL Server that is several network round trips per table.

    The caller disposes the engine after the pipeline run. Tables sharing an engine must
    be read one at a time (extract `next_item_mode = "fifo"`): round-robin keeps a
    connection open for every table that has started.
    """
    if isinstance(credentials, Mapping):
        credentials = resolve_configuration(
            ConnectionStringCredentials(), explicit_value=dict(credentials)
        )
    return engine_from_credentials(credentials)
