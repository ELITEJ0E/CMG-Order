select
    tenant_id,
    data_source_id,
    ingested_at,
    language_id,
    language_name,
    native_name,
    flag_emoji,
    is_default,
    is_active,
    sort_order,
    created_at,
    updated_at
from {{ source('eios_hh_source', 'mst_language') }}
