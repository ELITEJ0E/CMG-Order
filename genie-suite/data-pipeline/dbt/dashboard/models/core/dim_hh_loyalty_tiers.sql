{{
    config(
        materialized='view'
    )
}}

{#
  HH loyalty membership-tier ladder from seed_eios_hh_loyalty_tiers.
  Join grain for the master is tier_name. Member assignment is reconstructed
  per order in int_hh_synthetic_member_tiers from trailing 12-month payable
  vs equivalent_annual_spend_rm (not qualification_points_12m). Point-earning
  rules read points_earn_per_rm from the as-of band. This is a programme
  master plus a synthetic assignment overlay, not POS tier-change history.
  HH tenants only.
#}

with hh_tenants as (
    select distinct tenant_id
    from {{ ref('stg_eios_hh_customers') }}
)

select
    hh_tenants.tenant_id,
    tiers.tier_name,
    tiers.tier_rank,
    tiers.qualification_points_12m,
    tiers.equivalent_annual_spend_rm,
    tiers.points_earn_per_rm,
    tiers.benefits,
    tiers.validity_months,
    tiers.enrolment_channels,
    current_timestamp as refreshed_at
from {{ ref('seed_eios_hh_loyalty_tiers') }} as tiers
cross join hh_tenants
