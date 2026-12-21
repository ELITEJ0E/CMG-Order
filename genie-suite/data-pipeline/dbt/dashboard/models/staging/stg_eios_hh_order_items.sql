{#
  Unlike MK's ort_odt_orderdtl, txn_order_item has no store_id/business_date of
  its own (join to txn_order for those) and discount is a real column rather
  than negative-amount lines, so line-level discount is dropped here and
  pushed to the order grain via int_eios_hh_order_item_aggregates instead --
  gross_amount/line_total_amount both carry the post-discount line_total,
  matching MK's convention of not distinguishing the two at line level.

  HH category_name is the mst_category root (parent_id is null). Assigned
  child nodes (parent_id set) are Menu Sub-Category on dim_products, not here.
#}
select
    items.tenant_id,
    items.data_source_id,
    items.ingested_at,
    cast(items.order_id as text) as source_order_id,
    orders.store_id as source_outlet_id,
    coalesce(orders.submitted_at, orders.created_at)::date as business_date,
    items.line_no as source_line_seq,
    cast(null as bigint) as source_line_sub_seq,
    items.item_code as source_product_code,
    'ACTIVE' as source_item_status,
    coalesce(
        case
            when category.parent_id is null
                then nullif(trim(category_content.category_name), '')
            else nullif(trim(parent_content.category_name), '')
        end,
        category.category_code,
        item.item_type
    ) as category_name,
    items.quantity,
    items.unit_price,
    items.line_total as gross_amount,
    items.line_total as line_total_amount,
    cast(null as character varying) as data_stamp
from {{ source('eios_hh_source', 'txn_order_item') }} as items
inner join {{ source('eios_hh_source', 'txn_order') }} as orders
    on orders.order_id = items.order_id
    and orders.data_source_id = items.data_source_id
left join {{ source('eios_hh_source', 'mst_item') }} as item
    on item.item_id = items.item_id
    and item.data_source_id = items.data_source_id
left join {{ source('eios_hh_source', 'mst_category') }} as category
    on category.category_id = item.category_id
    and category.data_source_id = item.data_source_id
left join {{ source('eios_hh_source', 'mst_category_content') }} as category_content
    on category_content.category_id = category.category_id
    and category_content.data_source_id = category.data_source_id
    and category_content.language_id = 'en'
left join {{ source('eios_hh_source', 'mst_category') }} as parent
    on parent.category_id = category.parent_id
    and parent.data_source_id = category.data_source_id
left join {{ source('eios_hh_source', 'mst_category_content') }} as parent_content
    on parent_content.category_id = parent.category_id
    and parent_content.data_source_id = parent.data_source_id
    and parent_content.language_id = 'en'
where not items.is_voided
