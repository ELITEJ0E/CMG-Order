{{
    config(
        materialized='table',
        indexes=[
            {'columns': ['tenant_id']},
        ],
    )
}}

-- Per-member Recency x Frequency scoring for the RFM analysis panels
-- (Customers > RFM). Despite the mart's name, only two axes are SCORED:
-- the panel copy describes a 2D grid only ("recency score across, frequency
-- score up") — Monetary (net_sales_12m) rides along as a per-member
-- aggregate the query layer sums per grid cell / segment
-- (MemberOverviewQuery::rfmGrid()/rfmSegments()), it is deliberately NOT a
-- third NTILE axis. This mirrors mart_top_members/mart_member_visit_frequency:
-- raw member-level facts here, aggregation in the query layer.
--
-- Scope: identified members only (same int_member_identity_links resolution
-- used throughout mart_top_members.sql / mart_daily_customer_acquisition.sql),
-- restricted to members with at least one visit in the trailing 12 months
-- (current_date - 12 months .. current_date). The panel copy is explicit that
-- "Recency and frequency are scored on the trailing 12 months, so revenue
-- contribution is on the same window" — recency here is NOT a lifetime
-- last-visit figure (unlike mart_top_members.lifetime_last_visit_date): a
-- member whose last-ever visit falls outside the trailing 12 months has no
-- in-window visit to anchor a recency figure to, so they fall out of the
-- scored base entirely. This is a judgement call, documented here: RFM
-- scoring answers "how does my currently-active member base behave", not
-- "score every member who ever existed", which is a materially different
-- (and less useful) question — a member with zero visits in 12 months isn't
-- meaningfully "recency score 1", they're out of scope for this analysis
-- (see mart_daily_customer_churn.sql for the separate at-risk/churned
-- concept that DOES cover lapsed members).
--
-- Full-table rebuild every run, not incremental (same reasoning as
-- mart_customer_cohorts.sql / mart_daily_customer_churn.sql): recency/
-- frequency for a rolling 12-month window changes purely from time passing
-- (a member's most recent visit ages every day with no new visit to trigger
-- a row), and NTILE(5) is a whole-tenant-population computation that cannot
-- be limited to an incrementally affected subset of members anyway.
--
-- recency_score: NTILE(5) over recency_days DESC, so the smallest
-- recency_days (most recent visit) lands in the last bucket -> score 5 =
-- most recent, score 1 = least recent (of members still in the base).
-- frequency_score: NTILE(5) over frequency_visits ASC, so the largest visit
-- count lands in the last bucket -> score 5 = most frequent.
--
-- segment: a standard 5x5 Recency x Frequency segment map, adapted to a
-- clean, exhaustive (every one of the 25 R/F cells covered exactly once),
-- documented rule (several published versions of this convention exist —
-- Champions / Loyal Customers / At Risk / Hibernating are common names
-- across most of them; this mart evaluates conditions top-down, first match
-- wins):
--
--   R\F        1              2              3              4        5
--   R=5   New/Promising  New/Promising  Loyal Customers  Champions  Champions
--   R=4   New/Promising  New/Promising  Loyal Customers  Champions  Champions
--   R=3   Needs Attention Needs Attention Loyal Customers Loyal Customers Loyal Customers
--   R=2   Hibernating    Hibernating    At Risk          At Risk    At Risk
--   R=1   Hibernating    Hibernating    At Risk          At Risk    At Risk
--
--   Champions        = recency_score >= 4 AND frequency_score >= 4
--   Loyal Customers  = recency_score >= 3 AND frequency_score >= 3
--                       (and not already Champions)
--   New/Promising    = recency_score >= 4 AND frequency_score <= 2
--                       (recently active, hasn't built frequency yet)
--   Needs Attention  = recency_score = 3 AND frequency_score <= 2
--   At Risk          = recency_score <= 2 AND frequency_score >= 3
--                       (used to come often, has gone quiet — the
--                       "protect vs rescue" panel copy's rescue segment)
--   Hibernating       = everything else (recency_score <= 2 AND
--                       frequency_score <= 2)
--
-- Champions and At Risk are the two segments the panel copy names
-- explicitly ("the two that repay attention first: one to protect, one to
-- rescue") — this map produces both exactly.

with visits_12m as (
    select
        tenant_id,
        member_key,
        visit_date
    from {{ ref('int_member_visits') }}
    where visit_date >= current_date - interval '12 months'
        and visit_date <= current_date
),

member_recency_frequency as (
    select
        tenant_id,
        member_key,
        max(visit_date) as last_visit_date,
        count(distinct visit_date) as frequency_visits,
        (current_date - max(visit_date)) as recency_days
    from visits_12m
    group by tenant_id, member_key
),

-- Member-identified orders in the same trailing-12-month window, for
-- net_sales_12m (revenue contribution) and each member's preferred channel.
-- Same source_fk + phone identity resolution as mart_top_members.sql.
member_orders as (
    select
        orders.tenant_id,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.channel,
        orders.channel_display,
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
        and orders.business_date >= current_date - interval '12 months'
        and orders.business_date <= current_date
),

member_revenue as (
    select
        tenant_id,
        member_key,
        sum(net_sales) as net_sales_12m
    from member_orders
    group by tenant_id, member_key
),

-- Preferred (modal) channel per member over the same window — ties broken
-- alphabetically on channel for a stable, reproducible pick.
member_channel_counts as (
    select
        tenant_id,
        member_key,
        channel,
        channel_display,
        count(*) as channel_orders,
        row_number() over (
            partition by tenant_id, member_key
            order by count(*) desc, channel asc
        ) as channel_rank
    from member_orders
    group by tenant_id, member_key, channel, channel_display
),

member_primary_channel as (
    select
        tenant_id,
        member_key,
        channel as primary_channel,
        channel_display as primary_channel_display
    from member_channel_counts
    where channel_rank = 1
),

member_base as (
    select
        member_recency_frequency.tenant_id,
        member_recency_frequency.member_key,
        member_recency_frequency.last_visit_date,
        member_recency_frequency.recency_days,
        member_recency_frequency.frequency_visits,
        coalesce(member_revenue.net_sales_12m, 0) as net_sales_12m,
        member_primary_channel.primary_channel,
        member_primary_channel.primary_channel_display
    from member_recency_frequency
    left join member_revenue
        on member_revenue.tenant_id = member_recency_frequency.tenant_id
        and member_revenue.member_key = member_recency_frequency.member_key
    left join member_primary_channel
        on member_primary_channel.tenant_id = member_recency_frequency.tenant_id
        and member_primary_channel.member_key = member_recency_frequency.member_key
),

scored as (
    select
        member_base.*,
        ntile(5) over (
            partition by member_base.tenant_id
            order by member_base.recency_days desc
        ) as recency_score,
        ntile(5) over (
            partition by member_base.tenant_id
            order by member_base.frequency_visits asc
        ) as frequency_score
    from member_base
)

select
    scored.tenant_id,
    scored.member_key,
    scored.last_visit_date,
    scored.recency_days,
    scored.frequency_visits,
    scored.net_sales_12m,
    scored.primary_channel,
    scored.primary_channel_display,
    scored.recency_score,
    scored.frequency_score,
    case
        when scored.recency_score >= 4 and scored.frequency_score >= 4 then 'Champions'
        when scored.recency_score >= 3 and scored.frequency_score >= 3 then 'Loyal Customers'
        when scored.recency_score >= 4 and scored.frequency_score <= 2 then 'New/Promising'
        when scored.recency_score = 3 and scored.frequency_score <= 2 then 'Needs Attention'
        when scored.recency_score <= 2 and scored.frequency_score >= 3 then 'At Risk'
        else 'Hibernating'
    end as segment,
    current_timestamp as refreshed_at
from scored
