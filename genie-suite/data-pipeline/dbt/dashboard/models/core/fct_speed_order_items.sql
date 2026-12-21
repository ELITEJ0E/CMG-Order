{{
    config(
        materialized='incremental',
        incremental_strategy='append',
        pre_hook=[
            "set local jit = off",
            "set local enable_nestloop = off",
            "set local statement_timeout = '10min'",
            "{{ replace_rows_in_place() }}",
        ],
        tags=['speed'],
        meta={
            'raw_indexes': [
                'eios_source.ort_odr_order.business_date',
                'eios_source.ort_odt_orderdtl.business_date',
                'eios_hh_source.txn_order.business_date',
                'eios_hh_source.txn_order_item.order_id',
            ],
        },
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{#
  Speed layer: order lines on each Tenant's open business days (after its
  batch_watermark), with fct_order_items' columns and costing
  (cost_order_items). Recomputed in full on every Sync, like fct_speed_orders.
  The canonical lines are read through order_items_canonical(after=...) so the
  floor reaches the order headers too, not only the lines, so it reads by the
  headers' raw indexes as well as the lines' (meta raw_indexes; the load makes
  them, ingestion/raw_indexes.py). JIT is off for the reason given in
  fct_speed_orders.

  Nested loops are off: Postgres cannot estimate the watermark filter below (an
  `or` across the left join), guesses 1 row, and stacks nested loops over the
  `items` CTE, which has no index, so every level compares every pair of rows.
  On staging's window (30,157 lines) that ran for over 15 minutes at 100% of a
  core without finishing; with hash joins it takes half a second and gives the
  same rows. Both settings are `set local`: they end with this model's
  transaction. The timeout stops a runaway plan from holding a core; a refresh
  takes seconds.
#}
with items as (
    select src.*
    from ({{ order_items_canonical(after=speed_floor()) }}) as src
    left join {{ ref('batch_watermark') }} as watermark
        on watermark.tenant_id = src.tenant_id
    where watermark.tenant_id is null
        or src.business_date > watermark.closed_through_date
),

{{ cost_order_items() }}
