{{
    config(
        materialized='view'
    )
}}

{#
  Modifier options assigned to each sellable product. HH/eios_hh only.
  Timeless menu-structure snapshot; product_id is source_product_code.
#}

with products as (
    select
        tenant_id,
        data_source_id,
        source_product_id,
        source_product_code as product_id
    from {{ ref('dim_products') }}
),

item_groups as (
    select *
    from {{ ref('stg_eios_hh_item_modifier_groups') }}
    where is_active
),

groups as (
    select *
    from {{ ref('stg_eios_hh_modifier_groups') }}
    where is_active
),

group_names as (
    select
        data_source_id,
        group_id,
        group_name
    from {{ ref('stg_eios_hh_modifier_group_content') }}
    where language_id = 'en'
),

group_items as (
    select *
    from {{ ref('stg_eios_hh_modifier_group_items') }}
    where is_active
),

modifiers as (
    select *
    from {{ ref('stg_eios_hh_modifier_items') }}
    where is_active
),

modifier_names as (
    select
        data_source_id,
        modifier_id,
        modifier_name
    from {{ ref('stg_eios_hh_modifier_item_content') }}
    where language_id = 'en'
)

select
    products.tenant_id,
    products.data_source_id,
    products.product_id,
    groups.group_id,
    coalesce(group_names.group_name, groups.group_code) as group_name,
    item_groups.sort_order as group_sort,
    modifiers.modifier_id,
    coalesce(modifier_names.modifier_name, modifiers.modifier_code) as modifier_name,
    coalesce(modifiers.flat_upcharge, 0) as flat_upcharge,
    modifiers.is_default,
    group_items.sort_order as modifier_sort,
    current_timestamp as refreshed_at
from item_groups
inner join products
    on products.data_source_id = item_groups.data_source_id
    and products.source_product_id = cast(item_groups.item_id as text)
inner join groups
    on groups.data_source_id = item_groups.data_source_id
    and groups.group_id = item_groups.group_id
left join group_names
    on group_names.data_source_id = groups.data_source_id
    and group_names.group_id = groups.group_id
inner join group_items
    on group_items.data_source_id = groups.data_source_id
    and group_items.group_id = groups.group_id
inner join modifiers
    on modifiers.data_source_id = group_items.data_source_id
    and modifiers.modifier_id = group_items.modifier_id
left join modifier_names
    on modifier_names.data_source_id = modifiers.data_source_id
    and modifier_names.modifier_id = modifiers.modifier_id
