-- Freshness: each Demo Tenant found in raw_cdp.pos_orders has orders in cdp_orders_daily on the as-of date the CDP
-- shows (cdp_refresh.as_of_date, the last Closed Day). A Demo whose files stopped (bin/demo-tenant up, each night on
-- staging) stays at its last day and fails here. A row per Demo Tenant behind.
with demo as (
    select tenant_id::bigint as tenant_id, max(business_date::date) as last_order_date
    from {{ source('cdp', 'pos_orders') }}
    where tenant_id::bigint >= {{ shared.first_demo_tenant_id() }}
    group by tenant_id::bigint
),

on_as_of_date as (
    select daily.tenant_id, sum(daily.orders) as orders
    from {{ ref('cdp_orders_daily') }} as daily
    inner join {{ ref('cdp_refresh') }} as refresh
        on daily.business_date = refresh.as_of_date
    where daily.tenant_id >= {{ shared.first_demo_tenant_id() }}
    group by daily.tenant_id
),

checked as (
    select
        demo.tenant_id,
        demo.last_order_date,
        refresh.as_of_date,
        coalesce(on_as_of_date.orders, 0) as as_of_orders
    from demo
    cross join {{ ref('cdp_refresh') }} as refresh
    left join on_as_of_date
        on on_as_of_date.tenant_id = demo.tenant_id
)

select
    tenant_id,
    last_order_date,
    as_of_date,
    as_of_orders,
    format(
        'its orders end %s; the CDP is as of %s, with %s of its orders that day',
        last_order_date, as_of_date, as_of_orders
    ) as problem
from checked
where as_of_orders = 0
order by tenant_id
