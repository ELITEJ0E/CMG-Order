select
    tenant_id,
    data_source_id,
    ingested_at,
    "StoreRegionID" as source_region_id,
    "StoreRegion" as region_name,
    "StoreRegion2" as region_name_alt,
    "RegionCode" as region_code,
    "StoreCountryID" as source_country_id
from {{ source('eios_source', 'MasterStoreRegion1') }}
