-- A Campaign's Members who Ordered After are never more than the orders credited to it (CDP K3; ADR-045): each has
-- at least one.
with members as (
    select tenant_id, campaign_id, count(*) filter (where ordered_after) as ordered_after
    from {{ ref('cdp_campaign_members') }}
    where campaign_id is not null
    group by tenant_id, campaign_id
),

orders as (
    select tenant_id, campaign_id, count(*) as orders
    from {{ ref('cdp_campaign_orders') }}
    where campaign_id is not null
    group by tenant_id, campaign_id
)

select members.tenant_id, members.campaign_id, members.ordered_after, orders.orders
from members
left join orders
    on orders.tenant_id = members.tenant_id and orders.campaign_id = members.campaign_id
where members.ordered_after > coalesce(orders.orders, 0)
