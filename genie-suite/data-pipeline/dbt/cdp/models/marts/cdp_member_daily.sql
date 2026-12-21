{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
    {'columns': ['tenant_id', 'member_id']},
]) }}

-- Visits, amount collected (less refunds) and Gross Sales per Tenant, Member, business date, outlet, channel, order
-- type and Day Part (slice 12, D14), up to the as-of date. The CDP sums any window from it when a Segment is counted
-- (slice 8, D6); Member Contribution sums Gross Sales by tier (HITL 3 group A, A3); Discount Reliance counts the Visits a
-- Voucher paid for (A4).
select
    tenant_id,
    member_id,
    business_date,
    outlet_id,
    channel,
    order_type,
    {{ cdp_day_part('completed_at') }} as day_part,
    count(*)::integer as visits,
    sum(collected)::bigint as collected,
    sum(gross)::bigint as gross_sales,
    count(*) filter (where used_voucher)::integer as voucher_visits
from {{ ref('int_cdp_visits') }}
group by tenant_id, member_id, business_date, outlet_id, channel, order_type, day_part
