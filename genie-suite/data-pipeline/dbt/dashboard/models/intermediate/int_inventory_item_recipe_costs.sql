select
    {{ dbt_utils.generate_surrogate_key([
        'supplier_inventory.data_source_id',
        'supplier_inventory.source_inventory_id'
    ]) }} as inventory_item_key,
    max(supplier_inventory.cost_per_recipe_uom) as cost_per_recipe_uom
from {{ ref('stg_eios_supplier_inventory') }} as supplier_inventory
where upper(trim(coalesce(supplier_inventory.supplier_inventory_status, ''))) = 'A'
    and supplier_inventory.cost_per_recipe_uom is not null
group by 1
