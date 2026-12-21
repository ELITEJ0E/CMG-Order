{{
    config(
        unique_key=['tenant_id', 'business_date', 'member_key'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Per-member, per-day net sales for the Top members panel, plus a full-history
-- (not incrementally filtered) lifetime snapshot attached to every affected
-- row — same pattern as mart_monthly_member_overview.sql's member_lifetime /
-- monthly_clv CTEs: lifetime_net_sales here IS this codebase's CLV concept
-- (per-member cumulative net sales, the same quantity mart_monthly_member_
-- overview averages across members to get its tenant-level avg_clv), just
-- persisted per member instead of averaged away. lifetime_last_visit_date
-- backs the panel's recency column. Tenant-level grain only (no outlet_id) —
-- "top members" is a member leaderboard, not an outlet breakdown, matching
-- mart_daily_member_activity.sql's precedent for member-grain marts.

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
    -- Full history, deliberately not incrementally filtered — member_lifetime
    -- below needs every order ever attributed to a member to compute a
    -- genuine cumulative total, not just the orders in this run's affected
    -- periods.
    select
        orders.tenant_id,
        orders.business_date,
        orders.order_key,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.gross_amount,
        orders.discount_amount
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
    where {{ is_complete_order('orders.order_status') }}
        and coalesce(fk_links.member_key, phone_links.member_key) is not null
),

daily_member_activity as (
    select
        tenant_id,
        business_date,
        member_key,
        coalesce(sum(gross_amount), 0) - coalesce(sum(discount_amount), 0) as net_sales,
        count(*) as orders
    from member_orders
    group by
        tenant_id,
        business_date,
        member_key
),

member_lifetime as (
    select
        tenant_id,
        member_key,
        coalesce(sum(gross_amount), 0) - coalesce(sum(discount_amount), 0) as lifetime_net_sales,
        count(distinct business_date) as lifetime_visit_days,
        max(business_date) as lifetime_last_visit_date
    from member_orders
    group by
        tenant_id,
        member_key
),

members_enrolled as (
    select
        member_key,
        tenant_id,
        joined_at::date as member_since
    from {{ ref('dim_members') }}
)

select
    daily_member_activity.business_date,
    daily_member_activity.tenant_id,
    daily_member_activity.member_key,
    daily_member_activity.net_sales,
    daily_member_activity.orders,
    member_lifetime.lifetime_net_sales,
    member_lifetime.lifetime_visit_days,
    member_lifetime.lifetime_last_visit_date,
    members_enrolled.member_since,
    current_timestamp as refreshed_at
from daily_member_activity
inner join member_lifetime
    on member_lifetime.tenant_id = daily_member_activity.tenant_id
    and member_lifetime.member_key = daily_member_activity.member_key
left join members_enrolled
    on members_enrolled.tenant_id = daily_member_activity.tenant_id
    and members_enrolled.member_key = daily_member_activity.member_key
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = daily_member_activity.tenant_id
    and affected_periods.business_date = daily_member_activity.business_date
{% endif %}
