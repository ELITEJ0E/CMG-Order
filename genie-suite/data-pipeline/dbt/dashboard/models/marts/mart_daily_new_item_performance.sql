{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{#
  "New" item definition: there is no genuine product-creation/launch-date field
  anywhere in this pipeline for either tenant source. dim_products and its
  sources (int_products_canonical.sql, stg_eios_products.sql,
  stg_eios_hh_products.sql) only carry source_updated_at / source_data_stamp —
  last-modified timestamps on the product master record, not a launch date. A
  price change made months after an item actually launched would bump
  source_updated_at and falsely look "new" if used here.

  Instead we use first_sale_date = MIN(business_date) per product across all
  of fct_order_items — the date a product's sales history actually begins.
  This is a legitimate, computable proxy (a product's real sales debut), but
  it is explicitly NOT an authoritative launch/creation date and must not be
  conflated with one: an item soft-launched or 86'd-then-relisted would get a
  first_sale_date reflecting order activity, not any master-data event.

  "New" window: a product is included for a given business_date while that
  date falls within 90 days (inclusive) of its first_sale_date. 90 days
  (~1 quarter) is a judgement call — there's no existing convention in this
  codebase for it — chosen as long enough to cover a typical new-item
  trial/ramp-up period without keeping items in the "new" bucket indefinitely.
  Revisit if the business wants a different window.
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
        business_date
    from {{ ref('fct_order_items') }}
    {% if is_incremental() %}
    where {{ fct_order_items_changed_since(this) }}
    {% endif %}
)

select
    items.business_date,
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
    and affected_periods.business_date = items.business_date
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
    items.business_date,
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
