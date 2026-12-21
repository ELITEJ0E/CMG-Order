select
    tenant_id,
    data_source_id,
    ingested_at,
    group_item_id,
    group_id,
    modifier_id,
    is_active,
    sort_order
from {{ source('eios_hh_source', 'mst_modifier_group_item') }}
