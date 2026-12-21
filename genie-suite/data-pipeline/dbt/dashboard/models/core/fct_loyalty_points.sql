{{
    config(
        unique_key='points_event_id',
        incremental_strategy='merge',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- One row per loyalty points transaction (collect and/or redeem), from the
-- mp_api loyalty_points_report source — see stg_mp_api_loyalty_points_report.sql.
-- No member-identity resolution here: business_date/tenant_id/points totals
-- are all this fact needs for the tenant-level Points KPIs and snapshot it
-- powers. "Points liability by tier" (Loyalty > Rewards) is a separate
-- concern answered from dim_customers.loyalty_points (a current balance
-- snapshot, not a transaction), not from this fact table.

select
    points_event_id,
    tenant_id,
    data_source_id,
    ingested_at,
    points_reference,
    source_customer_id,
    acc_contact,
    store_name,
    points_collected,
    points_redeemed,
    transaction_at,
    transaction_at::date as business_date,
    exchange_type,
    source
from {{ ref('stg_mp_api_loyalty_points_report') }}
{% if is_incremental() %}
where ingested_at > (select coalesce(max(ingested_at), '1970-01-01'::timestamptz) from {{ this }})
{% endif %}
