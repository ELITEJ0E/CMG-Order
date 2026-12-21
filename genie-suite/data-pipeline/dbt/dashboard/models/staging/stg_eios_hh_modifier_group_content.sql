select
    tenant_id,
    data_source_id,
    ingested_at,
    content_id,
    group_id,
    language_id,
    group_name
from {{ source('eios_hh_source', 'mst_modifier_group_content') }}
