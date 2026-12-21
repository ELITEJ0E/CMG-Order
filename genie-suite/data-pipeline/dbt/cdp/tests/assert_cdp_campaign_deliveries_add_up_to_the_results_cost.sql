-- Each send's Deliveries add up to its messaging cost in Campaign Results (CDP K3): the two marts never disagree.
with delivered as (
    select tenant_id, broadcast_id, sum(cost) as cost
    from {{ ref('cdp_campaign_deliveries') }}
    group by tenant_id, broadcast_id
)

select results.tenant_id, results.broadcast_id, results.messaging_cost, delivered.cost
from {{ ref('cdp_campaign_results') }} as results
left join delivered
    on delivered.tenant_id = results.tenant_id and delivered.broadcast_id = results.broadcast_id
where results.broadcast_id is not null
    and round(results.messaging_cost, 4) <> round(coalesce(delivered.cost, 0), 4)
