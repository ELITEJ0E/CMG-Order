{{ config(indexes=[
    {'columns': ['tenant_id', 'member_id', 'started_on'], 'unique': True},
    {'columns': ['tenant_id', 'started_on']},
]) }}

-- Each Member's Lifecycle Stage spans, up to the as-of date, before cdp_member_stages merges them (CDP slice 12, D6;
-- CDP v1.1 gaps W20a): one row per span in a stage between two Visits, with the day visited it follows. Between two
-- days visited, the stage is fixed by the days quiet and the Usual Gap as of the earlier day, by the same rule as
-- cdp_member_profile's stage today (cdp_lifecycle_stage). So each day visited starts up to four spans, Active,
-- Lapsing, At risk and Dormant, cut short by the next Visit. Never visited runs from joining to the first Visit, and
-- follows no Visit. A span's ended_on is its last day, null while it lasts. On a day, the span covering it gives the
-- Member's stage, and the day less visited_on their days quiet.
with visit_days as (
    select
        *,
        {{ shared.cdp_stage_gap_days('usual_gap_days') }} as stage_gap_days
    from {{ ref('int_cdp_visit_days') }}
),

first_visits as (
    select tenant_id, member_id, min(business_date) as first_visit_on
    from visit_days
    group by tenant_id, member_id
),

-- Every stage each day visited leads to, as days quiet from that day, then cut at the next Visit.
after_visits as (
    select
        visit_days.tenant_id,
        visit_days.member_id,
        stages.stage,
        visit_days.business_date + stages.first_day as started_on,
        least(visit_days.business_date + stages.last_day, visit_days.next_visit_on - 1) as ended_on,
        visit_days.business_date as visited_on
    from visit_days
    cross join lateral (values
        ('active', 0, {{ shared.cdp_stage_last_day('active', 'visit_days.stage_gap_days') }}),
        (
            'lapsing',
            {{ shared.cdp_stage_last_day('active', 'visit_days.stage_gap_days') }} + 1,
            {{ shared.cdp_stage_last_day('lapsing', 'visit_days.stage_gap_days') }}
        ),
        (
            'at_risk',
            {{ shared.cdp_stage_last_day('lapsing', 'visit_days.stage_gap_days') }} + 1,
            {{ shared.cdp_stage_last_day('at_risk', 'visit_days.stage_gap_days') }}
        ),
        ('dormant', {{ shared.cdp_stage_last_day('at_risk', 'visit_days.stage_gap_days') }} + 1, null)
    ) as stages (stage, first_day, last_day)
    where visit_days.business_date + stages.first_day < coalesce(visit_days.next_visit_on, 'infinity'::date)
        and visit_days.business_date + stages.first_day <= {{ shared.cdp_as_of_date() }}
),

before_first_visits as (
    select
        members.tenant_id,
        members.member_id,
        'never_visited' as stage,
        members.joined_on as started_on,
        first_visits.first_visit_on - 1 as ended_on,
        null::date as visited_on
    from {{ ref('stg_cdp__members') }} as members
    left join first_visits
        on first_visits.tenant_id = members.tenant_id and first_visits.member_id = members.member_id
    where members.joined_on <= {{ shared.cdp_as_of_date() }}
        and members.joined_on < coalesce(first_visits.first_visit_on, 'infinity'::date)
),

spans as (
    select * from after_visits
    union all
    select * from before_first_visits
)

select
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    stage::text as stage,
    started_on::date as started_on,
    -- A span reaching the as-of date lasts: what comes after it is not known yet.
    (case when ended_on >= {{ shared.cdp_as_of_date() }} then null else ended_on end)::date as ended_on,
    visited_on::date as visited_on
from spans
