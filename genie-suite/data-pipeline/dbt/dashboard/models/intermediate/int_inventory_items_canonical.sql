with inventory_items as (
    select
        {{ dbt_utils.generate_surrogate_key([
            'items.data_source_id',
            'items.source_inventory_id'
        ]) }} as inventory_item_key,
        items.tenant_id,
        items.data_source_id,
        items.ingested_at,
        items.source_inventory_id,
        items.inventory_name,
        items.inventory_code,
        items.sku_number,
        items.jde_ref_number,
        items.inventory_status,
        items.unit_price,
        items.source_category_id,
        items.source_subcategory_id,
        items.allow_wastage
    from {{ ref('stg_eios_inventory_items') }} as items
)

select
    inventory_items.inventory_item_key,
    inventory_items.tenant_id,
    inventory_items.data_source_id,
    inventory_items.ingested_at,
    inventory_items.source_inventory_id,
    inventory_items.inventory_name,
    inventory_items.inventory_code,
    inventory_items.sku_number,
    inventory_items.jde_ref_number,
    inventory_items.inventory_status,
    inventory_items.unit_price,
    recipe_costs.cost_per_recipe_uom,
    inventory_items.source_category_id,
    inventory_items.source_subcategory_id,
    inventory_items.allow_wastage
from inventory_items
left join {{ ref('int_inventory_item_recipe_costs') }} as recipe_costs
    on recipe_costs.inventory_item_key = inventory_items.inventory_item_key
