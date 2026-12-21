{{
    config(
        unique_key='region_key',
        incremental_strategy='merge'
    )
}}

select
    regions.region_key,
    regions.tenant_id,
    regions.data_source_id,
    regions.ingested_at,
    regions.source_region_id,
    regions.region_name,
    regions.region_name_alt,
    regions.region_code,
    regions.source_country_id,
    current_timestamp as updated_at
from {{ ref('int_regions_canonical') }} as regions
{% if is_incremental() %}
where regions.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = regions.data_source_id
)
{% endif %}
