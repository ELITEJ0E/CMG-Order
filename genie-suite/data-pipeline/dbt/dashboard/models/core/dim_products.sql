{{
    config(
        unique_key='product_key',
        incremental_strategy='merge',
        on_schema_change='sync_all_columns'
    )
}}

{#
  recipe_key is a current master-data pointer (one active Recipe per
  source_product_code). Ideal Unit Cost lives on fct_order_items only —
  period-dependent (ADR-005 ingest snapshot for MK; ADR-015 as-of seed for HH).
#}
with products as (
    select src.*
    from {{ ref('int_products_canonical') }} as src
    {% if is_incremental() %}
    where src.ingested_at > (
        select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
        from {{ this }} as existing
        where existing.data_source_id = src.data_source_id
    )
    {% endif %}
),

active_recipes as (
    select
        recipes.data_source_id,
        recipes.recipe_key,
        recipes.recipe_code
    from {{ ref('dim_recipes') }} as recipes
    where upper(trim(coalesce(recipes.recipe_status, ''))) = 'A'
),

product_recipes as (
    select
        products.product_key,
        case
            when count(recipes.recipe_key) = 1
            then max(recipes.recipe_key)
        end as recipe_key
    from products
    left join active_recipes as recipes
        on recipes.data_source_id = products.data_source_id
        and recipes.recipe_code = products.source_product_code
    group by products.product_key
)

select
    products.product_key,
    products.tenant_id,
    products.data_source_id,
    products.ingested_at,
    products.source_product_id,
    products.source_product_code,
    products.source_product_type,
    products.source_product_subcategory,
    products.source_product_name,
    products.source_product_category,
    products.product_name,
    products.display_name,
    products.category_name,
    products.category_display_name,
    products.item_class,
    products.description,
    products.image_url,
    products.product_status,
    products.source_data_stamp,
    products.source_updated_at,
    product_recipes.recipe_key,
    current_timestamp as updated_at
from products
left join product_recipes
    on product_recipes.product_key = products.product_key
