with outlets as (
    select
        {{ dbt_utils.generate_surrogate_key([
            'outlets.data_source_id',
            'outlets.source_outlet_id'
        ]) }} as outlet_key,
        outlets.tenant_id,
        outlets.data_source_id,
        outlets.ingested_at,
        outlets.source_outlet_id,
        outlets.outlet_name,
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
        regions.region_name,
        regions.region_code,
        outlets.outlet_status,
        outlets.start_operation_date,
        outlets.stop_operation_date
    from (
        select * from {{ ref('stg_eios_outlets') }}
        union all
        select * from {{ ref('stg_eios_hh_outlets') }}
        union all
        select * from {{ ref('stg_genie_outlets') }}
    ) as outlets
    left join {{ ref('stg_eios_regions') }} as regions
        on regions.data_source_id = outlets.data_source_id
        and regions.source_region_id = outlets.source_region_id
),

with_aliases as (
    select
        outlets.*,
        aliases.display_name as curated_display_name,
        aliases.override_region,
        aliases.seed_region_name,
        aliases.seed_postcode,
        aliases.seed_start_operation_date
    from outlets
    left join {{ ref('int_outlet_display_aliases') }} as aliases
        on aliases.data_source_id = outlets.data_source_id
        and aliases.source_outlet_id = outlets.source_outlet_id
)

select
    with_aliases.outlet_key,
    with_aliases.tenant_id,
    with_aliases.data_source_id,
    with_aliases.ingested_at,
    with_aliases.source_outlet_id,
    with_aliases.outlet_name,
    coalesce(
        with_aliases.curated_display_name,
        with_aliases.outlet_name
    ) as display_name,
    with_aliases.override_region,
    with_aliases.outlet_code,
    with_aliases.outlet_address,
    with_aliases.outlet_city,
    with_aliases.outlet_state,
    coalesce(with_aliases.outlet_zip, with_aliases.seed_postcode) as outlet_zip,
    with_aliases.outlet_country,
    with_aliases.outlet_phone,
    with_aliases.outlet_email,
    with_aliases.timezone,
    with_aliases.source_region_id,
    coalesce(with_aliases.region_name, with_aliases.seed_region_name) as region_name,
    with_aliases.region_code,
    with_aliases.outlet_status,
    coalesce(
        with_aliases.start_operation_date,
        with_aliases.seed_start_operation_date
    ) as start_operation_date,
    with_aliases.stop_operation_date
from with_aliases
