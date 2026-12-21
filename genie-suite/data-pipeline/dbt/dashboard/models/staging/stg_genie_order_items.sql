{{ config(materialized='ephemeral') }}

{#
  Genie POS order lines, one row per line of an order that was not voided (a
  void sold nothing; its value is on the order), in the line staging contract
  (stg_eios_hh_order_items) for order_items_canonical.

  - The line's identity is its position in the document's lines, which keep their
    order on every re-serve. The POS line_id is not kept.
  - Money: sen ÷ 100. The line's gross and its total are both its net, after its discount, as the EIOS sources' are.
  - The product code and the category name come from the item and its category;
    a line whose item or category is not landed (the Demo lands none) keeps the
    item_id as its code and a null category.
  - combo_id and voucher_discount of a Demo line are not read.
#}
with lines as (
    select
        raw.data_source_id,
        raw.pos_order_id,
        line.value,
        line.position
    from {{ ref('stg_genie_raw_orders') }} as raw
    cross join lateral jsonb_array_elements(raw.payload -> 'lines') with ordinality as line (value, position)
    where raw.payload ->> 'voided_at' is null
)

select
    raw.tenant_id,
    raw.data_source_id,
    raw.ingested_at,
    raw.pos_order_id as source_order_id,
    raw.payload ->> 'outlet_id' as source_outlet_id,
    raw.business_date,
    line.position as source_line_seq,
    cast(null as bigint) as source_line_sub_seq,
    coalesce(items.payload ->> 'code', line.value ->> 'item_id') as source_product_code,
    'ACTIVE' as source_item_status,
    categories.category_name,
    cast(line.value ->> 'qty' as numeric) as quantity,
    {{ genie_ringgit("line.value ->> 'unit_price'") }} as unit_price,
    {{ genie_ringgit("line.value ->> 'net'") }} as gross_amount,
    {{ genie_ringgit("line.value ->> 'net'") }} as line_total_amount,
    cast(null as text) as data_stamp
from lines as line
inner join {{ ref('stg_genie_raw_orders') }} as raw
    on raw.data_source_id = line.data_source_id
    and raw.pos_order_id = line.pos_order_id
left join {{ ref('stg_genie_raw_items') }} as items
    on items.data_source_id = raw.data_source_id
    and items.item_id = line.value ->> 'item_id'
left join {{ ref('stg_genie_categories') }} as categories
    on categories.data_source_id = raw.data_source_id
    and categories.source_category_id = coalesce(items.payload ->> 'category_id', line.value ->> 'category_id')
where raw.payload ->> 'voided_at' is null
