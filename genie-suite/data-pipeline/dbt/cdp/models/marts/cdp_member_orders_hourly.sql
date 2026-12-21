{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- Members' orders per Tenant, business date, outlet and hour up to the as-of date (CDP hi-fi Ordering Habits' When
-- Members Order, HITL 3 group A, A4). The hour is the order's completion's, in `business_timezone`; the weekday is the
-- business date's, so an order after midnight that belongs to the day before stays on that day. Orders are Visits
-- (`int_cdp_visits`).
select
    tenant_id,
    business_date,
    outlet_id,
    extract(hour from completed_at at time zone '{{ shared.business_timezone() }}')::smallint as hour,
    count(*)::integer as member_orders
from {{ ref('int_cdp_visits') }}
group by tenant_id, business_date, outlet_id, hour
