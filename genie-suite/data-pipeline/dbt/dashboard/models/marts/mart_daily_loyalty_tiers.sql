{{
    config(
        unique_key=['tenant_id', 'business_date', 'tier'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Loyalty › Tiers: member_count is enrolled roster as of that calendar day
-- (HH int_hh_synthetic_member_tier_history — as-of spend band from the
-- SCD2 overlay, including members with no order that day). MK falls
-- back to distinct transactors. total_orders / net_sales stay
-- transacting that day. Guest orders and members with no dim_customers
-- row are excluded.

with affected_periods as (
    select distinct
        tenant_id,
        business_date
    from {{ ref('fct_orders') }}
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
),

member_orders as (
    select
        orders.business_date,
        orders.tenant_id,
        orders.order_key,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.gross_amount as gross_amount,
        orders.discount_amount as discount_amount
    from {{ ref('fct_orders') }} as orders
    left join {{ ref('int_member_identity_links') }} as fk_links
        on fk_links.link_type = 'source_fk' and fk_links.data_source_id = orders.data_source_id
        and fk_links.source_customer_id = orders.source_user_id
        and orders.source_user_id is not null and orders.source_user_id not in ('0', '0.0')
    left join {{ ref('int_member_identity_links') }} as phone_links
        on phone_links.link_type = 'phone' and phone_links.tenant_id = orders.tenant_id
        and phone_links.normalized_phone = {{ normalize_malaysian_phone('orders.customer_phone') }}
        and orders.customer_phone is not null
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = orders.tenant_id
        and affected_periods.business_date = orders.business_date
    {% endif %}
    where {{ is_complete_order('orders.order_status') }}
      and coalesce(fk_links.member_key, phone_links.member_key) is not null
),

activity as (
    select
        member_orders.business_date,
        member_orders.tenant_id,
        coalesce(as_of.tier, customers.membership_tier) as tier,
        count(distinct member_orders.member_key) as transacting_member_count,
        count(*) as total_orders,
        sum(member_orders.gross_amount) as gross_sales,
        sum(member_orders.gross_amount) - coalesce(sum(member_orders.discount_amount), 0) as net_sales
    from member_orders
    inner join {{ ref('dim_customers') }} as customers
        on customers.customer_key = member_orders.member_key
    left join {{ ref('int_hh_synthetic_member_tiers') }} as as_of
        on as_of.order_key = member_orders.order_key
    where coalesce(as_of.tier, customers.membership_tier) is not null
    group by
        member_orders.business_date,
        member_orders.tenant_id,
        coalesce(as_of.tier, customers.membership_tier)
),

order_span as (
    select
        orders.tenant_id,
        max(orders.business_date) as end_date
    from {{ ref('fct_orders') }} as orders
    where {{ is_complete_order('orders.order_status') }}
    group by orders.tenant_id
),

overlay_span as (
    select
        history.tenant_id,
        min(history.valid_from) as start_date,
        order_span.end_date
    from {{ ref('int_hh_synthetic_member_tier_history') }} as history
    inner join order_span
        on order_span.tenant_id = history.tenant_id
    group by
        history.tenant_id,
        order_span.end_date
),

calendar as (
    select
        overlay_span.tenant_id,
        generate_series(
            overlay_span.start_date,
            overlay_span.end_date,
            interval '1 day'
        )::date as business_date
    from overlay_span
),

roster as (
    select
        calendar.business_date,
        history.tenant_id,
        history.tier,
        count(*) as member_count
    from calendar
    inner join {{ ref('int_hh_synthetic_member_tier_history') }} as history
        on history.tenant_id = calendar.tenant_id
        and history.valid_from <= calendar.business_date
        and calendar.business_date < coalesce(history.valid_to, 'infinity'::date)
    group by
        calendar.business_date,
        history.tenant_id,
        history.tier
)

select
    coalesce(roster.business_date, activity.business_date) as business_date,
    coalesce(roster.tenant_id, activity.tenant_id) as tenant_id,
    coalesce(roster.tier, activity.tier) as tier,
    coalesce(roster.member_count, activity.transacting_member_count) as member_count,
    coalesce(activity.total_orders, 0) as total_orders,
    coalesce(activity.gross_sales, 0) as gross_sales,
    coalesce(activity.net_sales, 0) as net_sales,
    coalesce(activity.net_sales, 0)
        / nullif(coalesce(activity.total_orders, 0), 0) as avg_order_value,
    current_timestamp as refreshed_at
from roster
full outer join activity
    on activity.tenant_id = roster.tenant_id
    and activity.business_date = roster.business_date
    and activity.tier = roster.tier
