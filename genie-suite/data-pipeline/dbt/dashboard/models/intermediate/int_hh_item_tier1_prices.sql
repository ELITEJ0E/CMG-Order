{#
  Active price-tier-1 (mst_price_tier.sort_order = 1) list price per catalogue
  SKU. Face value for item-backed loyalty rewards when the seed leaves
  face_value blank (vouchers keep seed face_value).

  First downstream of item_variant_price (staging was unused until now).
  Restricted to seed_eios_hh_loyalty_rewards cost_item_code. When several
  channel/store/variant rows exist, prefer global (null) keys then the latest
  effective_from.
#}

select distinct on (products.source_product_code)
    products.source_product_code as item_code,
    prices.price as list_price
from {{ ref('stg_eios_hh_item_variant_prices') }} as prices
inner join {{ ref('stg_eios_hh_price_tiers') }} as tiers
    on tiers.tier_id = prices.tier_id
    and tiers.data_source_id = prices.data_source_id
inner join {{ ref('stg_eios_hh_products') }} as products
    on products.source_product_id = prices.item_id::text
    and products.data_source_id = prices.data_source_id
inner join (
    select distinct cost_item_code
    from {{ ref('seed_eios_hh_loyalty_rewards') }}
    where cost_item_code is not null
) as catalogue_skus
    on catalogue_skus.cost_item_code = products.source_product_code
where prices.is_active
    and tiers.is_active
    and tiers.sort_order = 1
    and prices.price is not null
    and prices.price > 0
    and (prices.effective_from is null or prices.effective_from::date <= current_date)
    and (prices.effective_until is null or prices.effective_until::date >= current_date)
order by
    products.source_product_code,
    prices.store_id nulls first,
    prices.channel_id nulls first,
    prices.service_type_id nulls first,
    prices.variant_id nulls first,
    prices.effective_from desc nulls last
