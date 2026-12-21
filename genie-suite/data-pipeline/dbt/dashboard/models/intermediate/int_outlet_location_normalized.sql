{#
  Normalise outlet location fields from the postcode seed.

  Postcodes are coerced to a five-digit string so EIOS values stored as
  integers ("40100") or padded strings join cleanly. Map pane is taken
  from the seed (derived from state), never hand-entered.
#}
select
    outlets.outlet_key,
    outlets.tenant_id,
    outlets.data_source_id,
    outlets.ingested_at,
    outlets.source_outlet_id,
    outlets.outlet_name,
    outlets.outlet_code,
    outlets.outlet_address,
    outlets.outlet_zip,
    outlets.outlet_status,
    outlets.region_name,
    outlets.region_code,
    case
        when nullif(
            regexp_replace(coalesce(outlets.outlet_zip::text, ''), '[^0-9]', '', 'g'),
            ''
        ) is null then null
        else lpad(
            regexp_replace(outlets.outlet_zip::text, '[^0-9]', '', 'g'),
            5,
            '0'
        )
    end as postcode_normalized,
    postcodes.place_name as postcode_place_name,
    postcodes.state_name as postcode_state_name,
    postcodes.state_code as postcode_state_code,
    postcodes.latitude,
    postcodes.longitude,
    postcodes.map_pane
from {{ ref('int_outlets_canonical') }} as outlets
left join {{ ref('seed_my_postcodes') }} as postcodes
    on postcodes.postcode = case
        when nullif(
            regexp_replace(coalesce(outlets.outlet_zip::text, ''), '[^0-9]', '', 'g'),
            ''
        ) is null then null
        else lpad(
            regexp_replace(outlets.outlet_zip::text, '[^0-9]', '', 'g'),
            5,
            '0'
        )
    end
