{{
    config(
        materialized='table'
    )
}}

with visit_gaps as (
    select
        tenant_id,
        member_key,
        visit_date,
        lag(visit_date) over (
            partition by tenant_id, member_key
            order by visit_date
        ) as prev_visit_date
    from {{ ref('int_member_visits') }}
)

select
    visit_gaps.tenant_id,
    visit_gaps.member_key,
    visit_gaps.visit_date,
    visit_gaps.prev_visit_date,
    (visit_gaps.visit_date - visit_gaps.prev_visit_date)::integer as gap_days,
    visit_gaps.prev_visit_date is not null
        and (visit_gaps.visit_date - visit_gaps.prev_visit_date) <= 30 as is_returning
from visit_gaps
