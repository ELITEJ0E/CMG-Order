{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Member-identified orders by order source (channel), same member-resolution
-- join as mart_daily_customer_visits_by_outlet uses (int_member_identity_links
-- source_fk + phone), but restricted to rows where a member WAS resolved: this
-- mart is member-only by definition, so the walk-in fallback-to-order_key rows
-- that mart_daily_customer_visits_by_outlet keeps are dropped here entirely.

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

member_orders as (
    select
        orders.business_date,
        orders.tenant_id,
        orders.source_outlet_id as outlet_id,
        coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
        orders.channel,
        orders.channel_display,
        orders.order_key,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.gross_amount,
        orders.discount_amount
    from {{ ref('fct_orders') }} as orders
    left join {{ ref('dim_outlets') }} as outlets
        on outlets.outlet_key = orders.outlet_key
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
        and coalesce(fk_links.member_key, phone_links.member_key) is not null
)

select
    member_orders.business_date,
    member_orders.tenant_id,
    member_orders.outlet_id,
    member_orders.outlet_name,
    member_orders.channel,
    member_orders.channel_display,
    count(distinct member_orders.member_key) as member_count,
    count(*) as total_orders,
    sum(member_orders.gross_amount) as gross_sales,
    sum(member_orders.gross_amount) - coalesce(sum(member_orders.discount_amount), 0) as net_sales,
    current_timestamp as refreshed_at
from member_orders
group by
    member_orders.business_date,
    member_orders.tenant_id,
    member_orders.outlet_id,
    member_orders.outlet_name,
    member_orders.channel,
    member_orders.channel_display
