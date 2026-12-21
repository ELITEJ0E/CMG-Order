select
    tenant_id,
    data_source_id,
    ingested_at,
    group_id,
    group_code,
    selection_type,
    min_selection,
    max_selection,
    is_required,
    is_active,
    created_at,
    updated_at
from {{ source('eios_hh_source', 'mst_modifier_group') }}
