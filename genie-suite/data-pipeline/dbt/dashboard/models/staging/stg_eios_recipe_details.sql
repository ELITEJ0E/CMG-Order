select
    tenant_id,
    data_source_id,
    ingested_at,
    "MasterRecipeDetailID" as source_recipe_detail_id,
    "MasterRecipeID" as source_recipe_id,
    "RecipeRefType" as recipe_ref_type,
    "RecipeItemID" as source_recipe_item_id,
    cast("RecipeValue" as numeric) as recipe_value,
    "ReplacementRecipeItemID" as source_replacement_item_id,
    "ChannelsValidity" as channels_validity,
    "Status" as component_status,
    cast("RecipeExtraValue" as numeric) as recipe_extra_value,
    "MasterRecipeDetailStoreNotValidFor" as source_store_not_valid_for_id,
    "MasterRecipeDetailStoreValidFor" as source_store_valid_for_id,
    "ApplicableSetting" as applicable_setting,
    "StoreTierID" as store_tier_id
from {{ source('eios_source', 'MasterRecipeDetail') }}
