{{
    config(
        unique_key=['tenant_id', 'month'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

-- Monthly sibling of mart_daily_member_activity: every member who transacted
-- during a month, bucketed by whether they enrolled that same month ("new") or
-- earlier ("returning"). See mart_daily_member_activity.sql for the new/
-- returning/total_active_members contract this mirrors at monthly grain.

with affected_periods as (
    select distinct
        tenant_id,
        date_trunc('month', visit_date)::date as month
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
        date_trunc('month', visits.visit_date)::date as month,
        visits.member_key,
        date_trunc('month', members.joined_at)::date as joined_month
    from {{ ref('int_member_visits') }} as visits
    inner join {{ ref('dim_members') }} as members
        on members.tenant_id = visits.tenant_id
        and members.member_key = visits.member_key
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visits.tenant_id
        and affected_periods.month = date_trunc('month', visits.visit_date)::date
    {% endif %}
),

monthly_activity as (
    select
        tenant_id,
        month,
        count(distinct member_key) filter (where joined_month = month) as new_members,
        count(distinct member_key) filter (where joined_month < month) as returning_members,
        count(distinct member_key) as total_active_members
    from member_visits_enrolled
    group by
        tenant_id,
        month
)

select
    monthly_activity.tenant_id,
    monthly_activity.month,
    coalesce(monthly_activity.new_members, 0) as new_members,
    coalesce(monthly_activity.returning_members, 0) as returning_members,
    coalesce(monthly_activity.total_active_members, 0) as total_active_members,
    current_timestamp as refreshed_at
from monthly_activity
