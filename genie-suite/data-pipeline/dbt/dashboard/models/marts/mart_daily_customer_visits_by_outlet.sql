{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'customer_key'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

with affected_periods as (
    select distinct
        tenant_id,
        business_date
    from {{ ref('fct_orders') }}
    {% if is_incremental() %}
    where ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
    {% endif %}
),

order_customers as (
    select
        orders.business_date,
        orders.tenant_id,
        orders.order_key,
        orders.outlet_key,
        orders.source_outlet_id,
        orders.source_outlet_name,
        orders.channel,
        orders.channel_display,
        orders.order_type,
        orders.order_type_display,
        coalesce(fk_links.member_key, phone_links.member_key, orders.order_key) as customer_key
    from {{ ref('fct_orders') }} as orders
    left join {{ ref('int_member_identity_links') }} as fk_links
        on fk_links.link_type = 'source_fk'
        and fk_links.data_source_id = orders.data_source_id
        and fk_links.source_customer_id = orders.source_user_id
        and orders.source_user_id is not null
        and orders.source_user_id not in ('0', '0.0')
    left join {{ ref('int_member_identity_links') }} as phone_links
        on phone_links.link_type = 'phone'
        and phone_links.tenant_id = orders.tenant_id
        and phone_links.normalized_phone = {{ normalize_malaysian_phone('orders.customer_phone') }}
        and orders.customer_phone is not null
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = orders.tenant_id
        and affected_periods.business_date = orders.business_date
    {% endif %}
    where {{ is_complete_order('orders.order_status') }}
)

select
    order_customers.business_date,
    order_customers.tenant_id,
    order_customers.customer_key,
    order_customers.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, order_customers.source_outlet_name) as outlet_name,
    order_customers.channel,
    order_customers.channel_display,
    order_customers.order_type,
    order_customers.order_type_display,
    current_timestamp as refreshed_at
from order_customers
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = order_customers.outlet_key
group by
    order_customers.business_date,
    order_customers.tenant_id,
    order_customers.customer_key,
    order_customers.source_outlet_id,
    coalesce(outlets.display_name, order_customers.source_outlet_name),
    order_customers.channel,
    order_customers.channel_display,
    order_customers.order_type,
    order_customers.order_type_display
