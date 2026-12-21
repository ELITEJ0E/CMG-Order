with products_by_code as (
    {# PRODUCT_CODE can map to multiple PRODUCT_IDs — take latest UPD_DATE. #}
    select
        products.data_source_id,
        products.source_product_code,
        products.product_key
    from (
        select
            products.data_source_id,
            products.source_product_code,
            products.product_key,
            row_number() over (
                partition by
                    products.data_source_id,
                    products.source_product_code
                order by products.source_updated_at desc nulls last
            ) as code_rank
        from {{ ref('int_products_canonical') }} as products
    ) as products
    where products.code_rank = 1
)

select
    {{ dbt_utils.generate_surrogate_key([
        'recipes.data_source_id',
        'recipes.source_recipe_id'
    ]) }} as recipe_key,
    products.product_key,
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
    recipes.topping_code
from {{ ref('stg_eios_recipes') }} as recipes
left join products_by_code as products
    on products.data_source_id = recipes.data_source_id
    and products.source_product_code = recipes.source_product_code
