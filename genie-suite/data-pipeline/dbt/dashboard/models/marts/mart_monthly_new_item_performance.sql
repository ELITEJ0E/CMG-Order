{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

{#
  Same first_sale_date proxy and 90-day "new" window as
  mart_daily_new_item_performance.sql — see that model's header comment for
  the full reasoning (no genuine launch-date field exists in this pipeline;
  first_sale_date = MIN(business_date) per product across fct_order_items is
  a legitimate but explicitly-not-authoritative proxy).
#}
with first_sales as (
    select
        tenant_id,
        product_key,
        min(business_date) as first_sale_date
    from {{ ref('fct_order_items') }}
    group by tenant_id, product_key
),

affected_periods as (
    select distinct
        tenant_id,
        date_trunc('month', business_date) as month
    from {{ ref('fct_order_items') }}
    {% if is_incremental() %}
    where {{ fct_order_items_changed_since(this) }}
    {% endif %}
)

select
    date_trunc('month', items.business_date) as month,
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
    first_sales.first_sale_date,
    sum(items.quantity) as quantity,
    sum(items.gross_amount) as gross_amount,
    sum(items.ideal_food_cost) as ideal_food_cost,
    sum(items.gross_profit) as gross_profit,
    sum(items.gross_profit) / nullif(sum(items.gross_amount), 0) as gross_margin_pct,
    bool_and(coalesce(items.ideal_cost_complete, false)) as ideal_cost_complete,
    current_timestamp as refreshed_at
from {{ ref('fct_order_items') }} as items
inner join {{ ref('fct_orders') }} as orders
    on orders.order_key = items.order_key
inner join first_sales
    on first_sales.tenant_id = items.tenant_id
    and first_sales.product_key = items.product_key
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = items.outlet_key
left join {{ ref('dim_products') }} as products
    on products.product_key = items.product_key
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = items.tenant_id
    and affected_periods.month = date_trunc('month', items.business_date)
{% endif %}
where coalesce(upper(trim(products.source_product_type)), '')
        not in ('DISCOUNT', 'VOUCHER', 'OTHERS')
    and coalesce(upper(trim(
        coalesce(products.source_product_category, items.category_name)
    )), '')
        not in ('SUBTOTAL', 'ALACARTEITEM', 'VOUCHER', 'OTHERS', 'GIFT')
    and {{ is_complete_order('orders.order_status') }}
    and items.business_date <= first_sales.first_sale_date + interval '90 days'
group by
    date_trunc('month', items.business_date),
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
    first_sales.first_sale_date
