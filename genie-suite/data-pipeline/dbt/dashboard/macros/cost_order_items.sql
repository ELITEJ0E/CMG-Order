{#
  Order lines with their ideal food cost and product, in fct_order_items'
  columns, for fct_order_items (closed days) and fct_speed_order_items (open
  days). Expects a CTE named items with int_order_items_canonical's columns;
  emits the remaining CTEs and the final select.
#}
{% macro cost_order_items() %}
hh_sources as (
    select distinct data_source_id
    from {{ ref('stg_eios_hh_order_items') }}
),

active_recipes as (
    select
        recipes.data_source_id,
        recipes.recipe_key,
        recipes.recipe_code
    from {{ ref('dim_recipes') }} as recipes
    where upper(trim(coalesce(recipes.recipe_status, ''))) = 'A'
),

order_item_recipes as (
    select
        items.order_item_key,
        case
            when count(recipes.recipe_key) = 1
            then max(recipes.recipe_key)
        end as recipe_key
    from items
    left join active_recipes as recipes
        on recipes.data_source_id = items.data_source_id
        and recipes.recipe_code = items.source_product_code
    where not {{ is_hh_eios_data_source('items.data_source_id') }}
    group by items.order_item_key
),

hh_item_unit_costs as (
    select
        items.order_item_key,
        book.ideal_unit_cost
    from items
    inner join hh_sources
        on hh_sources.data_source_id = items.data_source_id
    inner join {{ ref('seed_eios_hh_item_unit_costs') }} as book
        on book.item_code = items.source_product_code
        and items.business_date >= book.effective_from
        and (
            book.effective_to is null
            or items.business_date < book.effective_to
        )
),

ideal_food_costs as (
    select
        items.order_item_key,
        case
            when hh_sources.data_source_id is not null then null
            else recipes.recipe_key
        end as recipe_key,
        case
            when hh_costs.ideal_unit_cost is not null then hh_costs.ideal_unit_cost
            when hh_sources.data_source_id is not null then null
            when recipes.recipe_key is null then null
            when bom.recipe_key is not null then bom.ideal_unit_cost
            else 0
        end as ideal_unit_cost,
        case
            when hh_costs.ideal_unit_cost is not null
                then hh_costs.ideal_unit_cost * items.quantity
            when hh_sources.data_source_id is not null then null
            when recipes.recipe_key is null then null
            when bom.recipe_key is not null then bom.ideal_unit_cost * items.quantity
            else 0
        end as ideal_food_cost,
        case
            when hh_costs.ideal_unit_cost is not null then true
            when hh_sources.data_source_id is not null then false
            when recipes.recipe_key is null then false
            when bom.recipe_key is not null then bom.ideal_cost_complete
            else true
        end as ideal_cost_complete
    from items
    left join hh_sources
        on hh_sources.data_source_id = items.data_source_id
    left join order_item_recipes as recipes
        on recipes.order_item_key = items.order_item_key
    left join {{ ref('int_recipe_ideal_unit_costs') }} as bom
        on bom.recipe_key = recipes.recipe_key
    left join hh_item_unit_costs as hh_costs
        on hh_costs.order_item_key = items.order_item_key
),

{# PRODUCT_CODE can map to multiple PRODUCT_IDs — take latest UPD_DATE. #}
products_by_code as (
    select
        products.data_source_id,
        products.source_product_code,
        products.product_key,
        products.product_name
    from (
        select
            products.data_source_id,
            products.source_product_code,
            products.product_key,
            products.product_name,
            row_number() over (
                partition by
                    products.data_source_id,
                    products.source_product_code
                order by products.source_updated_at desc nulls last
            ) as code_rank
        from {{ ref('dim_products') }} as products
    ) as products
    where products.code_rank = 1
)

select
    items.order_item_key,
    items.order_key,
    {{ dbt_utils.generate_surrogate_key([
        'items.data_source_id',
        'items.source_outlet_id'
    ]) }} as outlet_key,
    products.product_key,
    ideal_food_costs.recipe_key,
    items.tenant_id,
    items.data_source_id,
    items.ingested_at,
    items.source_order_item_id,
    items.source_order_id,
    items.source_outlet_id,
    items.business_date,
    items.source_line_seq,
    items.source_line_sub_seq,
    items.line_rank,
    items.source_product_code,
    items.source_item_status,
    products.product_name,
    items.category_name,
    cast(null as jsonb) as metadata,
    items.quantity,
    items.unit_price,
    items.gross_amount,
    items.discount_amount,
    items.line_total_amount,
    ideal_food_costs.ideal_unit_cost,
    ideal_food_costs.ideal_food_cost,
    ideal_food_costs.ideal_cost_complete,
    case
        when ideal_food_costs.ideal_food_cost is null then null
        else items.gross_amount - ideal_food_costs.ideal_food_cost
    end as gross_profit,
    items.item_status,
    items.ordered_at,
    current_timestamp as updated_at
from items
left join ideal_food_costs
    on ideal_food_costs.order_item_key = items.order_item_key
left join products_by_code as products
    on products.data_source_id = items.data_source_id
    and products.source_product_code = items.source_product_code
{% endmacro %}
