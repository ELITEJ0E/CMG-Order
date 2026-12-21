{{
    config(
        materialized='table',
        indexes=[
            {'columns': ['tenant_id']},
        ],
    )
}}

-- Member retention cohort analysis (Customers › Lifecycle). cohort_month is
-- dim_members.joined_at truncated to month; period_offset is the number of
-- calendar months between that cohort month and a later month in which at
-- least one of the cohort's members had a visit (int_member_visits).
-- Standard cohort-retention methodology, capped at a 12-month lookback per
-- cohort (offsets 0-12) — long enough to show a full year of decay without
-- an unbounded grid.
--
-- Monthly-only grain, full-table rebuild (not incremental): the cohort
-- universe and its retention numbers are small (cohorts x 13 offsets) and
-- every row needs to be re-evaluated on every run anyway, because "has this
-- offset month elapsed yet" changes purely from time passing, exactly like
-- mart_daily_customer_churn.sql's snapshot — there's no incrementally
-- affected subset here either.
--
-- A cohort that hasn't reached a given offset month yet gets NO ROW for
-- that (cohort_month, period_offset) combination at all — never a
-- fabricated 0. This is load-bearing for the panel's stated averaging
-- logic ("the three figures above the grid average every cohort old enough
-- to have reached that month, so a cohort with no month 6 yet cannot drag
-- month 6 down"): a missing row and a genuine 0% retention are different
-- facts, and conflating them would bias that average. See cohort_offset_spine
-- below, which only emits an offset once cohort_month + period_offset
-- months <= the current calendar month.

with members as (
    select
        member_key,
        tenant_id,
        date_trunc('month', joined_at)::date as cohort_month
    from {{ ref('dim_members') }}
    where joined_at is not null
),

cohort_sizes as (
    select
        tenant_id,
        cohort_month,
        count(distinct member_key) as cohort_size
    from members
    group by tenant_id, cohort_month
),

member_visit_months as (
    select distinct
        tenant_id,
        member_key,
        date_trunc('month', visit_date)::date as visit_month
    from {{ ref('int_member_visits') }}
),

member_offsets as (
    select
        members.tenant_id,
        members.cohort_month,
        members.member_key,
        (
            (extract(year from member_visit_months.visit_month) - extract(year from members.cohort_month)) * 12
            + (extract(month from member_visit_months.visit_month) - extract(month from members.cohort_month))
        )::integer as period_offset
    from members
    inner join member_visit_months
        on member_visit_months.tenant_id = members.tenant_id
        and member_visit_months.member_key = members.member_key
    where member_visit_months.visit_month >= members.cohort_month
),

active_by_offset as (
    select
        tenant_id,
        cohort_month,
        period_offset,
        count(distinct member_key) as active_members
    from member_offsets
    where period_offset between 0 and 12
    group by tenant_id, cohort_month, period_offset
),

cohort_offset_spine as (
    select
        cohort_sizes.tenant_id,
        cohort_sizes.cohort_month,
        cohort_sizes.cohort_size,
        offsets.period_offset
    from cohort_sizes
    cross join generate_series(0, 12) as offsets(period_offset)
    where cohort_sizes.cohort_month + (offsets.period_offset || ' months')::interval
        <= date_trunc('month', current_date)
)

select
    cohort_offset_spine.tenant_id,
    cohort_offset_spine.cohort_month,
    cohort_offset_spine.period_offset,
    cohort_offset_spine.cohort_size,
    coalesce(active_by_offset.active_members, 0) as active_members,
    case
        when cohort_offset_spine.cohort_size > 0
            then coalesce(active_by_offset.active_members, 0)::numeric / cohort_offset_spine.cohort_size
        else 0
    end as retention_pct,
    current_timestamp as refreshed_at
from cohort_offset_spine
left join active_by_offset
    on active_by_offset.tenant_id = cohort_offset_spine.tenant_id
    and active_by_offset.cohort_month = cohort_offset_spine.cohort_month
    and active_by_offset.period_offset = cohort_offset_spine.period_offset
