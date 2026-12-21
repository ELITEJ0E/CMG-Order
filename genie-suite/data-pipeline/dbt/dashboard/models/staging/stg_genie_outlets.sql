{{ config(materialized='ephemeral') }}

{# Genie POS outlets in the outlet staging contract (stg_eios_hh_outlets), for int_outlets_canonical's union. #}
select
    raw.tenant_id,
    raw.data_source_id,
    raw.ingested_at,
    raw.outlet_id as source_outlet_id,
    raw.payload ->> 'name' as outlet_name,
    raw.payload ->> 'code' as outlet_code,
    raw.payload ->> 'address' as outlet_address,
    raw.payload ->> 'city' as outlet_city,
    raw.payload ->> 'state' as outlet_state,
    raw.payload ->> 'postcode' as outlet_zip,
    raw.payload ->> 'country' as outlet_country,
    raw.payload ->> 'phone' as outlet_phone,
    cast(null as text) as outlet_email,
    raw.payload ->> 'timezone' as timezone,
    cast(null as bigint) as source_region_id,
    case
        when raw.payload ->> 'closed_on' is null
            and coalesce(cast(raw.payload ->> 'active' as boolean), true)
            then 'ACTIVE' else 'INACTIVE' end as outlet_status,
    cast(raw.payload ->> 'opened_on' as date) as start_operation_date,
    cast(raw.payload ->> 'closed_on' as date) as stop_operation_date
from {{ ref('stg_genie_raw_outlets') }} as raw
