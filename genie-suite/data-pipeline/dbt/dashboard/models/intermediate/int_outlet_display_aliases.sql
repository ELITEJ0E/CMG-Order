{#
  Resolve curated outlet display names, MK override_region, HH
  seed_region_name, and HH seed_postcode by joining name-keyed seeds
  to staging outlets. MK: seed_outlets → stg_eios_outlets. HH:
  seed_eios_hh_outlets → stg_eios_hh_outlets. Build-time input for
  int_outlets_canonical → dim_outlets only. Seeds have no tenant_id —
  names apply to every matching outlet in that source. HH seed rows also
  supply a legacy open date when mst_store has no start_operation_date.

  A Demo Tenant's genie outlet named as one of HH's stores (the Hungry House
  Demo) takes that store's region only: its files have the rest. Demo Tenants
  only, so a real genie Tenant's outlet never gets a region by a shared name.
  Another company's named stores would need their own (name, region) seed,
  unioned into that branch's.
#}
select
    btrim(seed.display_name) as display_name,
    nullif(btrim(seed.override_region), '') as override_region,
    cast(null as text) as seed_region_name,
    cast(null as text) as seed_postcode,
    cast(null as date) as seed_start_operation_date,
    outlets.source_outlet_id,
    outlets.data_source_id,
    outlets.outlet_name
from {{ ref('seed_outlets') }} as seed
inner join {{ ref('stg_eios_outlets') }} as outlets
    on upper(btrim(outlets.outlet_name)) = upper(btrim(seed.outlet_name))
where nullif(btrim(seed.display_name), '') is not null

union all

select
    btrim(seed.display_name) as display_name,
    cast(null as text) as override_region,
    nullif(btrim(seed.region_name), '') as seed_region_name,
    nullif(btrim(seed.postcode), '') as seed_postcode,
    date '2020-01-01' as seed_start_operation_date,
    outlets.source_outlet_id,
    outlets.data_source_id,
    outlets.outlet_name
from {{ ref('seed_eios_hh_outlets') }} as seed
inner join {{ ref('stg_eios_hh_outlets') }} as outlets
    on upper(btrim(outlets.outlet_name)) = upper(btrim(seed.outlet_name))
where nullif(btrim(seed.display_name), '') is not null

union all

select
    cast(null as text) as display_name,
    cast(null as text) as override_region,
    nullif(btrim(seed.region_name), '') as seed_region_name,
    cast(null as text) as seed_postcode,
    cast(null as date) as seed_start_operation_date,
    outlets.source_outlet_id,
    outlets.data_source_id,
    outlets.outlet_name
from {{ ref('seed_eios_hh_outlets') }} as seed
inner join {{ ref('stg_genie_outlets') }} as outlets
    on upper(btrim(outlets.outlet_name)) = upper(btrim(seed.outlet_name))
where outlets.tenant_id >= {{ shared.first_demo_tenant_id() }}
