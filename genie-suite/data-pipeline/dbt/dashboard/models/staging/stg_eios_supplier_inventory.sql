select
    tenant_id,
    data_source_id,
    ingested_at,
    "SupplierInventoryID" as source_supplier_inventory_id,
    "MasterInventoryID" as source_inventory_id,
    "Status" as supplier_inventory_status,
    cast("CostPerRecipeUOM" as numeric) as cost_per_recipe_uom
from {{ source('eios_source', 'SupplierInventory') }}
