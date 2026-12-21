select
    tenant_id,
    data_source_id,
    ingested_at,
    "PRODUCT_ID" as source_product_id,
    "PRODUCT_CODE" as source_product_code,
    "PRODUCT_TYPE" as source_product_type,
    "PRODUCT_SUB" as source_product_subcategory,
    "PRODUCT_NAME" as source_product_name,
    "PRODUCT_GROUP" as source_product_category,
    "PRODUCT_NAME" as product_name,
    "PRODUCT_GROUP" as category_name,
    "PRODUCT_DESC" as description,
    "PRODUCT_IMAGE" as image_url,
    "PRODUCT_VALIDITY" as product_status,
    "DATA_STAMP" as source_data_stamp,
    "UPD_DATE" as source_updated_at
from {{ source('eios_source', 'ORT_PRODUCT') }}
