"""Where a Tenant's source loads: the dlt pipeline, named per Tenant, writing to the Tenant's warehouse by name.

The warehouse is a dlt named destination: `dlt.destinations.postgres(destination_name="pool_1")` reads
`[destination.pool_1.credentials]` from .dlt/secrets.toml, or `DESTINATION__POOL_1__CREDENTIALS__*` from the
environment. The Tenant's file names the warehouse (ingestion/tenant_config.py), and every Tenant's file is checked
before the pipeline is made, so an unknown name fails before anything loads.

The pipeline is `<tenant>_<source>` (`hh_eios_hh`, `mk_eios`), never with the warehouse in it: dlt keeps a pipeline's
state (its incremental cursors) in the raw dataset as well as on disk, so a Tenant whose raw dataset is copied to
another warehouse carries on from the same cursors there.
"""

from __future__ import annotations

import logging
from typing import Any

import dlt
from dlt.common.configuration import resolve_configuration
from dlt.common.utils import uniq_id
from dlt.common.versioned_state import compress_state, decompress_state
from dlt.destinations.impl.postgres.configuration import PostgresCredentials
from dlt.pipeline.state_sync import generate_pipeline_state_version_hash

from ingestion.tenant_config import pipeline_name as tenant_pipeline_name
from ingestion.tenant_config import tenant_warehouse

logger = logging.getLogger(__name__)

# Before the names were per Tenant, each source had one pipeline name for every Tenant. Its state, in each Tenant's raw
# dataset, is carried over to the Tenant's own name once (carry_over_state). To be removed once every warehouse has
# loaded each Tenant's sources under the new names (docs/plans/data-pipeline/README.md, step 7).
LEGACY_PIPELINE_NAMES = {
    "eios": "eios_pipeline",
    "eios_hh": "eios_hh_pipeline",
    "mp_api": "mp_api_pipeline",
    "mp_db": "mp_db_pipeline",
}

STATE_TABLE = "_dlt_pipeline_state"
LOADS_TABLE = "_dlt_loads"


def warehouse_destination(warehouse: str) -> Any:
    """dlt's Postgres destination for a warehouse, by its name."""
    return dlt.destinations.postgres(destination_name=warehouse)


def warehouse_credentials(warehouse: str) -> PostgresCredentials:
    """The credentials a load writes to a warehouse with, by its name, for a script that reads or fixes its raw data."""
    return resolve_configuration(PostgresCredentials(), sections=("destination", warehouse, "credentials"))


def warehouse_engine(warehouse: str) -> Any:
    """A SQLAlchemy engine on a warehouse, by its name, signed in as its loader."""
    from dlt.sources.sql_database import engine_from_credentials

    return engine_from_credentials(warehouse_credentials(warehouse))


def tenant_pipeline(
    *,
    tenant_slug: str | None,
    source_slug: str,
    dataset_name: str,
    destination: Any = None,
    pipeline_name: str | None = None,
) -> Any:
    """The dlt pipeline that loads one Tenant's source into its dataset in the Tenant's warehouse.

    `destination` and `pipeline_name` override the Tenant's (a test's duckdb, a mock generator); without a Tenant both
    are required, since there is no file to name the warehouse.
    """
    if tenant_slug is None:
        if destination is None or pipeline_name is None:
            raise ValueError(
                f"Loading {source_slug} without a Tenant needs destination= and pipeline_name=: only a Tenant's file "
                "names a warehouse."
            )
        return dlt.pipeline(pipeline_name=pipeline_name, destination=destination, dataset_name=dataset_name)

    warehouse = tenant_warehouse(tenant_slug)
    pipeline = dlt.pipeline(
        pipeline_name=pipeline_name or tenant_pipeline_name(tenant_slug, source_slug),
        destination=destination if destination is not None else warehouse_destination(warehouse),
        dataset_name=dataset_name,
    )
    legacy = LEGACY_PIPELINE_NAMES.get(source_slug)
    if pipeline_name is None and destination is None and legacy is not None:
        carry_over_state(pipeline, legacy)
    return pipeline


def carry_over_state(pipeline: Any, legacy_name: str) -> bool:
    """Copy the legacy pipeline's newest state in the pipeline's dataset to the pipeline's own name, once.

    dlt restores a pipeline that has no local state from the newest row of `_dlt_pipeline_state` with its name whose
    load completed, so the first load under the new name carries on from the legacy pipeline's cursors instead of
    loading from the start. The copy keeps the legacy row's load, version and contents, with only the pipeline's name
    changed (and the hash dlt keeps of the contents).

    Does nothing when the dataset has a state row under the new name already (it carried over, or loaded since), or no
    completed legacy state. True when it copied one.
    """
    with pipeline.sql_client() as client:
        state_table = client.make_qualified_table_name(STATE_TABLE)
        loads_table = client.make_qualified_table_name(LOADS_TABLE)
        exists = client.execute_sql(
            "select to_regclass(%s) is not null and to_regclass(%s) is not null", state_table, loads_table
        )[0][0]
        if not exists:
            return False
        if client.execute_sql(f"select 1 from {state_table} where pipeline_name = %s limit 1", pipeline.pipeline_name):
            return False
        rows = client.execute_sql(
            f"""
            select s.version, s.engine_version, s.state, s._dlt_load_id
            from {state_table} as s join {loads_table} as l on l.load_id = s._dlt_load_id
            where s.pipeline_name = %s and l.status = 0
            order by l.load_id desc
            limit 1
            """,
            legacy_name,
        )
        if not rows:
            return False
        version, engine_version, blob, load_id = rows[0]
        state = decompress_state(blob)
        state["pipeline_name"] = pipeline.pipeline_name
        state["_version_hash"] = generate_pipeline_state_version_hash(state)
        client.execute_sql(
            f"""
            insert into {state_table}
                (version, engine_version, pipeline_name, state, created_at, version_hash, _dlt_load_id, _dlt_id)
            values (%s, %s, %s, %s, now(), %s, %s, %s)
            """,
            version,
            engine_version,
            pipeline.pipeline_name,
            compress_state(state),
            state["_version_hash"],
            load_id,
            uniq_id(),
        )
    logger.warning(
        "carried dlt state over from pipeline %s to %s in %s (version %s, load %s)",
        legacy_name,
        pipeline.pipeline_name,
        pipeline.dataset_name,
        version,
        load_id,
    )
    return True
