{{
    config(
        materialized='view'
    )
}}

{#
  Default combo slot items resolved to sellable component products.
  HH/eios_hh only — one row per combo × default slot item. Timeless
  menu-structure snapshot read by ProductDetailQuery for combo components
  (combo SKUs) and featured combos / "Included in" (component SKUs).
#}

with combos as (
    select
        tenant_id,
        data_source_id,
        combo_id,
        product_id as combo_product_id,
        product_name as combo_name,
        bundle_price
    from {{ ref('dim_menu_combos') }}
),

slots as (
    select *
    from {{ ref('stg_eios_hh_combo_slots') }}
    where is_active
),

slot_items as (
    select *
    from {{ ref('stg_eios_hh_combo_slot_items') }}
    where is_active
        and is_default
),

products as (
    select
        tenant_id,
        data_source_id,
        source_product_id,
        source_product_code as product_id,
        product_name
    from {{ ref('dim_products') }}
),

tier_one_prices as (
    select distinct on (product_id)
        product_id,
        price as unit_price
    from {{ ref('dim_product_list_prices') }}
    where row_kind = 'tier'
    order by
        product_id,
        sort_order asc
)

select
    combos.tenant_id,
    combos.data_source_id,
    combos.combo_product_id,
    combos.combo_name,
    combos.combo_id,
    combos.bundle_price,
    slots.slot_id,
    slots.slot_name,
    slots.sort_order as slot_sort,
    products.product_id as component_product_id,
    products.product_name as component_name,
    greatest(slots.min_qty, 1) as qty,
    tier_one_prices.unit_price,
    current_timestamp as refreshed_at
from combos
inner join slots
    on slots.data_source_id = combos.data_source_id
    and slots.combo_id = combos.combo_id
inner join slot_items
    on slot_items.data_source_id = slots.data_source_id
    and slot_items.slot_id = slots.slot_id
inner join products
    on products.data_source_id = slot_items.data_source_id
    and products.source_product_id = cast(slot_items.item_id as text)
left join tier_one_prices
    on tier_one_prices.product_id = products.product_id
