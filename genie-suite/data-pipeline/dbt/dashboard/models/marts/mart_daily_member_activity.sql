{{
    config(
        unique_key=['tenant_id', 'business_date'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Tenant-level daily member growth split: every member who transacted on a
-- business_date, bucketed by whether dim_members.joined_at falls on that same
-- day ("new") or earlier ("returning"). The two buckets are mutually exclusive
-- and exhaustive over int_member_visits, so total_active_members always equals
-- new_members + returning_members here — this mart does not attempt to carve
-- out a separate "reactivated" (long-dormant return) bucket; the panel derives
-- any visual gap between the line and the stacked columns in the frontend.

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

member_visits_enrolled as (
    select
        visits.tenant_id,
        visits.visit_date as business_date,
        visits.member_key,
        members.joined_at::date as joined_date
    from {{ ref('int_member_visits') }} as visits
    inner join {{ ref('dim_members') }} as members
        on members.tenant_id = visits.tenant_id
        and members.member_key = visits.member_key
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visits.tenant_id
        and affected_periods.business_date = visits.visit_date
    {% endif %}
),

daily_activity as (
    select
        tenant_id,
        business_date,
        count(distinct member_key) filter (where joined_date = business_date) as new_members,
        count(distinct member_key) filter (where joined_date < business_date) as returning_members,
        count(distinct member_key) as total_active_members
    from member_visits_enrolled
    group by
        tenant_id,
        business_date
)

select
    daily_activity.tenant_id,
    daily_activity.business_date,
    coalesce(daily_activity.new_members, 0) as new_members,
    coalesce(daily_activity.returning_members, 0) as returning_members,
    coalesce(daily_activity.total_active_members, 0) as total_active_members,
    current_timestamp as refreshed_at
from daily_activity
