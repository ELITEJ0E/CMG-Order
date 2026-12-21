{{
    config(
        materialized='table'
    )
}}

with monthly as (
    select
        visit_returns.tenant_id,
        visit_returns.member_key,
        date_trunc('month', visit_returns.visit_date)::date as month,
        min(visit_returns.visit_date) as first_visit_this_month,
        bool_or(visit_returns.is_returning) as is_returning
    from {{ ref('int_member_visit_returns') }} as visit_returns
    group by
        visit_returns.tenant_id,
        visit_returns.member_key,
        date_trunc('month', visit_returns.visit_date)
),

first_visits as (
    select
        tenant_id,
        member_key,
        min(visit_date) as first_visit_date
    from {{ ref('int_member_visit_returns') }}
    group by
        tenant_id,
        member_key
)

select
    monthly.tenant_id,
    monthly.member_key,
    monthly.month,
    first_visits.first_visit_date,
    monthly.first_visit_this_month,
    coalesce(monthly.is_returning, false) as is_returning,
    true as is_active
from monthly
inner join first_visits
    on first_visits.tenant_id = monthly.tenant_id
    and first_visits.member_key = monthly.member_key
