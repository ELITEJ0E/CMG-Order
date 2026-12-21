select
    tenant_id,
    data_source_id,
    ingested_at,
    item_group_id,
    item_id,
    group_id,
    scope,
    sort_order,
    is_active
from {{ source('eios_hh_source', 'mst_item_modifier_group') }}
