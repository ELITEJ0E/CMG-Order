select
    {{ dbt_utils.generate_surrogate_key([
        'regions.data_source_id',
        'regions.source_region_id'
    ]) }} as region_key,
    regions.tenant_id,
    regions.data_source_id,
    regions.ingested_at,
    regions.source_region_id,
    regions.region_name,
    regions.region_name_alt,
    regions.region_code,
    regions.source_country_id
from {{ ref('stg_eios_regions') }} as regions
