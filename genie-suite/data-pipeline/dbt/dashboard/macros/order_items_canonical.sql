{#
  Order lines from every POS source in one shape, with line_rank breaking ties
  between lines that share a sequence. int_order_items_canonical is all of
  them. after (a date expression): only business days after it, filtered on
  both sides of the order join, because Postgres carries only equalities
  across a join, and a filter on the lines alone would leave every order
  header scanned (fct_speed_order_items). line_rank partitions by business
  day, so the lines kept rank as they do in the full set.
#}
{% macro order_items_canonical(after=none) %}
with order_items as (
    select
        items.tenant_id,
        items.data_source_id,
        items.ingested_at,
        items.source_order_id,
        items.source_outlet_id,
        items.business_date,
        items.source_line_seq,
        items.source_line_sub_seq,
        items.source_product_code,
        items.source_item_status,
        items.category_name,
        items.quantity,
        items.unit_price,
        items.gross_amount,
        items.line_total_amount,
        orders.order_time,
        row_number() over (
            partition by
                items.data_source_id,
                items.business_date,
                items.source_outlet_id,
                items.source_order_id,
                items.source_line_seq,
                items.source_line_sub_seq
            order by
                items.ingested_at,
                items.source_product_code,
                items.quantity,
                items.unit_price
        ) as line_rank
    from (
        select * from {{ ref('stg_eios_order_items') }}
        union all
        select * from {{ ref('stg_eios_hh_order_items') }}
        union all
        select * from {{ ref('stg_genie_order_items') }}
    ) as items
    inner join (
        select
            data_source_id,
            business_date,
            source_outlet_id,
            source_order_id,
            order_time
        from {{ ref('stg_eios_orders') }}
        union all
        select
            data_source_id,
            business_date,
            source_outlet_id,
            source_order_id,
            order_time
        from {{ ref('stg_eios_hh_orders') }}
        union all
        select
            data_source_id,
            business_date,
            source_outlet_id,
            source_order_id,
            order_time
        from {{ ref('stg_genie_orders') }}
    ) as orders
        on orders.data_source_id = items.data_source_id
        and orders.business_date = items.business_date
        and orders.source_outlet_id = items.source_outlet_id
        and orders.source_order_id = items.source_order_id
    {%- if after is not none %}
    where items.business_date > {{ after }}
        and orders.business_date > {{ after }}
    {%- endif %}
)

select
    {{ dbt_utils.generate_surrogate_key([
        'items.data_source_id',
        'items.business_date',
        'items.source_outlet_id',
        'items.source_order_id',
        'items.source_line_seq',
        'items.source_line_sub_seq',
        'items.line_rank'
    ]) }} as order_item_key,
    {{ dbt_utils.generate_surrogate_key([
        'items.data_source_id',
        'items.business_date',
        'items.source_outlet_id',
        'items.source_order_id'
    ]) }} as order_key,
    items.tenant_id,
    items.data_source_id,
    items.ingested_at,
    concat(
        items.business_date, '|',
        items.source_outlet_id, '|',
        items.source_order_id, '|',
        items.source_line_seq, '|',
        items.source_line_sub_seq
    ) as source_order_item_id,
    items.source_order_id,
    items.source_outlet_id,
    items.business_date,
    items.source_line_seq,
    items.source_line_sub_seq,
    items.line_rank,
    items.source_product_code,
    items.source_item_status,
    items.category_name,
    items.quantity,
    items.unit_price,
    items.gross_amount,
    cast(null as numeric) as discount_amount,
    items.line_total_amount,
    'active' as item_status,
    items.business_date::timestamp + coalesce(items.order_time::time, time '00:00:00') as ordered_at
from order_items as items
{% endmacro %}
