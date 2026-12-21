{{ config(indexes=[{'columns': ['tenant_id', 'business_date']}]) }}

-- Orders a day per Tenant, outlet, channel and order type up to the as-of date (CDP hi-fi Member Trends' Acquisition
-- Funnel, Member Contribution): every POS Order not voided, with a Member or not, and of them the Members' orders, as
-- `int_cdp_visits` counts a Visit (an anonymised Member's order is a Member's still, ADR-043). Gross Sales is the
-- items' prices before discounts, refunds not taken off (ADR-039), for all of them and for the Members' orders.
with orders as (
    select
        orders.tenant_id,
        orders.business_date,
        orders.outlet_id,
        orders.channel,
        orders.order_type,
        orders.gross,
        visits.pos_order_id is not null as is_member
    from {{ ref('stg_cdp__pos_orders') }} as orders
    left join {{ ref('int_cdp_visits') }} as visits
        on visits.tenant_id = orders.tenant_id
        and visits.pos_order_id = orders.pos_order_id
    where orders.voided_at is null
        and orders.business_date <= {{ shared.cdp_as_of_date() }}
)

select
    tenant_id::bigint as tenant_id,
    business_date::date as business_date,
    outlet_id::text as outlet_id,
    channel::text as channel,
    order_type::text as order_type,
    count(*)::integer as orders,
    (count(*) filter (where is_member))::integer as member_orders,
    coalesce(sum(gross), 0)::bigint as gross_sales,
    coalesce(sum(gross) filter (where is_member), 0)::bigint as member_gross_sales
from orders
group by tenant_id, business_date, outlet_id, channel, order_type
