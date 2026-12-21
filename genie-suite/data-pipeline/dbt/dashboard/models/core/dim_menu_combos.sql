{{
    config(
        materialized='view'
    )
}}

{#
  Combo definitions, resolved to the sellable product that represents each
  combo. HH/eios_hh only — combo_id/bundle/slot data has no MK/eios equivalent
  anywhere in this pipeline (checked stg_eios_products.sql / int_products_
  canonical.sql: neither carries a combo/bundle concept, and mk/eios
  dim_products.source_product_type has no 'COMBO' value — see
  docs/dashboard-missing-marts.md's Menu section for the full check).

  mst_combo_header.item_id is the mst_item row that represents the combo as
  a sellable product (e.g. combo_id=1 → item_id=47 → item_code='COM-001' →
  "Classic Burger Combo"), the same item that flows through
  fct_order_items.source_product_code when a customer buys it — so a combo's
  real sales performance is already sitting in mart_daily/monthly_menu_
  performance_by_outlet under that product_id. This view exists to flag
  *which* product_ids are combos, plus their menu-definition metadata
  (bundle_price, combo_type, is_active, slot_count); it deliberately does not
  duplicate the per-day/per-outlet quantity/gross_amount columns already
  live elsewhere — see MenuMetricsQuery::comboPerformance() for how the two
  are joined together at query time (Grain::Timeless dim, same pattern as
  dim_customers / dim_outlet_geo).

  Inner-joined to dim_products: every combo header in the sample data
  resolves cleanly (8/8 checked directly against raw_hh_eios.mst_item), so a
  combo that failed to resolve would signal a genuine data problem, not an
  expected gap — silently keeping it as a null-product_id row would break
  the product_id join in MenuMetricsQuery rather than surface that problem.
#}

with combos as (
    select
        tenant_id,
        data_source_id,
        combo_id,
        item_id,
        combo_code,
        combo_type,
        bundle_price,
        value_code,
        max_slots,
        is_active,
        created_at,
        updated_at
    from {{ ref('stg_eios_hh_combo_headers') }}
),

slot_counts as (
    select
        data_source_id,
        combo_id,
        count(distinct slot_id) as slot_count
    from {{ ref('stg_eios_hh_combo_slots') }}
    group by data_source_id, combo_id
),

products as (
    select
        product_key,
        data_source_id,
        source_product_id,
        source_product_code,
        product_name
    from {{ ref('dim_products') }}
)

select
    combos.tenant_id,
    combos.data_source_id,
    combos.combo_id,
    products.product_key,
    products.source_product_code as product_id,
    coalesce(products.product_name, combos.combo_code) as product_name,
    combos.combo_code,
    combos.combo_type,
    combos.bundle_price,
    combos.max_slots,
    coalesce(slot_counts.slot_count, 0) as slot_count,
    combos.is_active,
    combos.created_at,
    combos.updated_at,
    current_timestamp as refreshed_at
from combos
inner join products
    on products.data_source_id = combos.data_source_id
    and products.source_product_id = cast(combos.item_id as text)
left join slot_counts
    on slot_counts.data_source_id = combos.data_source_id
    and slot_counts.combo_id = combos.combo_id
