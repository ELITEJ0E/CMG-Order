{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'member_key', 'started_on'], 'unique': True},
    {'columns': ['tenant_id', 'stage', 'started_on']},
]) }}

-- Each Member's recency band over time, up to the as-of date (step 18, HITL 29): the CDP's Lifecycle Stage rule
-- (../shared/macros/lifecycle_stage.sql, as cdp_member_stages) run over the EIOS Members the Dashboard counts, in the prototype's five
-- bands. After each day ordered, by days quiet against the Member's stage gap: Active up to 2x, Cooling (the CDP's
-- Lapsing) up to 3x, At Risk up to 4x, Lapsed (the CDP's Dormant) up to 365 days, then Lost; each cut short by the
-- next order. Never Visited runs from joining to the first order. A band carries the outlet of the day that started
-- it (the outlet last visited) and the Member's usual monthly spend as of then: their mean spend per day ordered x 30
-- / their stage gap. Periods are not merged across orders, so each keeps its own outlet and spend; they never
-- overlap. `ended_on` is the last day, null while it lasts.
with visit_days as (
    select
        *,
        {{ shared.cdp_stage_gap_days('usual_gap_days') }} as stage_gap_days
    from {{ ref('int_member_visit_days') }}
),

after_visits as (
    select
        visit_days.tenant_id,
        visit_days.member_key,
        bands.stage,
        visit_days.business_date + bands.first_day as started_on,
        least(visit_days.business_date + bands.last_day, visit_days.next_visit_on - 1) as ended_on,
        visit_days.outlet_id,
        visit_days.outlet_name,
        round(visit_days.usual_day_spend * 30 / visit_days.stage_gap_days, 2) as usual_monthly_spend
    from visit_days
    cross join lateral (values
        ('active', 0, {{ shared.cdp_stage_last_day('active', 'visit_days.stage_gap_days') }}),
        (
            'cooling',
            {{ shared.cdp_stage_last_day('active', 'visit_days.stage_gap_days') }} + 1,
            {{ shared.cdp_stage_last_day('lapsing', 'visit_days.stage_gap_days') }}
        ),
        (
            'at_risk',
            {{ shared.cdp_stage_last_day('lapsing', 'visit_days.stage_gap_days') }} + 1,
            {{ shared.cdp_stage_last_day('at_risk', 'visit_days.stage_gap_days') }}
        ),
        ('lapsed', {{ shared.cdp_stage_last_day('at_risk', 'visit_days.stage_gap_days') }} + 1, 365),
        ('lost', 366, null)
    ) as bands (stage, first_day, last_day)
    where visit_days.business_date + bands.first_day < coalesce(visit_days.next_visit_on, 'infinity'::date)
        and visit_days.business_date + bands.first_day <= {{ shared.cdp_as_of_date() }}
),

before_first_orders as (
    select
        members.tenant_id,
        members.member_key,
        'never_visited' as stage,
        members.joined_on as started_on,
        members.first_order_on - 1 as ended_on,
        cast(null as text) as outlet_id,
        cast(null as text) as outlet_name,
        cast(null as numeric) as usual_monthly_spend
    from {{ ref('mart_members') }} as members
    where members.joined_on <= {{ shared.cdp_as_of_date() }}
        and members.joined_on < coalesce(members.first_order_on, 'infinity'::date)
),

periods as (
    select * from after_visits
    union all
    select * from before_first_orders
)

select
    periods.tenant_id::bigint as tenant_id,
    periods.member_key::text as member_key,
    periods.stage::text as stage,
    periods.started_on::date as started_on,
    (case when periods.ended_on >= {{ shared.cdp_as_of_date() }} then null else periods.ended_on end)::date as ended_on,
    periods.outlet_id::text as outlet_id,
    periods.outlet_name::text as outlet_name,
    members.joined_through::text as joined_through,
    periods.usual_monthly_spend::numeric as usual_monthly_spend,
    current_timestamp as refreshed_at
from periods
inner join {{ ref('mart_members') }} as members
    on members.tenant_id = periods.tenant_id
    and members.member_key = periods.member_key
