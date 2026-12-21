select
    tenant_id,
    data_source_id,
    ingested_at,
    setting_key,
    setting_value,
    updated_at
from {{ source('eios_hh_source', 'mst_menu_setting') }}
