select
    tenant_id,
    data_source_id,
    ingested_at,
    modifier_id,
    group_id,
    source_item_id,
    modifier_code,
    is_default,
    cast(flat_upcharge as numeric) as flat_upcharge,
    upcharge_mode,
    is_active,
    sort_order
from {{ source('eios_hh_source', 'mst_modifier_item') }}
