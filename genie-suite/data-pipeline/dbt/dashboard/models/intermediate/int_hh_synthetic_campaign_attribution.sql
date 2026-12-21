{#
  Demo overlay: assign a named campaign from seed_eios_hh_promo_campaigns to HH
  orders that already have txn_order.promo_discount > 0. Deterministic pick via
  hashtext(source_order_id || campaign_code). Retire when POS carries order-level
  promo FK or redemption facts. See HH_EIOS_SEED_SUBSTITUTES.md.
#}
with hh_orders as (
    select
        orders.data_source_id,
        orders.business_date,
        orders.source_outlet_id,
        orders.source_order_id,
        orders.promo_discount,
        {{ map_eios_hh_value('orders.source_channel', 'channel') }} as channel,
        {{ eios_order_type_group(map_eios_hh_value('orders.source_order_type', 'order_type')) }} as order_type,
        coalesce(orders.submitted_at, orders.business_date::timestamp + coalesce(orders.order_time::time, time '00:00:00')) as ordered_at
    from {{ ref('stg_eios_hh_orders') }} as orders
    where coalesce(orders.promo_discount, 0) > 0
),

eligible_matches as (
    select
        orders.data_source_id,
        orders.business_date,
        orders.source_outlet_id,
        orders.source_order_id,
        orders.promo_discount,
        campaigns.campaign_code,
        campaigns.campaign_name,
        row_number() over (
            partition by
                orders.data_source_id,
                orders.business_date,
                orders.source_outlet_id,
                orders.source_order_id
            order by abs(hashtext(orders.source_order_id || campaigns.campaign_code))
        ) as match_rank
    from hh_orders as orders
    inner join {{ ref('seed_eios_hh_promo_campaigns') }} as campaigns
        on campaigns.is_monetary
        and orders.business_date between campaigns.start_date and campaigns.end_date
        and position(
            '|' || orders.channel || '|'
            in '|' || campaigns.eligible_channels || '|'
        ) > 0
        and position(
            '|' || orders.order_type || '|'
            in '|' || campaigns.eligible_order_types || '|'
        ) > 0
        and (
            campaigns.days_of_week is null
            or campaigns.days_of_week = ''
            or position(
                '|' || trim(lower(to_char(orders.business_date, 'Dy'))) || '|'
                in '|' || campaigns.days_of_week || '|'
            ) > 0
        )
        and (
            campaigns.start_time is null
            or orders.ordered_at::time >= campaigns.start_time
        )
        and (
            campaigns.end_time is null
            or orders.ordered_at::time < campaigns.end_time
        )
)

select
    data_source_id,
    business_date,
    source_outlet_id,
    source_order_id,
    promo_discount,
    campaign_code,
    campaign_name
from eligible_matches
where match_rank = 1
