select
    tenant_id,
    data_source_id,
    ingested_at,
    content_id,
    modifier_id,
    language_id,
    modifier_name
from {{ source('eios_hh_source', 'mst_modifier_item_content') }}
