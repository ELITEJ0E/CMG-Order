{{
    config(
        unique_key=['tenant_id', 'month'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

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

monthly_activity as (
    select
        mr.tenant_id,
        mr.month,
        count(distinct mr.member_key) filter (where mr.is_returning) as returning_members,
        count(distinct mr.member_key) as active_members
    from {{ ref('int_member_monthly_returning') }} as mr
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = mr.tenant_id
        and affected_periods.month = mr.month
    {% endif %}
    group by
        mr.tenant_id,
        mr.month
),

returning_gaps as (
    select
        visit_returns.tenant_id,
        date_trunc('month', visit_returns.visit_date)::date as month,
        visit_returns.gap_days::double precision as gap_days
    from {{ ref('int_member_visit_returns') }} as visit_returns
    where visit_returns.is_returning
),

return_cycle_percentiles as (
    select
        tenant_id,
        month,
        percentile_cont(0.25) within group (order by gap_days) as return_cycle_p25,
        percentile_cont(0.75) within group (order by gap_days) as return_cycle_p75
    from returning_gaps
    group by
        tenant_id,
        month
),

member_first_visits as (
    select
        tenant_id,
        member_key,
        min(visit_date) as first_visit_date
    from {{ ref('int_member_visits') }}
    group by
        tenant_id,
        member_key
),

new_members_by_month as (
    select
        tenant_id,
        date_trunc('month', first_visit_date)::date as month,
        count(*) as new_members
    from member_first_visits
    group by
        tenant_id,
        date_trunc('month', first_visit_date)
),

tenant_bounds as (
    select
        tenant_id,
        date_trunc('month', min(visit_date))::date as min_month,
        date_trunc('month', max(visit_date))::date as max_month
    from {{ ref('int_member_visits') }}
    group by tenant_id
),

month_spine as (
    select
        tenant_bounds.tenant_id,
        generate_series(
            tenant_bounds.min_month,
            tenant_bounds.max_month,
            interval '1 month'
        )::date as month
    from tenant_bounds
),

cumulative_members as (
    select
        month_spine.tenant_id,
        month_spine.month,
        sum(coalesce(new_members_by_month.new_members, 0)) over (
            partition by month_spine.tenant_id
            order by month_spine.month
            rows between unbounded preceding and current row
        ) as total_members
    from month_spine
    left join new_members_by_month
        on new_members_by_month.tenant_id = month_spine.tenant_id
        and new_members_by_month.month = month_spine.month
)

select
    cumulative_members.tenant_id,
    cumulative_members.month,
    coalesce(monthly_activity.returning_members, 0) as returning_members,
    coalesce(monthly_activity.active_members, 0) as active_members,
    cumulative_members.total_members,
    coalesce(monthly_activity.returning_members, 0)::numeric
        / nullif(cumulative_members.total_members, 0)
        * 100 as active_percent,
    coalesce(return_cycle_percentiles.return_cycle_p25, 0) as return_cycle_p25,
    coalesce(return_cycle_percentiles.return_cycle_p75, 0) as return_cycle_p75,
    current_timestamp as refreshed_at
from cumulative_members
left join monthly_activity
    on monthly_activity.tenant_id = cumulative_members.tenant_id
    and monthly_activity.month = cumulative_members.month
left join return_cycle_percentiles
    on return_cycle_percentiles.tenant_id = cumulative_members.tenant_id
    and return_cycle_percentiles.month = cumulative_members.month
{% if is_incremental() %}
where exists (
    select 1
    from affected_periods
    where affected_periods.tenant_id = cumulative_members.tenant_id
        and affected_periods.month = cumulative_members.month
)
{% endif %}
