{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'business_date', 'outlet_id', 'joined_through', 'stage'], 'unique': True},
]) }}

-- Members in each recency band at the end of each day, by the outlet they last visited and the channel they joined
-- through, from the Tenant's first
-- member order to the as-of date (step 18, HITL 29), with their usual monthly spend: Active Members, Members at Risk
-- and the Recency Distribution. Every band of every outlet the Tenant's Members visited is on every day, 0 included;
-- Never Visited has no outlet or channel (empty strings). Counted from mart_member_stages as Members entering and leaving
-- each band, as cdp_lifecycle_daily counts the CDP's.
with periods as (
    select
        tenant_id,
        coalesce(outlet_id, '') as outlet_id,
        outlet_name,
        coalesce(joined_through, '') as joined_through,
        stage,
        started_on,
        ended_on,
        coalesce(usual_monthly_spend, 0) as spend
    from {{ ref('mart_member_stages') }}
),

changes as (
    select tenant_id, outlet_id, joined_through, stage, started_on as business_date, 1 as members, spend
    from periods
    union all
    select tenant_id, outlet_id, joined_through, stage, ended_on + 1, -1, -spend
    from periods
    where ended_on is not null
),

daily_changes as (
    select tenant_id, outlet_id, joined_through, stage, business_date, sum(members) as members, sum(spend) as spend
    from changes
    group by tenant_id, outlet_id, joined_through, stage, business_date
),

outlets as (
    select tenant_id, outlet_id, max(outlet_name) as outlet_name
    from periods
    group by tenant_id, outlet_id
),

bands as (
    select distinct tenant_id, outlet_id, joined_through, stage
    from periods
),

history as (
    select tenant_id, min(started_on) as first_day
    from periods
    group by tenant_id
),

days as (
    select bands.tenant_id, bands.outlet_id, bands.joined_through, bands.stage, day::date as business_date
    from bands
    inner join history on history.tenant_id = bands.tenant_id
    cross join generate_series(history.first_day, {{ shared.cdp_as_of_date() }}, interval '1 day') as day
)

select
    days.tenant_id::bigint as tenant_id,
    days.business_date::date as business_date,
    days.outlet_id::text as outlet_id,
    outlets.outlet_name::text as outlet_name,
    days.joined_through::text as joined_through,
    days.stage::text as stage,
    (sum(coalesce(daily_changes.members, 0)) over band_days)::integer as members,
    round((sum(coalesce(daily_changes.spend, 0)) over band_days)::numeric, 2) as usual_monthly_spend,
    current_timestamp as refreshed_at
from days
inner join outlets
    on outlets.tenant_id = days.tenant_id
    and outlets.outlet_id = days.outlet_id
left join daily_changes
    on daily_changes.tenant_id = days.tenant_id
    and daily_changes.outlet_id = days.outlet_id
    and daily_changes.joined_through = days.joined_through
    and daily_changes.stage = days.stage
    and daily_changes.business_date = days.business_date
window band_days as (
    partition by days.tenant_id, days.outlet_id, days.joined_through, days.stage order by days.business_date
)
