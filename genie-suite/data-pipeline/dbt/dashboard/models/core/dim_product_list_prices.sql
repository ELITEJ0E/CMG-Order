{{
    config(
        materialized='view'
    )
}}

{#
  Published list prices per product across store tiers and delivery channels.
  HH/eios_hh only. Collapses item_variant_price to one row per (product,
  tier) for in-store/null-channel prices and one delivery row per product
  when an aggregator/delivery channel price exists. Labels come from
  mst_price_tier (sort_order + tier_label), not hardcoded hifi names.
#}

with products as (
    select
        tenant_id,
        data_source_id,
        source_product_id,
        source_product_code as product_id
    from {{ ref('dim_products') }}
),

active_prices as (
    select
        products.tenant_id,
        products.data_source_id,
        products.product_id,
        prices.tier_id,
        prices.channel_id,
        prices.store_id,
        prices.variant_id,
        prices.service_type_id,
        prices.effective_from,
        cast(prices.price as numeric) as price,
        tiers.tier_name,
        tiers.tier_label,
        tiers.sort_order as tier_sort_order,
        channels.channel_name,
        channels.channel_type,
        case
            when prices.channel_id is null then false
            when lower(coalesce(channels.channel_type, '')) like '%delivery%'
                or lower(coalesce(channels.channel_name, '')) in (
                    'grabfood',
                    'foodpanda',
                    'shopeefood',
                    'beep',
                    'delivery'
                )
                then true
            else false
        end as is_delivery_channel
    from {{ ref('stg_eios_hh_item_variant_prices') }} as prices
    inner join products
        on products.data_source_id = prices.data_source_id
        and products.source_product_id = cast(prices.item_id as text)
    inner join {{ ref('stg_eios_hh_price_tiers') }} as tiers
        on tiers.tier_id = prices.tier_id
        and tiers.data_source_id = prices.data_source_id
    left join {{ ref('stg_eios_hh_channels') }} as channels
        on channels.channel_id = prices.channel_id
        and channels.data_source_id = prices.data_source_id
    where prices.is_active
        and tiers.is_active
        and prices.price is not null
        and prices.price > 0
        and (prices.effective_from is null or prices.effective_from::date <= current_date)
        and (prices.effective_until is null or prices.effective_until::date >= current_date)
),

store_tier_prices as (
    select distinct on (product_id, tier_id)
        tenant_id,
        data_source_id,
        product_id,
        'tier' as row_kind,
        tier_id,
        concat(
            'Tier ',
            tier_sort_order::text,
            ' · ',
            coalesce(tier_label, tier_name, 'Standard')
        ) as label,
        price,
        tier_sort_order as sort_order
    from active_prices
    where not is_delivery_channel
    order by
        product_id,
        tier_id,
        store_id nulls first,
        channel_id nulls first,
        service_type_id nulls first,
        variant_id nulls first,
        effective_from desc nulls last
),

delivery_prices as (
    select distinct on (product_id)
        tenant_id,
        data_source_id,
        product_id,
        'delivery' as row_kind,
        cast(null as text) as tier_id,
        'Delivery Menu' as label,
        price,
        999 as sort_order
    from active_prices
    where is_delivery_channel
    order by
        product_id,
        store_id nulls first,
        tier_sort_order asc,
        effective_from desc nulls last
)

select
    tenant_id,
    data_source_id,
    product_id,
    row_kind,
    tier_id,
    label,
    price,
    sort_order,
    current_timestamp as refreshed_at
from store_tier_prices

union all

select
    tenant_id,
    data_source_id,
    product_id,
    row_kind,
    tier_id,
    label,
    price,
    sort_order,
    current_timestamp as refreshed_at
from delivery_prices
