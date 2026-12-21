-- A table, not ephemeral: the member stages and the retention mart both read it, and its running median is the
-- costliest step of the Members marts' build.
{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'member_key', 'business_date'], 'unique': True},
]) }}

-- One row per Member per day they ordered, up to the as-of date, with the CDP's rhythm as it stood that day (step 18,
-- HITL 29): the Usual Gap (the median of the days between the days they ordered, up to and including this one; null
-- with one day) and the next day they ordered, as int_cdp_visit_days keeps them for the CDP's own Members. Also the
-- day's outlet (its last order's, so a band belongs to the outlet last visited) and the mean spend per day so far,
-- from which a band's usual monthly spend comes.
with days as (
    select
        tenant_id,
        member_key,
        business_date,
        sum(net_sales) as spend,
        (array_agg(outlet_id order by ordered_at desc, order_key desc))[1] as outlet_id,
        (array_agg(outlet_name order by ordered_at desc, order_key desc))[1] as outlet_name
    from {{ ref('int_member_orders') }}
    where business_date <= {{ shared.cdp_as_of_date() }}
    group by tenant_id, member_key, business_date
),

gaps as (
    select
        *,
        business_date - lag(business_date) over member_days as gap_days,
        lead(business_date) over member_days as next_visit_on,
        row_number() over member_days as days_visited,
        avg(spend) over member_days as usual_day_spend
    from days
    window member_days as (partition by tenant_id, member_key order by business_date)
),

gaps_so_far as (
    select
        *,
        array_agg(gap_days) filter (where gap_days is not null) over (
            partition by tenant_id, member_key order by business_date
        ) as gap_history
    from gaps
)

select
    tenant_id,
    member_key,
    business_date,
    next_visit_on,
    days_visited::integer as days_visited,
    (
        select round((percentile_cont(0.5) within group (order by gap))::numeric, 1)
        from unnest(gap_history) as gap
    ) as usual_gap_days,
    round(usual_day_spend::numeric, 2) as usual_day_spend,
    outlet_id,
    outlet_name
from gaps_so_far
