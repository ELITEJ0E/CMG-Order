{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'business_date', 'outlet_id', 'channel', 'tier', 'member_key'], 'unique': True},
]) }}

-- Each Member's orders each day, by outlet, channel and the tier they held on the day, with their net sales and the
-- points they earned and redeemed (step 18, HITL 29): Unique Members, App Users (Mini Program orders), Reward
-- Redeemers, Reward Cost and the tiers' sales, by outlet and by tier. Points come from the order points ledger, which
-- links each entry to its order (synthetic for Hungry House, fct_hh_order_loyalty_points); MK's points report has no
-- order and is left out, so its points are 0. A Member with no tier on the day has an empty tier.
with ledger as (
    select
        order_key,
        sum(coalesce(points_collected, 0)) as points_earned,
        sum(coalesce(points_redeemed, 0)) as points_redeemed
    from {{ ref('fct_hh_order_loyalty_points') }}
    group by order_key
)

select
    orders.tenant_id::bigint as tenant_id,
    orders.business_date::date as business_date,
    orders.outlet_id::text as outlet_id,
    max(orders.outlet_name)::text as outlet_name,
    orders.channel::text as channel,
    max(orders.channel_display)::text as channel_display,
    coalesce(tiers.tier, '')::text as tier,
    orders.member_key::text as member_key,
    count(*)::integer as orders,
    round(sum(orders.net_sales)::numeric, 2) as net_sales,
    coalesce(sum(ledger.points_earned), 0)::bigint as points_earned,
    coalesce(sum(ledger.points_redeemed), 0)::bigint as points_redeemed,
    current_timestamp as refreshed_at
from {{ ref('int_member_orders') }} as orders
left join ledger
    on ledger.order_key = orders.order_key
left join {{ ref('int_hh_synthetic_member_tier_history') }} as tiers
    on tiers.tenant_id = orders.tenant_id
    and tiers.member_key = orders.member_key
    and tiers.valid_from <= orders.business_date
    and (tiers.valid_to is null or tiers.valid_to > orders.business_date)
group by orders.tenant_id, orders.business_date, orders.outlet_id, orders.channel, coalesce(tiers.tier, ''), orders.member_key
