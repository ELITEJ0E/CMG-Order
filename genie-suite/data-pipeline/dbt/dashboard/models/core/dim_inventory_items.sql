{{
    config(
        unique_key='inventory_item_key',
        incremental_strategy='merge'
    )
}}

select
    items.inventory_item_key,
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
    items.cost_per_recipe_uom,
    items.source_category_id,
    items.source_subcategory_id,
    items.allow_wastage,
    current_timestamp as updated_at
from {{ ref('int_inventory_items_canonical') }} as items
{% if is_incremental() %}
where items.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = items.data_source_id
)
{% endif %}
