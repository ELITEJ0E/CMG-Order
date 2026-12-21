{{
    config(
        unique_key=['tenant_id', 'month'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

with visit_periods as (
    select distinct
        visits.tenant_id,
        date_trunc('month', visits.visit_date)::date as month,
        visits.ingested_at
    from {{ ref('int_member_visits') }} as visits
),

enrolment_periods as (
    select distinct
        customers.tenant_id,
        date_trunc('month', customers.joined_at)::date as month
    from {{ ref('dim_customers') }} as customers
    where customers.joined_at is not null
    union
    select distinct
        members.tenant_id,
        date_trunc('month', members.enrolled_at)::date as month
    from {{ ref('dim_loyalty_members') }} as members
    where members.enrolled_at is not null
),

affected_periods as (
    select distinct
        visit_periods.tenant_id,
        visit_periods.month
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
        enrolment_periods.month
    from enrolment_periods
),

member_first_visits as (
    select
        tenant_id,
        member_key,
        min(visit_date) as first_visit_date
    from {{ ref('int_member_visits') }}
    group by
        tenant_id,
        member_key
),

monthly_visits as (
    select
        visits.tenant_id,
        visits.member_key,
        date_trunc('month', visits.visit_date)::date as month,
        count(distinct visits.visit_date) as visit_days
    from {{ ref('int_member_visits') }} as visits
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visits.tenant_id
        and affected_periods.month = date_trunc('month', visits.visit_date)::date
    {% endif %}
    group by
        visits.tenant_id,
        visits.member_key,
        date_trunc('month', visits.visit_date)
),

new_members_by_month as (
    select
        enrolments.tenant_id,
        enrolments.month,
        count(*) as new_members
    from (
        select
            customers.tenant_id,
            date_trunc('month', customers.joined_at)::date as month
        from {{ ref('dim_customers') }} as customers
        where customers.joined_at is not null
        union all
        select
            members.tenant_id,
            date_trunc('month', members.enrolled_at)::date as month
        from {{ ref('dim_loyalty_members') }} as members
        where members.enrolled_at is not null
    ) as enrolments
    group by
        enrolments.tenant_id,
        enrolments.month
),

period_returning as (
    select
        monthly_visits.tenant_id,
        monthly_visits.month,
        count(*) as period_returning_members
    from monthly_visits
    inner join member_first_visits as first_visits
        on first_visits.tenant_id = monthly_visits.tenant_id
        and first_visits.member_key = monthly_visits.member_key
    where first_visits.first_visit_date < monthly_visits.month
    group by
        monthly_visits.tenant_id,
        monthly_visits.month
),

repeat_rate as (
    select
        monthly_visits.tenant_id,
        monthly_visits.month,
        count(*) filter (where monthly_visits.visit_days >= 2)::numeric
            / nullif(count(*), 0)
            * 100 as repeat_visit_rate
    from monthly_visits
    group by
        monthly_visits.tenant_id,
        monthly_visits.month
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

monthly_spend as (
    select
        member_orders.tenant_id,
        date_trunc('month', member_orders.business_date)::date as month,
        sum(member_orders.net_sales) as total_net_sales,
        count(*) as receipt_count
    from member_orders
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = member_orders.tenant_id
        and affected_periods.month = date_trunc('month', member_orders.business_date)::date
    {% endif %}
    group by
        member_orders.tenant_id,
        date_trunc('month', member_orders.business_date)
),

member_lifetime as (
    select
        member_orders.tenant_id,
        member_orders.member_key,
        sum(member_orders.net_sales) as lifetime_net_sales
    from member_orders
    group by
        member_orders.tenant_id,
        member_orders.member_key
),

monthly_clv as (
    select
        visits.tenant_id,
        date_trunc('month', visits.visit_date)::date as month,
        avg(lifetime.lifetime_net_sales) as avg_clv
    from {{ ref('int_member_visits') }} as visits
    inner join member_lifetime as lifetime
        on lifetime.tenant_id = visits.tenant_id
        and lifetime.member_key = visits.member_key
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = visits.tenant_id
        and affected_periods.month = date_trunc('month', visits.visit_date)::date
    {% endif %}
    group by
        visits.tenant_id,
        date_trunc('month', visits.visit_date)
),

month_spine as (
    select distinct
        affected_periods.tenant_id,
        affected_periods.month
    from affected_periods
)

select
    month_spine.tenant_id,
    month_spine.month,
    coalesce(new_members_by_month.new_members, 0) as new_members,
    coalesce(period_returning.period_returning_members, 0) as period_returning_members,
    coalesce(repeat_rate.repeat_visit_rate, 0) as repeat_visit_rate,
    coalesce(
        monthly_spend.total_net_sales / nullif(monthly_spend.receipt_count, 0),
        0
    ) as avg_spend_per_visit,
    coalesce(monthly_clv.avg_clv, 0) as avg_clv,
    current_timestamp as refreshed_at
from month_spine
left join new_members_by_month
    on new_members_by_month.tenant_id = month_spine.tenant_id
    and new_members_by_month.month = month_spine.month
left join period_returning
    on period_returning.tenant_id = month_spine.tenant_id
    and period_returning.month = month_spine.month
left join repeat_rate
    on repeat_rate.tenant_id = month_spine.tenant_id
    and repeat_rate.month = month_spine.month
left join monthly_spend
    on monthly_spend.tenant_id = month_spine.tenant_id
    and monthly_spend.month = month_spine.month
left join monthly_clv
    on monthly_clv.tenant_id = month_spine.tenant_id
    and monthly_clv.month = month_spine.month
