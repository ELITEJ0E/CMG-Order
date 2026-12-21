{{
    config(
        materialized='view'
    )
}}

{#
  HH demo customer segment catalog — reference definitions only from
  seed_eios_hh_customer_segments. Segments overlap by design; planning stats
  are indicative demo numbers, not computed from membership or transactions.
  Not RFM, not mart_daily_sales_by_customer_segment (member vs guest), and
  must not be joined to dim_customers / dim_members / orders for assignment.
  HH tenants only: cross-joined to distinct tenant_id from stg_eios_hh_customers.
#}

with hh_tenants as (
    select distinct tenant_id
    from {{ ref('stg_eios_hh_customers') }}
)

select
    hh_tenants.tenant_id,
    segments.segment_code,
    segments.segment_name,
    segments.segment_type,
    segments.definition,
    segments.qualifying_rule,
    segments.primary_day_part,
    segments.typical_channels,
    segments.typical_categories,
    segments.pct_of_member_base,
    segments.indicative_members,
    segments.avg_order_value,
    segments.visits_per_month,
    segments.avg_basket_items,
    segments.recommended_action,
    segments.status,
    current_timestamp as refreshed_at
from {{ ref('seed_eios_hh_customer_segments') }} as segments
cross join hh_tenants
