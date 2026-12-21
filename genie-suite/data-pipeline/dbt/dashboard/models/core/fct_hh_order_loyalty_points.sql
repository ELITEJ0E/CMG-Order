{{
    config(
        materialized='table'
    )
}}

{#
  HH synthetic per-order loyalty points fact — one row per complete member
  order with earn and/or redeem. Powers mart_daily_loyalty_points for HH
  alongside MK's mp_api fct_loyalty_points. Retire when POS has a real ledger.

  A table, rebuilt in full each build: the walk is ephemeral, so as a view
  every reader ran it again (its 5 tests, dim_customers and 3 marts: 9 walks a
  build). A member's balance depends on all their orders before, so it is not
  incremental. No view may read it: dbt replaces a table with DROP ... CASCADE
  (ADR-003, "No view over a rebuilt relation").
#}

select
    md5(ledger.order_key || '::hh_points') as points_event_id,
    ledger.tenant_id,
    ledger.data_source_id,
    ledger.ingested_at,
    ledger.source_order_id as points_reference,
    ledger.source_customer_id,
    cast(null as text) as acc_contact,
    cast(null as text) as store_name,
    ledger.points_collected,
    ledger.points_redeemed,
    ledger.ordered_at as transaction_at,
    ledger.business_date,
    ledger.reward_code as exchange_type,
    'hh_synthetic'::text as source,
    ledger.is_synthetic,
    ledger.order_key,
    ledger.member_key,
    ledger.outlet_key,
    ledger.earn_boost_reward_code,
    ledger.redeem_reward_code
from {{ ref('int_hh_synthetic_order_loyalty_points') }} as ledger
