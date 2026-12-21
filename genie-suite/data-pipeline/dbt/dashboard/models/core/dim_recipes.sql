{{
    config(
        unique_key='recipe_key',
        incremental_strategy='merge'
    )
}}

select
    recipes.recipe_key,
    recipes.product_key,
    recipes.tenant_id,
    recipes.data_source_id,
    recipes.ingested_at,
    recipes.source_recipe_id,
    recipes.recipe_type,
    recipes.recipe_code,
    recipes.recipe_description,
    recipes.source_product_type,
    recipes.source_product_code,
    recipes.source_product_size_code,
    recipes.source_product_variant_code,
    recipes.recipe_status,
    recipes.topping_code,
    current_timestamp as updated_at
from {{ ref('int_recipes_canonical') }} as recipes
{% if is_incremental() %}
where recipes.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = recipes.data_source_id
)
{% endif %}
