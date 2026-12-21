{{
    config(
        unique_key=['tenant_id', 'month'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

-- Monthly sibling of mart_daily_loyalty_points.sql — see that model's header.
-- MK: fct_loyalty_points. HH: fct_hh_order_loyalty_points.

with all_points as (
    select
        tenant_id,
        transaction_at,
        ingested_at,
        points_collected,
        points_redeemed
    from {{ ref('fct_loyalty_points') }}

    union all

    select
        tenant_id,
        transaction_at,
        ingested_at,
        points_collected,
        points_redeemed
    from {{ ref('fct_hh_order_loyalty_points') }}
),

affected_periods as (
    select distinct
        tenant_id,
        date_trunc('month', transaction_at) as month
    from all_points
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
)

select
    date_trunc('month', points.transaction_at) as month,
    points.tenant_id,
    coalesce(sum(points.points_collected), 0) as points_earned,
    coalesce(sum(points.points_redeemed), 0) as points_redeemed,
    count(*) as transactions,
    current_timestamp as refreshed_at
from all_points as points
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = points.tenant_id
    and affected_periods.month = date_trunc('month', points.transaction_at)
{% endif %}
group by
    date_trunc('month', points.transaction_at),
    points.tenant_id
