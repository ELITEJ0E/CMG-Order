-- A table, not a view like the other intermediates: the profile and the stage history both read it, and its running
-- median is the costliest step of the CDP's build.
{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'member_id', 'business_date'], 'unique': True},
]) }}

-- One row per Member per day they visited, up to the as-of date: the days since the day before it they visited (null on
-- the first), their Usual Gap as it stood that day (the median
-- number of days between the days they visited, up to and including it) and the next day they visited. Visits on the
-- same day are one day here, so a table paying in two orders does not halve the gap. With one day visited there is no
-- rhythm yet, and usual_gap_days is null; two days give their one gap (slice 10, D3). The stage history replays the
-- days between Visits from it (CDP slice 12, D6), and int_cdp_member_gaps takes each Member's latest row.
with visit_days as (
    select distinct tenant_id, member_id, business_date
    from {{ ref('int_cdp_visits') }}
),

gaps as (
    select
        tenant_id,
        member_id,
        business_date,
        business_date - lag(business_date) over member_days as gap_days,
        lead(business_date) over member_days as next_visit_on,
        row_number() over member_days as days_visited
    from visit_days
    window member_days as (partition by tenant_id, member_id order by business_date)
),

-- Every gap of the Member so far, up to and including the day's own.
gaps_so_far as (
    select
        *,
        array_agg(gap_days) filter (where gap_days is not null) over (
            partition by tenant_id, member_id order by business_date
        ) as gap_history
    from gaps
)

select
    tenant_id,
    member_id,
    business_date,
    gap_days::integer as gap_days,
    next_visit_on,
    days_visited::integer as days_visited,
    (
        select round((percentile_cont(0.5) within group (order by gap))::numeric, 1)
        from unnest(gap_history) as gap
    ) as usual_gap_days
from gaps_so_far
