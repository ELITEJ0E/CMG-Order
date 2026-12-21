{{
    config(
        unique_key='recipe_explosion_key',
        incremental_strategy='merge'
    )
}}

select
    {{ dbt_utils.generate_surrogate_key([
        'explosion.recipe_key',
        'explosion.inventory_item_key'
    ]) }} as recipe_explosion_key,
    explosion.recipe_key,
    explosion.inventory_item_key,
    explosion.exploded_recipe_value,
    explosion.is_incomplete,
    recipes.tenant_id,
    recipes.data_source_id,
    recipes.ingested_at,
    current_timestamp as updated_at
from {{ ref('int_recipe_explosion') }} as explosion
inner join {{ ref('dim_recipes') }} as recipes
    on recipes.recipe_key = explosion.recipe_key
