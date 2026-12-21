{{
    config(
        unique_key=['tenant_id', 'business_date', 'member_key'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Per-member, per-visit-day persist of int_member_visit_returns (which already
-- computes gap_days / is_returning from int_member_visits' lag() window) — see
-- mart_daily_active_members.sql for the same affected_periods-via-int_member_visits
-- incremental shape, applied here at member grain instead of a tenant aggregate,
-- so the dashboard can bucket each member's period visit count into frequency
-- bands (visit-frequency panel) and average gap_days for the visit-cadence KPI
-- (MemberOverviewQuery::visitFrequency() / visitFrequencySummary()).

with affected_periods as (
    select distinct
        tenant_id,
        visit_date as business_date
    from {{ ref('int_member_visits') }}
    {% if is_incremental() %}
    where ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
    {% endif %}
),

daily_frequency as (
    select
        visit_returns.tenant_id,
        visit_returns.visit_date as business_date,
        visit_returns.member_key,
        visit_returns.gap_days,
        visit_returns.is_returning
    from {{ ref('int_member_visit_returns') }} as visit_returns
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visit_returns.tenant_id
        and affected_periods.business_date = visit_returns.visit_date
    {% endif %}
)

select
    daily_frequency.tenant_id,
    daily_frequency.business_date,
    daily_frequency.member_key,
    daily_frequency.gap_days,
    daily_frequency.is_returning,
    current_timestamp as refreshed_at
from daily_frequency
