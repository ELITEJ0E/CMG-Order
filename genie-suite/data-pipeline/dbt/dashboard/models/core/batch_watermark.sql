{{
    config(
        materialized='incremental',
        incremental_strategy='append',
        pre_hook="{{ replace_rows_in_place() }}"
    )
}}

{#
  The watermark: the last business date each Tenant's batch layer has closed.
  Batch marts hold days up to it, the speed layer days after it, so the two
  never overlap and leave no gap. It is the newest day in fct_orders, not the
  wall clock: until the nightly build closes yesterday, yesterday stays in the
  speed layer. The nightly job builds this only when the batch layer built and
  passed, then what reads it: the speed layer and the serving views
  (sync/transform.py, build_batch_layer), so a failed batch build leaves the
  watermark where it was. Replaced in place (replace_rows_in_place) because
  views read it.
#}
select
    tenant_id,
    max(business_date) as closed_through_date,
    current_timestamp as refreshed_at
from {{ ref('fct_orders') }}
group by tenant_id
