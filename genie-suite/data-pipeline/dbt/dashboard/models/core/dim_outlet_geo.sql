{{
    config(
        materialized='view'
    )
}}

{#
  Resolved outlet coordinates. Step 1 only has the postcode-centroid floor;
  a geocoder tier will slot into the coalesce chain later without changing
  consumers. Built as a view so a future override table shows up immediately.
#}
select
    loc.outlet_key,
    loc.tenant_id,
    loc.data_source_id,
    loc.source_outlet_id,
    loc.latitude,
    loc.longitude,
    case
        when loc.latitude is not null then 'postcode_centroid'
        else null
    end as geo_source,
    case
        when loc.latitude is not null then 'postcode'
        else null
    end as geo_precision,
    loc.postcode_normalized,
    loc.postcode_place_name,
    loc.postcode_state_code as state_code,
    loc.postcode_state_name as state_name,
    loc.map_pane,
    loc.outlet_status,
    current_timestamp as updated_at
from {{ ref('int_outlet_location_normalized') }} as loc
