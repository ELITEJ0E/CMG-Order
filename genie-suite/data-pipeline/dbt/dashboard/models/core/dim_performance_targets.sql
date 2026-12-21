{{
    config(
        materialized='view'
    )
}}

{#
  Tenant operating targets — business input, not derived from transaction
  history. One row per (tenant_id, metric). cadence = weekly today; Laravel
  prorates weekly target_value to the selected date window at query time.
  Actuals come from existing sales marts (e.g. net_sales for sales_amount).
  See PerformanceTargetsQuery and docs/dashboard-missing-marts.md.
#}

select
    tenant_id,
    metric,
    cadence,
    target_value,
    higher_better,
    current_timestamp as refreshed_at
from {{ ref('seed_performance_targets') }}
