-- A Campaign Broadcast's or Automation run's results are the sum of the orders credited to it (CDP slices 11, 10b).
select results.tenant_id, results.broadcast_id, results.automation_run_id
from {{ ref('cdp_campaign_results') }} as results
left join (
    select tenant_id, broadcast_id, automation_run_id, count(*) as orders, sum(sales) as sales,
        sum(voucher_discount) as voucher_discount
    from {{ ref('cdp_campaign_orders') }}
    group by tenant_id, broadcast_id, automation_run_id
) as orders
    on orders.tenant_id = results.tenant_id
    and orders.broadcast_id is not distinct from results.broadcast_id
    and orders.automation_run_id is not distinct from results.automation_run_id
where results.orders <> coalesce(orders.orders, 0)
    or results.sales <> coalesce(orders.sales, 0)
    or results.voucher_discount <> coalesce(orders.voucher_discount, 0)
