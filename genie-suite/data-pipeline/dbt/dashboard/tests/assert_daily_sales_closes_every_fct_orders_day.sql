{#
  Every closed day in fct_orders reached mart_daily_sales_by_outlet with the
  same totals. The mart rebuilds the days whose orders were ingested after its
  last refresh; a day that closed without its orders being ingested again
  (an ingest that failed after a daytime build) would be left out. A failure
  here fails the nightly build, so the watermark stays and the speed layer
  keeps showing that day.
#}
with facts as (
    select
        tenant_id,
        business_date,
        count(*) as total_orders,
        coalesce(sum(gross_amount), 0) as gross_sales
    from {{ ref('fct_orders') }}
    where {{ is_complete_order('order_status') }}
    group by tenant_id, business_date
),

mart as (
    select
        tenant_id,
        business_date,
        sum(total_orders) as total_orders,
        coalesce(sum(gross_sales), 0) as gross_sales
    from {{ ref('mart_daily_sales_by_outlet') }}
    group by tenant_id, business_date
)

select
    coalesce(facts.tenant_id, mart.tenant_id) as tenant_id,
    coalesce(facts.business_date, mart.business_date) as business_date,
    facts.total_orders as fct_orders,
    mart.total_orders as mart_orders,
    facts.gross_sales as fct_gross_sales,
    mart.gross_sales as mart_gross_sales
from facts
full outer join mart
    on mart.tenant_id = facts.tenant_id
    and mart.business_date = facts.business_date
where facts.total_orders is distinct from mart.total_orders
    or abs(coalesce(facts.gross_sales, 0) - coalesce(mart.gross_sales, 0)) > 0.005
