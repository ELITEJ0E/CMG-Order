{#
  Source to target, per Demo Tenant and business date: its raw genie orders
  (raw_%_genie.orders, one row per order) against the serving views the
  Dashboard's headline figures read (the Sales KPIs' Orders and Net Sales:
  apps/dashboard/app/Services/Sales/SalesKpis.php), batch up to the watermark
  and speed after it. Orders are the completed ones (total_orders) plus the
  voided ones (cancel_refund_orders: genie has no other status); net sales are
  the completed orders' gross less their discounts, from whole sen, so exact.

  Every day raw holds, as the marts keep every loaded day. It runs inside the
  batch build's run, so no Sync lands raw rows between the speed refresh and
  it (one run per warehouse at a time). A row per Tenant and date that differs.
#}
with raw_orders as (
    select
        tenant_id,
        business_date,
        payload ->> 'voided_at' is null as is_completed,
        cast(payload -> 'totals' ->> 'gross' as numeric) as gross,
        coalesce(cast(payload -> 'totals' ->> 'promotion_discount' as numeric), 0)
            + coalesce(cast(payload -> 'totals' ->> 'voucher_discount' as numeric), 0) as discount
    from {{ ref('stg_genie_raw_orders') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
),

raw as (
    select
        tenant_id,
        business_date,
        count(*) as orders,
        count(*) filter (where is_completed) as completed_orders,
        round((coalesce(sum(gross) filter (where is_completed), 0)
            - coalesce(sum(discount) filter (where is_completed), 0)) / 100, 2) as net_sales
    from raw_orders
    group by tenant_id, business_date
),

sales as (
    select tenant_id, business_date, sum(total_orders) as completed_orders, sum(net_sales) as net_sales
    from {{ ref('mart_serving_daily_sales_by_outlet') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
    group by tenant_id, business_date
),

voided as (
    select tenant_id, business_date, sum(cancel_refund_orders) as voided_orders
    from {{ ref('mart_serving_daily_order_cancellations_by_outlet') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
    group by tenant_id, business_date
),

marts as (
    select
        tenant_id,
        business_date,
        coalesce(sales.completed_orders, 0) + coalesce(voided.voided_orders, 0) as orders,
        coalesce(sales.completed_orders, 0) as completed_orders,
        coalesce(sales.net_sales, 0) as net_sales
    from sales
    full outer join voided using (tenant_id, business_date)
),

compared as (
    select
        tenant_id,
        business_date,
        coalesce(raw.orders, 0) as raw_orders,
        coalesce(raw.completed_orders, 0) as raw_completed_orders,
        coalesce(raw.net_sales, 0) as raw_net_sales,
        coalesce(marts.orders, 0) as mart_orders,
        coalesce(marts.completed_orders, 0) as mart_completed_orders,
        coalesce(marts.net_sales, 0) as mart_net_sales
    from raw
    full outer join marts using (tenant_id, business_date)
)

select
    tenant_id,
    business_date,
    raw_orders,
    raw_completed_orders,
    raw_net_sales,
    mart_orders,
    mart_completed_orders,
    mart_net_sales,
    format(
        'on %s, raw has %s orders (%s completed, net sales %s), the marts %s (%s completed, net sales %s)',
        business_date, raw_orders, raw_completed_orders, raw_net_sales,
        mart_orders, mart_completed_orders, mart_net_sales
    ) as problem
from compared
where raw_orders is distinct from mart_orders
    or raw_completed_orders is distinct from mart_completed_orders
    or raw_net_sales is distinct from mart_net_sales
order by tenant_id, business_date
