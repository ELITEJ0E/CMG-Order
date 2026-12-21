{{
    config(
        unique_key=['tenant_id', 'business_date', 'channel'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Member acquisition by channel (Customers > Lifecycle "Member acquisition by
-- channel" panel). No enrollment-channel field exists anywhere in the source
-- data (dim_members / int_members_canonical carry no channel column) — this
-- mart uses the same documented-proxy approach mart_new_item_performance uses
-- for launch date: the channel of a member's FIRST identified order (via
-- int_member_identity_links, same source_fk + phone resolution
-- mart_daily_member_channel_breakdown.sql uses) stands in for "enrollment
-- channel." It is a proxy, not a real enrollment-channel field.
--
-- The acquisition PERIOD (business_date) is deliberately anchored to that
-- same first identified order too, rather than dim_members.joined_at:
-- joined_at and a member's first identified order can land on different
-- dates (identity linkage lags enrollment for some sources), and pairing the
-- proxy channel with an unrelated enrollment date would let one row describe
-- two different moments. Anchoring both to the first identified order keeps
-- every row internally consistent, at the cost of this mart's "new members"
-- count not always matching mart_daily_member_activity's (which uses
-- joined_at) exactly.
--
-- second_visit_members and first_visit_spend_total are LIFETIME attributes of
-- the member (does this member, ever, have a second distinct visit_date; what
-- was their first order's net sales) — not bounded to the row's
-- business_date, because "whether the members each one brings come back" is
-- inherently a since-acquisition question. A member's second visit can arrive
-- long after their acquisition row was first materialized, so affected_periods
-- below is driven off which MEMBERS have new order activity since the last
-- run (any order, not just a first order) — an already-acquired member's new
-- order re-touches their original acquisition bucket so it gets recomputed —
-- mirroring mart_top_members.sql's full-history lifetime recompute, but
-- scoped to (the member's acquisition date) instead of (every visit date).
-- Raw counts/sums are stored, not pre-computed rates — MemberOverviewQuery::
-- acquisitionByChannel() derives conversion %/averages so summing this mart
-- across many days stays exact (a naive AVG-of-per-day-rates would not be).

with member_orders as (
    select
        orders.tenant_id,
        orders.business_date,
        orders.order_key,
        orders.ingested_at,
        orders.channel,
        orders.channel_display,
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

member_first_order as (
    select
        member_orders.tenant_id,
        member_orders.member_key,
        member_orders.business_date as acquisition_date,
        member_orders.channel,
        member_orders.channel_display,
        member_orders.net_sales as first_visit_spend,
        row_number() over (
            partition by member_orders.tenant_id, member_orders.member_key
            order by member_orders.business_date asc, member_orders.ingested_at asc, member_orders.order_key asc
        ) as visit_rank
    from member_orders
),

member_visit_counts as (
    select
        tenant_id,
        member_key,
        count(distinct visit_date) >= 2 as has_second_visit
    from {{ ref('int_member_visits') }}
    group by tenant_id, member_key
),

member_acquisition as (
    select
        first_order.tenant_id,
        first_order.member_key,
        first_order.acquisition_date,
        first_order.channel,
        first_order.channel_display,
        first_order.first_visit_spend,
        coalesce(visit_counts.has_second_visit, false) as has_second_visit
    from member_first_order as first_order
    left join member_visit_counts as visit_counts
        on visit_counts.tenant_id = first_order.tenant_id
        and visit_counts.member_key = first_order.member_key
    where first_order.visit_rank = 1
),

affected_periods as (
    select distinct
        member_acquisition.tenant_id,
        member_acquisition.acquisition_date as business_date
    from member_acquisition
    inner join member_orders as touching_orders
        on touching_orders.tenant_id = member_acquisition.tenant_id
        and touching_orders.member_key = member_acquisition.member_key
    {% if is_incremental() %}
    where touching_orders.ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
    {% endif %}
)

select
    member_acquisition.tenant_id,
    member_acquisition.acquisition_date as business_date,
    member_acquisition.channel,
    member_acquisition.channel_display,
    count(distinct member_acquisition.member_key) as new_members,
    count(*) filter (where member_acquisition.has_second_visit) as second_visit_members,
    coalesce(sum(member_acquisition.first_visit_spend), 0) as first_visit_spend_total,
    current_timestamp as refreshed_at
from member_acquisition
inner join affected_periods
    on affected_periods.tenant_id = member_acquisition.tenant_id
    and affected_periods.business_date = member_acquisition.acquisition_date
group by
    member_acquisition.tenant_id,
    member_acquisition.acquisition_date,
    member_acquisition.channel,
    member_acquisition.channel_display
