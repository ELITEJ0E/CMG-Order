{#
  A Demo Tenant whose outlets take their regions by name
  (int_outlet_display_aliases) has one on every outlet: one without is a name
  the seed lacks, shown as "Unassigned" beside the others' regions. A Demo with
  no region on any outlet (Kopi Lane: its names are generated) passes. A row
  per outlet without a region.
#}
with outlets as (
    select
        tenant_id,
        source_outlet_id,
        outlet_name,
        region_name,
        count(region_name) over (partition by tenant_id) as outlets_with_region
    from {{ ref('dim_outlets') }}
    where tenant_id >= {{ shared.first_demo_tenant_id() }}
)

select
    tenant_id,
    source_outlet_id,
    outlet_name,
    format(
        'outlet %s has no region, though %s of its outlets have: no such name in seed_eios_hh_outlets',
        outlet_name, outlets_with_region
    ) as problem
from outlets
where region_name is null
    and outlets_with_region > 0
order by tenant_id, outlet_name
