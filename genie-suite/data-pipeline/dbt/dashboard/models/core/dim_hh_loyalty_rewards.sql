{{
    config(
        materialized='table'
    )
}}

{#
  HH Loyalty Rewards Catalogue — programme reward master (code, kind, cost
  basis) joined to menu selling price and Ideal Unit Cost for redemption
  economics. HH/eios_hh only; MK has no equivalent catalogue in this pipeline.

  face_value: seed face_value for vouchers; for item-backed rewards, active
  price-tier-1 list price from item_variant_price (via int_hh_item_tier1_prices)
  when the seed leaves face_value blank.

  reward_cost: face_value for vouchers; open-interval ideal_unit_cost from
  seed_eios_hh_item_unit_costs for item rewards; null for earn_boost (RWD-012).

  Redemption volumes / retention are out of scope — see dashboard-missing-marts.
#}

with hh_scope as (
    select distinct
        tenant_id,
        data_source_id
    from {{ ref('stg_eios_hh_outlets') }}
),

catalogue as (
    select *
    from {{ ref('seed_eios_hh_loyalty_rewards') }}
),

tier1_prices as (
    select *
    from {{ ref('int_hh_item_tier1_prices') }}
),

open_unit_costs as (
    select distinct on (book.item_code)
        book.item_code,
        book.item_name,
        book.ideal_unit_cost
    from {{ ref('seed_eios_hh_item_unit_costs') }} as book
    where book.effective_to is null
    order by book.item_code asc, book.effective_from desc
)

select
    md5(concat(hh.tenant_id::text, '::', cat.reward_code)) as reward_key,
    hh.tenant_id,
    hh.data_source_id,
    cat.reward_code,
    cat.reward_name,
    cat.reward_type,
    cat.points_price,
    cat.terms,
    cat.eligible_tiers,
    cat.redemption_channels,
    cat.validity,
    cat.kind,
    cat.cost_basis,
    cat.cost_item_code,
    costs.item_name as cost_item_name,
    coalesce(
        cat.face_value,
        case
            when cat.cost_basis = 'item_unit_cost' then prices.list_price
        end
    ) as face_value,
    case
        when cat.cost_basis = 'face_value' then cat.face_value
        when cat.cost_basis = 'item_unit_cost' then costs.ideal_unit_cost
    end as reward_cost,
    current_timestamp as refreshed_at
from catalogue as cat
cross join hh_scope as hh
left join tier1_prices as prices
    on prices.item_code = cat.cost_item_code
left join open_unit_costs as costs
    on costs.item_code = cat.cost_item_code
