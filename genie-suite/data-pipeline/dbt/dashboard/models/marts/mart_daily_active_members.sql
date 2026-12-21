{{
    config(
        unique_key=['tenant_id', 'business_date'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

with
{% if is_incremental() %}
newly_ingested as (
    select distinct
        tenant_id,
        visit_date
    from {{ ref('int_member_visits') }}
    where ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
),
{% endif %}

affected_periods as (
    select distinct
        visits.tenant_id,
        visits.visit_date as business_date
    from {{ ref('int_member_visits') }} as visits
    {% if is_incremental() %}
    inner join newly_ingested
        on newly_ingested.tenant_id = visits.tenant_id
        and visits.visit_date >= newly_ingested.visit_date
    {% endif %}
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

daily_returns as (
    select
        visit_returns.tenant_id,
        visit_returns.visit_date as business_date,
        count(distinct visit_returns.member_key) filter (where visit_returns.is_returning) as returning_members
    from {{ ref('int_member_visit_returns') }} as visit_returns
    inner join affected_periods
        on affected_periods.tenant_id = visit_returns.tenant_id
        and affected_periods.business_date = visit_returns.visit_date
    group by
        visit_returns.tenant_id,
        visit_returns.visit_date
),

trailing_active as (
    select
        affected_periods.tenant_id,
        affected_periods.business_date,
        count(distinct visits.member_key) as active_members
    from affected_periods
    inner join {{ ref('int_member_visits') }} as visits
        on visits.tenant_id = affected_periods.tenant_id
        and visits.visit_date > affected_periods.business_date - 90
        and visits.visit_date <= affected_periods.business_date
    group by
        affected_periods.tenant_id,
        affected_periods.business_date
),

total_members_by_date as (
    select
        affected_periods.tenant_id,
        affected_periods.business_date,
        (
            select count(*)
            from member_first_visits as first_visits
            where first_visits.tenant_id = affected_periods.tenant_id
                and first_visits.first_visit_date <= affected_periods.business_date
        ) as total_members
    from affected_periods
)

select
    affected_periods.tenant_id,
    affected_periods.business_date,
    coalesce(daily_returns.returning_members, 0) as returning_members,
    coalesce(trailing_active.active_members, 0) as active_members,
    coalesce(total_members_by_date.total_members, 0) as total_members,
    current_timestamp as refreshed_at
from affected_periods
left join daily_returns
    on daily_returns.tenant_id = affected_periods.tenant_id
    and daily_returns.business_date = affected_periods.business_date
left join trailing_active
    on trailing_active.tenant_id = affected_periods.tenant_id
    and trailing_active.business_date = affected_periods.business_date
inner join total_members_by_date
    on total_members_by_date.tenant_id = affected_periods.tenant_id
    and total_members_by_date.business_date = affected_periods.business_date
