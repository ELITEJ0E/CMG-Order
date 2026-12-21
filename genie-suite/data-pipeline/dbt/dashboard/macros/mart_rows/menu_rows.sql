{#
  Menu lines sold: order lines of completed orders, without discount, voucher
  and bookkeeping lines. items: an order-lines input (batch_order_items or
  speed_order_items); orders: the orders relation those lines belong to.
#}
{% macro sold_menu_lines(items, orders) %}
from ({{ items }}) as items
inner join {{ orders }} as orders
    on orders.order_key = items.order_key
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = items.outlet_key
left join {{ ref('dim_products') }} as products
    on products.product_key = items.product_key
where coalesce(upper(trim(products.source_product_type)), '')
        not in ('DISCOUNT', 'VOUCHER', 'OTHERS')
    and coalesce(upper(trim(
        coalesce(products.source_product_category, items.category_name)
    )), '')
        not in ('SUBTOTAL', 'ALACARTEITEM', 'VOUCHER', 'OTHERS', 'GIFT')
    and {{ is_complete_order('orders.order_status') }}
{% endmacro %}

{% macro menu_line_measures() %}
    sum(items.quantity) as quantity,
    sum(items.gross_amount) as gross_amount,
    sum(items.ideal_food_cost) as ideal_food_cost,
    sum(items.gross_profit) as gross_profit,
    sum(items.gross_profit) / nullif(sum(items.gross_amount), 0) as gross_margin_pct,
    bool_and(coalesce(items.ideal_cost_complete, false)) as ideal_cost_complete
{%- endmacro %}

{#
  Menu performance by product: mart_{daily,hourly,monthly}_menu_performance_by_outlet
  and their serving views (macros/layers.sql).
#}
{% macro menu_rows(items, orders, grain, refreshed_at='current_timestamp') %}
select
    {{ period_columns('items', grain, month_from='business_date') }},
    items.tenant_id,
    items.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    items.source_product_code as product_id,
    coalesce(products.source_product_name, items.product_name) as product_name,
    coalesce(products.source_product_category, items.category_name) as category_name,
    products.item_class,
    {{ menu_line_measures() }},
    {{ refreshed_at }} as refreshed_at
    {{- built_through_column('items', grain) }}
{{ sold_menu_lines(items, orders) }}
group by
    {{ period_group_by('items', grain, month_from='business_date') }},
    items.tenant_id,
    items.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    items.source_product_code,
    coalesce(products.source_product_name, items.product_name),
    coalesce(products.source_product_category, items.category_name),
    products.item_class
{% endmacro %}

{#
  Menu performance by sub-category: mart_{daily,hourly,monthly}_menu_subcategory and
  their serving views. subcategory = dim_products.source_product_subcategory.
  MK/eios: ORT_PRODUCT.PRODUCT_SUB.
  HH/eios_hh: mst_category child name when mst_item.category_id has parent_id
  (stg_eios_hh_products). Null/blank subcategories bucket as 'Uncategorized'.
#}
{% macro menu_subcategory_rows(items, orders, grain, refreshed_at='current_timestamp') %}
select
    {{ period_columns('items', grain, month_from='business_date') }},
    items.tenant_id,
    items.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    coalesce(nullif(trim(products.source_product_subcategory), ''), 'Uncategorized') as subcategory,
    {{ menu_line_measures() }},
    {{ refreshed_at }} as refreshed_at
    {{- built_through_column('items', grain) }}
{{ sold_menu_lines(items, orders) }}
group by
    {{ period_group_by('items', grain, month_from='business_date') }},
    items.tenant_id,
    items.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    coalesce(nullif(trim(products.source_product_subcategory), ''), 'Uncategorized')
{% endmacro %}
