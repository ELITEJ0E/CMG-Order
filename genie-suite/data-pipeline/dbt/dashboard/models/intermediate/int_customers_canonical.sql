select
    {{ dbt_utils.generate_surrogate_key([
        'customers.data_source_id',
        'customers.source_customer_id'
    ]) }} as customer_key,
    customers.tenant_id,
    customers.data_source_id,
    customers.ingested_at,
    customers.source_customer_id,
    customers.customer_code,
    customers.full_name,
    customers.phone,
    {{ normalize_malaysian_phone('customers.phone') }} as normalized_phone,
    customers.preferred_lang,
    customers.membership_tier,
    customers.price_tier_id,
    customers.loyalty_points,
    customers.lifetime_spend,
    customers.is_active,
    customers.joined_at,
    customers.last_visit
from (
    select
        tenant_id,
        data_source_id,
        ingested_at,
        cast(customer_id as text) as source_customer_id,
        customer_code,
        full_name,
        phone,
        preferred_lang,
        membership_tier,
        price_tier_id,
        loyalty_points,
        lifetime_spend,
        is_active,
        joined_at,
        last_visit
    from {{ ref('stg_eios_hh_customers') }}
) as customers
