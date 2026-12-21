{{
    config(
        unique_key='outlet_key',
        incremental_strategy='merge'
    )
}}

{#
  Laravel (the outlet map, and the AI data API's Mask Tokens) reads
  dim_outlet_geo with this table. +mart_* only walks parents, so this ref() pulls the
  view onto that graph. Coordinates stay on dim_outlet_geo — do not join
  them here (separate contract).
#}
-- depends_on: {{ ref('dim_outlet_geo') }}

select
    outlets.outlet_key,
    outlets.tenant_id,
    outlets.data_source_id,
    outlets.ingested_at,
    outlets.source_outlet_id,
    outlets.outlet_name,
    outlets.display_name,
    outlets.override_region,
    outlets.outlet_code,
    outlets.outlet_address,
    outlets.outlet_city,
    outlets.outlet_state,
    outlets.outlet_zip,
    outlets.outlet_country,
    outlets.outlet_phone,
    outlets.outlet_email,
    outlets.timezone,
    outlets.source_region_id,
    outlets.region_name,
    outlets.region_code,
    outlets.outlet_status,
    outlets.start_operation_date,
    outlets.stop_operation_date,
    current_timestamp as updated_at
from {{ ref('int_outlets_canonical') }} as outlets
{% if is_incremental() %}
where outlets.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = outlets.data_source_id
)
{% endif %}
