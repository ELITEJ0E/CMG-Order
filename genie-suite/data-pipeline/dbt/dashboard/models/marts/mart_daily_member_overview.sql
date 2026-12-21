{{
    config(
        unique_key=['tenant_id', 'business_date'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Tenant-level additive facts for Customers › Overview KPIs on daily/weekly/custom
-- periods. Person-metrics (period returning, repeat rate, avg CLV) are computed
-- at query time from mart_member_visit_frequency + mart_top_members — not stored
-- here. Enrolment new_members matches mart_monthly_member_overview (dim_customers
-- joined_at / dim_loyalty_members.enrolled_at), not dim_members or first visit.

with visit_periods as (
    select distinct
        visits.tenant_id,
        visits.visit_date as business_date,
        visits.ingested_at
    from {{ ref('int_member_visits') }} as visits
),

enrolment_periods as (
    select distinct
        customers.tenant_id,
        customers.joined_at::date as business_date
    from {{ ref('dim_customers') }} as customers
    where customers.joined_at is not null
    union
    select distinct
        members.tenant_id,
        members.enrolled_at::date as business_date
    from {{ ref('dim_loyalty_members') }} as members
    where members.enrolled_at is not null
),

order_periods as (
    select distinct
        orders.tenant_id,
        orders.business_date,
        orders.ingested_at
    from {{ ref('fct_orders') }} as orders
    where {{ is_complete_order('orders.order_status') }}
    {% if is_incremental() %}
        and orders.ingested_at > (
            select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
            from {{ this }}
        )
    {% endif %}
),

affected_periods as (
    select distinct
        visit_periods.tenant_id,
        visit_periods.business_date
    from visit_periods
    {% if is_incremental() %}
    where visit_periods.ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
    {% endif %}
    union
    select
        enrolment_periods.tenant_id,
        enrolment_periods.business_date
    from enrolment_periods
    union
    select
        order_periods.tenant_id,
        order_periods.business_date
    from order_periods
),

new_members_by_day as (
    select
        enrolments.tenant_id,
        enrolments.business_date,
        count(*) as new_members
    from (
        select
            customers.tenant_id,
            customers.joined_at::date as business_date
        from {{ ref('dim_customers') }} as customers
        where customers.joined_at is not null
        union all
        select
            members.tenant_id,
            members.enrolled_at::date as business_date
        from {{ ref('dim_loyalty_members') }} as members
        where members.enrolled_at is not null
    ) as enrolments
    group by
        enrolments.tenant_id,
        enrolments.business_date
),

daily_visitors as (
    select
        visits.tenant_id,
        visits.visit_date as business_date,
        count(distinct visits.member_key) as visitor_members
    from {{ ref('int_member_visits') }} as visits
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visits.tenant_id
        and affected_periods.business_date = visits.visit_date
    {% endif %}
    group by
        visits.tenant_id,
        visits.visit_date
),

member_orders as (
    select
        orders.tenant_id,
        orders.order_key,
        orders.business_date,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.gross_amount - coalesce(orders.discount_amount, 0) as net_sales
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

daily_spend as (
    select
        member_orders.tenant_id,
        member_orders.business_date,
        sum(member_orders.net_sales) as total_net_sales,
        count(*) as receipt_count
    from member_orders
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = member_orders.tenant_id
        and affected_periods.business_date = member_orders.business_date
    {% endif %}
    group by
        member_orders.tenant_id,
        member_orders.business_date
),

day_spine as (
    select distinct
        affected_periods.tenant_id,
        affected_periods.business_date
    from affected_periods
)

select
    day_spine.tenant_id,
    day_spine.business_date,
    coalesce(new_members_by_day.new_members, 0) as new_members,
    coalesce(daily_visitors.visitor_members, 0) as visitor_members,
    coalesce(daily_spend.total_net_sales, 0) as total_net_sales,
    coalesce(daily_spend.receipt_count, 0) as receipt_count,
    current_timestamp as refreshed_at
from day_spine
left join new_members_by_day
    on new_members_by_day.tenant_id = day_spine.tenant_id
    and new_members_by_day.business_date = day_spine.business_date
left join daily_visitors
    on daily_visitors.tenant_id = day_spine.tenant_id
    and daily_visitors.business_date = day_spine.business_date
left join daily_spend
    on daily_spend.tenant_id = day_spine.tenant_id
    and daily_spend.business_date = day_spine.business_date
