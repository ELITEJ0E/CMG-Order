{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- Each Member's order up to the as-of date, with the days since their order before it (CDP hi-fi Ordering Habits'
-- Median Visit Cadence, HITL 3 group A, A4): null on their first, 0 for a second order on the same day. Orders, not
-- days visited, as the prototype counts the gap (the user, 2026-11-25); a Member's Usual Gap still counts days
-- (`int_cdp_visit_days`).
select
    tenant_id,
    member_id,
    pos_order_id,
    business_date,
    (business_date - lag(business_date) over (
        partition by tenant_id, member_id order by business_date, completed_at, pos_order_id
    ))::integer as gap_days
from {{ ref('int_cdp_visits') }}
