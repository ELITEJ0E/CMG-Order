select
    tenant_id,
    data_source_id,
    ingested_at,
    category_id,
    category_code,
    parent_id,
    icon_key,
    display_seq,
    is_active,
    created_by,
    created_at,
    updated_at
from {{ source('eios_hh_source', 'mst_category') }}
