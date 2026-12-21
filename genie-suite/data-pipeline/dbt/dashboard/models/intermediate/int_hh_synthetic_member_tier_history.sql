{{
    config(
        materialized='table',
        schema='core'
    )
}}

{#
  Demo overlay: HH membership-tier change log (SCD2). One row per
  contiguous spend band, not member × calendar day. Candidate dates are
  roster start, order days, and each order's 365-day anniversary
  (demote when spend ages out on a quiet day). valid_from inclusive,
  valid_to exclusive; null valid_to means the band is still current
  (no daily sentinel rewrite). trailing_12m_spend is the window at
  valid_from. is_synthetic = true.
  Retire when POS carries a tier-change feed.
#}

with tenant_span as (
    select
        orders.tenant_id,
        min(orders.business_date) as start_date,
        max(orders.business_date) as end_date
    from {{ ref('fct_orders') }} as orders
    inner join {{ ref('stg_eios_hh_customers') }} as customers
        on customers.tenant_id = orders.tenant_id
    group by orders.tenant_id
),

members as (
    select
        customers.tenant_id,
        customers.data_source_id,
        cast(customers.customer_id as text) as source_customer_id,
        {{ dbt_utils.generate_surrogate_key([
            'customers.data_source_id',
            'cast(customers.customer_id as text)'
        ]) }} as member_key,
        customers.joined_at::date as joined_date
    from {{ ref('stg_eios_hh_customers') }} as customers
    where customers.customer_id not in (0)
),

roster_members as (
    select
        members.tenant_id,
        members.data_source_id,
        members.source_customer_id,
        members.member_key,
        tenant_span.end_date,
        case
            when members.joined_date is null then tenant_span.start_date
            else greatest(members.joined_date, tenant_span.start_date)
        end as start_date
    from members
    inner join tenant_span
        on tenant_span.tenant_id = members.tenant_id
    where members.joined_date is null
        or members.joined_date <= tenant_span.end_date
),

member_orders as (
    select
        orders.tenant_id,
        {{ dbt_utils.generate_surrogate_key([
            'orders.data_source_id',
            'orders.source_user_id'
        ]) }} as member_key,
        orders.business_date,
        greatest(
            coalesce(orders.gross_amount, 0) - coalesce(orders.discount_amount, 0),
            0
        ) as payable_amount
    from {{ ref('fct_orders') }} as orders
    inner join {{ ref('stg_eios_hh_customers') }} as customers
        on customers.data_source_id = orders.data_source_id
        and cast(customers.customer_id as text) = orders.source_user_id
    where {{ is_complete_order('orders.order_status') }}
        and orders.source_user_id not in ('0', '0.0')
),

event_dates as (
    select
        roster_members.tenant_id,
        roster_members.member_key,
        roster_members.start_date as event_date
    from roster_members

    union

    select
        roster_members.tenant_id,
        roster_members.member_key,
        member_orders.business_date
    from roster_members
    inner join member_orders
        on member_orders.tenant_id = roster_members.tenant_id
        and member_orders.member_key = roster_members.member_key
    where member_orders.business_date >= roster_members.start_date
        and member_orders.business_date <= roster_members.end_date

    union

    select
        roster_members.tenant_id,
        roster_members.member_key,
        (member_orders.business_date + interval '365 days')::date
    from roster_members
    inner join member_orders
        on member_orders.tenant_id = roster_members.tenant_id
        and member_orders.member_key = roster_members.member_key
    where (member_orders.business_date + interval '365 days')::date
        >= roster_members.start_date
        and (member_orders.business_date + interval '365 days')::date
        <= roster_members.end_date
),

at_event as (
    select
        roster_members.tenant_id,
        roster_members.member_key,
        roster_members.data_source_id,
        roster_members.source_customer_id,
        event_dates.event_date,
        coalesce(sum(member_orders.payable_amount), 0) as trailing_12m_spend
    from event_dates
    inner join roster_members
        on roster_members.tenant_id = event_dates.tenant_id
        and roster_members.member_key = event_dates.member_key
    left join member_orders
        on member_orders.tenant_id = roster_members.tenant_id
        and member_orders.member_key = roster_members.member_key
        and member_orders.business_date <= event_dates.event_date
        and member_orders.business_date > event_dates.event_date - interval '365 days'
    group by
        roster_members.tenant_id,
        roster_members.member_key,
        roster_members.data_source_id,
        roster_members.source_customer_id,
        event_dates.event_date
),

qualified as (
    select
        at_event.tenant_id,
        at_event.member_key,
        at_event.data_source_id,
        at_event.source_customer_id,
        at_event.event_date,
        at_event.trailing_12m_spend,
        tiers.tier_name as tier,
        tiers.tier_rank,
        row_number() over (
            partition by
                at_event.tenant_id,
                at_event.member_key,
                at_event.event_date
            order by tiers.equivalent_annual_spend_rm desc
        ) as pick
    from at_event
    inner join {{ ref('dim_hh_loyalty_tiers') }} as tiers
        on tiers.tenant_id = at_event.tenant_id
        and at_event.trailing_12m_spend >= tiers.equivalent_annual_spend_rm
),

banded as (
    select
        qualified.*,
        lag(qualified.tier) over (
            partition by qualified.tenant_id, qualified.member_key
            order by qualified.event_date
        ) as prev_tier
    from qualified
    where qualified.pick = 1
),

changes as (
    select
        banded.*,
        lead(banded.event_date) over (
            partition by banded.tenant_id, banded.member_key
            order by banded.event_date
        ) as valid_to
    from banded
    where banded.prev_tier is distinct from banded.tier
)

select
    changes.tenant_id,
    changes.member_key,
    changes.data_source_id,
    changes.source_customer_id,
    changes.event_date as valid_from,
    changes.valid_to,
    changes.trailing_12m_spend,
    changes.tier,
    changes.tier_rank,
    true as is_synthetic
from changes
