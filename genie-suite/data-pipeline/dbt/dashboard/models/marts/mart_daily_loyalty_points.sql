{{
    config(
        unique_key=['tenant_id', 'business_date'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Tenant-level daily points earned/redeemed for the Loyalty > Points tab
-- (points-earned / points-redeemed KPIs, redemption-rate KPI, and the
-- Loyalty programme snapshot panel). No outlet/tier/channel grain — none of
-- today's panels need it.
--
-- MK: fct_loyalty_points (mp_api loyalty_points_report).
-- HH: fct_hh_order_loyalty_points (synthetic overlay from fct_orders).

with all_points as (
    select
        tenant_id,
        business_date,
        ingested_at,
        points_collected,
        points_redeemed
    from {{ ref('fct_loyalty_points') }}

    union all

    select
        tenant_id,
        business_date,
        ingested_at,
        points_collected,
        points_redeemed
    from {{ ref('fct_hh_order_loyalty_points') }}
),

affected_periods as (
    select distinct
        tenant_id,
        business_date
    from all_points
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
)

select
    points.business_date,
    points.tenant_id,
    coalesce(sum(points.points_collected), 0) as points_earned,
    coalesce(sum(points.points_redeemed), 0) as points_redeemed,
    count(*) as transactions,
    current_timestamp as refreshed_at
from all_points as points
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = points.tenant_id
    and affected_periods.business_date = points.business_date
{% endif %}
group by
    points.business_date,
    points.tenant_id
