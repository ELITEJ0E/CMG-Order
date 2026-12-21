select
    tenant_id,
    data_source_id,
    ingested_at,
    "MasterRecipeID" as source_recipe_id,
    "MasterRecipeType" as recipe_type,
    "MasterRecipeCode" as recipe_code,
    "MasterRecipeDesc" as recipe_description,
    "ProductType" as source_product_type,
    "ProductCode" as source_product_code,
    "ProductSizeCode" as source_product_size_code,
    "ProductVariantCode" as source_product_variant_code,
    "Status" as recipe_status,
    "ToppingCode" as topping_code
from {{ source('eios_source', 'MasterRecipe') }}
