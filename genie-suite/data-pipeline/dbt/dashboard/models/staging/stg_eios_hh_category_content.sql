select
    tenant_id,
    data_source_id,
    ingested_at,
    content_id,
    category_id,
    language_id,
    category_name
from {{ source('eios_hh_source', 'mst_category_content') }}
