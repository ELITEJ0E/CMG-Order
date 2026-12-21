{{
    config(
        materialized='incremental',
        incremental_strategy='append',
        pre_hook=[
            "set local jit = off",
            "set local statement_timeout = '10min'",
            "{{ replace_rows_in_place() }}",
        ],
        tags=['speed'],
        meta={
            'raw_indexes': [
                'eios_source.ort_odr_order.business_date',
                'eios_hh_source.txn_order.business_date',
                'genie.orders.business_date',
                'genie.refunds.business_date',
            ],
        },
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{#
  Speed layer: orders on each Tenant's open business days (after its
  batch_watermark), read straight from the raw tables dlt writes, with
  fct_orders' columns. Recomputed in full on every Sync (`dbt run -s tag:speed`,
  sync/run.py) because open days change until they close: refunds, voids and
  unvoids included. Small by construction, a day or two of orders.

  The floor (speed_floor: the earliest watermark of any Tenant, as a literal)
  is a constant Postgres can push into every source's scan and match to the raw
  date indexes (meta raw_indexes, which the load makes after each load:
  ingestion/raw_indexes.py; tests/test_raw_indexes.py holds the two together);
  the per-Tenant join alone cannot be pushed down, and the refresh
  then aggregates every order line ever ingested (23 s instead of seconds). JIT
  is off: the raw views' estimates run to millions of rows, so Postgres would
  spend seconds compiling a plan that reads a few thousand. A Tenant with no
  closed days yet (just onboarded) gets its days after the floor here; the rest
  arrive with its first batch build. The statement timeout stops a runaway plan
  from holding a core (see fct_speed_order_items); a refresh takes seconds.
#}
select
    orders.*,
    current_timestamp as updated_at
from {{ ref('int_orders_canonical') }} as orders
left join {{ ref('batch_watermark') }} as watermark
    on watermark.tenant_id = orders.tenant_id
where orders.business_date > {{ speed_floor() }}
    and (
        watermark.tenant_id is null
        or orders.business_date > watermark.closed_through_date
    )
