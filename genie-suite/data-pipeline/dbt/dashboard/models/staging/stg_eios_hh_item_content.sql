select
    tenant_id,
    data_source_id,
    ingested_at,
    content_id,
    item_id,
    language_id,
    display_name,
    pos_short_name,
    kds_display_text,
    short_description,
    long_description,
    marketing_text
from {{ source('eios_hh_source', 'mst_item_content') }}
