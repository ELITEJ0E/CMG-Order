{{
    config(
        unique_key='customer_key',
        incremental_strategy='merge'
    )
}}

with latest_spend_tiers as (
    select distinct on (as_of.data_source_id, as_of.source_customer_id)
        as_of.data_source_id,
        as_of.source_customer_id,
        as_of.tier
    from {{ ref('int_hh_synthetic_member_tiers') }} as as_of
    order by
        as_of.data_source_id,
        as_of.source_customer_id,
        as_of.business_date desc,
        as_of.order_key desc
),

ledger_balances as (
    select
        ledger.data_source_id,
        ledger.source_customer_id,
        sum(ledger.points_collected - ledger.points_redeemed)::bigint as loyalty_points
    from {{ ref('fct_hh_order_loyalty_points') }} as ledger
    group by
        ledger.data_source_id,
        ledger.source_customer_id
)

select
    customers.customer_key,
    customers.tenant_id,
    customers.data_source_id,
    customers.ingested_at,
    customers.source_customer_id,
    customers.customer_code,
    customers.full_name,
    customers.phone,
    customers.normalized_phone,
    customers.preferred_lang,
    coalesce(latest_spend_tiers.tier, customers.membership_tier) as membership_tier,
    customers.price_tier_id,
    coalesce(ledger_balances.loyalty_points, 0) as loyalty_points,
    customers.lifetime_spend,
    customers.is_active,
    customers.joined_at,
    customers.last_visit,
    current_timestamp as updated_at
from {{ ref('int_customers_canonical') }} as customers
left join latest_spend_tiers
    on latest_spend_tiers.data_source_id = customers.data_source_id
    and latest_spend_tiers.source_customer_id = customers.source_customer_id
left join ledger_balances
    on ledger_balances.data_source_id = customers.data_source_id
    and ledger_balances.source_customer_id = customers.source_customer_id
{% if is_incremental() %}
where customers.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = customers.data_source_id
)
{% endif %}
