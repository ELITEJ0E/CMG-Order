select
    tenant_id,
    data_source_id,
    ingested_at,
    "MasterInventoryID" as source_inventory_id,
    "MasterInventoryName" as inventory_name,
    "MasterInventoryCode" as inventory_code,
    "SKUNumber" as sku_number,
    "JDERefNumber" as jde_ref_number,
    "Status" as inventory_status,
    cast("InventoryUnitPrice" as numeric) as unit_price,
    "MasterInventoryCategoryID" as source_category_id,
    "MasterInventorySubCategoryID" as source_subcategory_id,
    "AllowWastage" as allow_wastage
from {{ source('eios_source', 'MasterInventory') }}
