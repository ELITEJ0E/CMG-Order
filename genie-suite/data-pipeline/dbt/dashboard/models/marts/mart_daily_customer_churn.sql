{{
    config(
        materialized='incremental',
        unique_key=['tenant_id', 'business_date'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Churn / at-risk / reactivation snapshot for the Churn & reactivation panel
-- (Customers › Lifecycle). No churn/at-risk/reactivation definition exists
-- anywhere else in this pipeline — these are explicit, documented judgement
-- calls, anchored to this codebase's own existing "expected visit cycle"
-- convention (16-30 days — the live Active Members KPI tooltip in
-- resources/js/data/domain-pages.ts, search 'active-members'):
--   at_risk     = last visit was 31-60 days ago (past the expected cycle,
--                 not yet written off)
--   churned     = last visit was 60+ days ago
--   reactivated = a member whose PREVIOUS gap (int_member_visit_returns.
--                 gap_days — the gap since the visit before their most
--                 recent one) was > 30 days (i.e. they were at-risk or
--                 churned), where that return visit itself falls on THIS
--                 row's business_date.
--
-- This is a nightly snapshot, not an incrementally-filtered event log.
-- at_risk_members / churned_members / total_members are recomputed IN FULL
-- on every run, from every member's true most-recent visit as of
-- business_date = current_date (today): a member's status can silently age
-- from "active" to "at risk" to "churned" purely from time passing, with no
-- new visit to trigger a row, so — unlike mart_daily_active_members.sql,
-- which only needs to look at days that had a visit — there is no "affected
-- periods" subset to limit this to; every member must be re-evaluated every
-- run. unique_key on (tenant_id, business_date) makes same-day reruns
-- idempotent while still accumulating one real row of history per calendar
-- day the job runs in production.
--
-- reactivated_members is the one column that IS a same-day event count (an
-- occurrence on int_member_visit_returns) — safe to SUM across a date
-- range. at_risk_members / churned_members / total_members are point-in-time
-- counts, not events — read the LATEST row in a range for those, never sum
-- them (see MemberOverviewQuery::churn(), which does exactly this split).

with all_visits as (
    -- Full history, deliberately not incrementally filtered — every run's
    -- snapshot needs each member's TRUE most recent visit as of today, not
    -- just visits inside some prior incremental slice.
    select
        tenant_id,
        member_key,
        visit_date
    from {{ ref('int_member_visits') }}
),

latest_visit_per_member as (
    select
        tenant_id,
        member_key,
        max(visit_date) as last_visit_date
    from all_visits
    group by tenant_id, member_key
),

today_reactivations as (
    -- A member whose most recent visit ever landed today AND came after a
    -- >30 day gap since the visit before it.
    select
        visit_returns.tenant_id,
        count(distinct visit_returns.member_key) as reactivated_members
    from {{ ref('int_member_visit_returns') }} as visit_returns
    inner join latest_visit_per_member
        on latest_visit_per_member.tenant_id = visit_returns.tenant_id
        and latest_visit_per_member.member_key = visit_returns.member_key
        and latest_visit_per_member.last_visit_date = visit_returns.visit_date
    where visit_returns.visit_date = current_date
        and visit_returns.gap_days > 30
    group by visit_returns.tenant_id
),

status_counts as (
    select
        tenant_id,
        count(*) as total_members,
        count(*) filter (
            where current_date - last_visit_date between 31 and 60
        ) as at_risk_members,
        count(*) filter (
            where current_date - last_visit_date > 60
        ) as churned_members
    from latest_visit_per_member
    group by tenant_id
)

select
    status_counts.tenant_id,
    current_date as business_date,
    status_counts.at_risk_members,
    status_counts.churned_members,
    coalesce(today_reactivations.reactivated_members, 0) as reactivated_members,
    status_counts.total_members,
    current_timestamp as refreshed_at
from status_counts
left join today_reactivations
    on today_reactivations.tenant_id = status_counts.tenant_id
