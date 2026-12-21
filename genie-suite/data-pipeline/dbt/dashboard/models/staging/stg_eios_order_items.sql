select
    tenant_id,
    data_source_id,
    ingested_at,
    "ODT_ORDERID" as source_order_id,
    "ODT_STORE_ID" as source_outlet_id,
    cast("ODT_DATE" as date) as business_date,
    "ODT_SEQ" as source_line_seq,
    "ODT_SEQ_SUB" as source_line_sub_seq,
    "ODT_ITEMID" as source_product_code,
    "ODT_ITEM_ID_STATUS" as source_item_status,
    "ODT_MENU_GRP" as category_name,
    cast("ODT_QTY" as numeric) as quantity,
    cast("ODT_PRICE" as numeric) as unit_price,
    cast("ODT_TOTAL" as numeric) as gross_amount,
    cast("ODT_TOTAL" as numeric) as line_total_amount,
    "DATA_STAMP" as data_stamp
from {{ source('eios_source', 'ort_odt_orderdtl') }}
where "DATA_STAMP" = 'ADD'
