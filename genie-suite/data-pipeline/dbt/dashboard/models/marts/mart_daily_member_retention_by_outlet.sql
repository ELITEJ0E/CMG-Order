{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'business_date', 'outlet_id', 'joined_through'], 'unique': True},
]) }}

-- Member Retention Rate's parts for each day (step 18, HITL 29): the Members who were Active a year before it, by the
-- outlet they had last visited then and the channel they joined through, and how many of them are Active on the day.
-- mart_member_stages' Active periods never overlap, so a Member is in a day's cohort at most once.
with active_days as (
    select
        stages.tenant_id,
        stages.member_key,
        stages.outlet_id,
        stages.outlet_name,
        coalesce(stages.joined_through, '') as joined_through,
        day::date as business_date
    from {{ ref('mart_member_stages') }} as stages
    cross join generate_series(
        stages.started_on, coalesce(stages.ended_on, {{ shared.cdp_as_of_date() }}), interval '1 day'
    ) as day
    where stages.stage = 'active'
),

-- Each day a year after a day Active, up to the as-of date, and whether the Member is Active on it.
cohort as (
    select
        year_ago.tenant_id,
        year_ago.outlet_id,
        year_ago.outlet_name,
        year_ago.joined_through,
        (year_ago.business_date + interval '1 year')::date as business_date,
        now_active.member_key is not null as still_active
    from active_days as year_ago
    left join active_days as now_active
        on now_active.tenant_id = year_ago.tenant_id
        and now_active.member_key = year_ago.member_key
        and now_active.business_date = (year_ago.business_date + interval '1 year')::date
    where year_ago.business_date + interval '1 year' <= {{ shared.cdp_as_of_date() }}
)

select
    tenant_id::bigint as tenant_id,
    business_date,
    outlet_id::text as outlet_id,
    max(outlet_name)::text as outlet_name,
    joined_through::text as joined_through,
    count(*)::integer as members_year_ago,
    count(*) filter (where still_active)::integer as still_active,
    current_timestamp as refreshed_at
from cohort
group by tenant_id, business_date, outlet_id, joined_through
