{#
  Freshness: each Demo Tenant found in raw has closed yesterday, with orders on
  it. Its files are written each night before the nightly (bin/demo-tenant up
  at 02:00 on staging), so a Demo whose files stopped stays at its last day
  and fails here. Yesterday, not today: at 03:00 the genie load takes only the
  orders completed by then (data-pipeline/genie/source.py), and the Demo opens
  later. A row per Demo Tenant behind.
#}
with demo as (
    select tenant_id, max(business_date) as last_order_date
    from {{ ref('stg_genie_raw_orders') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
    group by tenant_id
),

yesterday_orders as (
    select tenant_id, sum(total_orders) as orders
    from {{ ref('mart_serving_daily_sales_by_outlet') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
        and business_date = {{ shared.current_business_date() }} - 1
    group by tenant_id
),

checked as (
    select
        demo.tenant_id,
        demo.last_order_date,
        watermark.closed_through_date,
        {{ shared.current_business_date() }} - 1 as yesterday,
        coalesce(yesterday_orders.orders, 0) as yesterday_orders
    from demo
    left join {{ ref('batch_watermark') }} as watermark
        on watermark.tenant_id = demo.tenant_id
    left join yesterday_orders
        on yesterday_orders.tenant_id = demo.tenant_id
)

select
    tenant_id,
    last_order_date,
    closed_through_date,
    yesterday,
    yesterday_orders,
    format(
        'its orders end %s, closed through %s; yesterday, %s, has %s orders',
        last_order_date, coalesce(closed_through_date::text, 'no day'), yesterday, yesterday_orders
    ) as problem
from checked
where closed_through_date is null
    or closed_through_date < yesterday
    or yesterday_orders = 0
order by tenant_id
