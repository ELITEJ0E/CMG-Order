-- Source to target, per Demo Tenant and business date up to the as-of date: its raw POS Orders (raw_cdp.pos_orders,
-- the latest order_version of each, as stg_cdp__pos_orders keeps), not voided, against cdp_orders_daily, which Member
-- Trends reads (apps/cdp/app/Warehouse/LifecycleHistory.php): orders and Gross Sales in sen (the CDP has no net sales
-- mart). Read from raw, not staging, so a staging bug shows. A row per Tenant and date that differs.
with latest as (
    select
        tenant_id::bigint as tenant_id,
        business_date::date as business_date,
        gross::bigint as gross,
        voided_at,
        row_number() over (
            partition by tenant_id, pos_order_id
            order by order_version desc, updated_at desc, id desc
        ) as version_rank
    from {{ source('cdp', 'pos_orders') }}
    where tenant_id::bigint >= {{ shared.first_demo_tenant_id() }}
),

raw as (
    select tenant_id, business_date, count(*) as orders, coalesce(sum(gross), 0) as gross_sales
    from latest
    where version_rank = 1
        and voided_at is null
        and business_date <= {{ shared.cdp_as_of_date() }}
    group by tenant_id, business_date
),

mart as (
    select tenant_id, business_date, sum(orders) as orders, sum(gross_sales) as gross_sales
    from {{ ref('cdp_orders_daily') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
    group by tenant_id, business_date
),

compared as (
    select
        tenant_id,
        business_date,
        coalesce(raw.orders, 0) as raw_orders,
        coalesce(raw.gross_sales, 0) as raw_gross_sales,
        coalesce(mart.orders, 0) as mart_orders,
        coalesce(mart.gross_sales, 0) as mart_gross_sales
    from raw
    full outer join mart using (tenant_id, business_date)
)

select
    tenant_id,
    business_date,
    raw_orders,
    raw_gross_sales,
    mart_orders,
    mart_gross_sales,
    format(
        'on %s, raw has %s orders not voided (gross %s sen), cdp_orders_daily %s (gross %s sen)',
        business_date, raw_orders, raw_gross_sales, mart_orders, mart_gross_sales
    ) as problem
from compared
where raw_orders is distinct from mart_orders
    or raw_gross_sales is distinct from mart_gross_sales
order by tenant_id, business_date
