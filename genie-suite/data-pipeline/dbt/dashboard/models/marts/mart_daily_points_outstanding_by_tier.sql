{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'business_date', 'tier'], 'unique': True},
]) }}

-- At the end of each day, by tier, the Members holding it and the points they hold unredeemed (step 18, HITL 29):
-- Points Outstanding and Members by Tier. A Member's balance is everything earned less everything redeemed so far
-- (the ledger has no expiry); it counts in the tier they hold that day, from the synthetic tier history (Hungry House),
-- an empty tier while they hold none. Counted as balances and Members entering and leaving each tier, from the
-- Tenant's first entry to the as-of date, every tier on every day.
with ledger as (
    select tenant_id, member_key, business_date, sum(points_earned - points_redeemed) as net
    from {{ ref('mart_daily_member_orders_by_outlet') }}
    group by tenant_id, member_key, business_date
),

events as (
    select tenant_id, member_key, business_date from ledger
    union
    select tenant_id, member_key, valid_from from {{ ref('int_hh_synthetic_member_tier_history') }}
),

-- Each Member's tier and balance from each event to the day before the next.
states as (
    select
        events.tenant_id,
        events.member_key,
        events.business_date as started_on,
        lead(events.business_date) over member_events as next_on,
        coalesce(tiers.tier, '') as tier,
        coalesce(sum(coalesce(ledger.net, 0)) over member_events, 0) as balance
    from events
    left join ledger
        on ledger.tenant_id = events.tenant_id
        and ledger.member_key = events.member_key
        and ledger.business_date = events.business_date
    left join {{ ref('int_hh_synthetic_member_tier_history') }} as tiers
        on tiers.tenant_id = events.tenant_id
        and tiers.member_key = events.member_key
        and tiers.valid_from <= events.business_date
        and (tiers.valid_to is null or tiers.valid_to > events.business_date)
    where events.business_date <= {{ shared.cdp_as_of_date() }}
    window member_events as (partition by events.tenant_id, events.member_key order by events.business_date)
),

changes as (
    select tenant_id, tier, started_on as business_date, 1 as members, balance as points
    from states
    union all
    select tenant_id, tier, next_on, -1, -balance
    from states
    where next_on is not null
),

daily_changes as (
    select tenant_id, tier, business_date, sum(members) as members, sum(points) as points
    from changes
    group by tenant_id, tier, business_date
),

tiers as (
    select tenant_id, tier, min(started_on) as first_day
    from states
    group by tenant_id, tier
),

days as (
    select tiers.tenant_id, tiers.tier, day::date as business_date
    from tiers
    cross join generate_series(
        (select min(first_day) from tiers as first where first.tenant_id = tiers.tenant_id),
        {{ shared.cdp_as_of_date() }},
        interval '1 day'
    ) as day
)

select
    days.tenant_id::bigint as tenant_id,
    days.business_date::date as business_date,
    days.tier::text as tier,
    (sum(coalesce(daily_changes.members, 0)) over tier_days)::integer as members,
    (sum(coalesce(daily_changes.points, 0)) over tier_days)::bigint as points_outstanding,
    current_timestamp as refreshed_at
from days
left join daily_changes
    on daily_changes.tenant_id = days.tenant_id
    and daily_changes.tier = days.tier
    and daily_changes.business_date = days.business_date
window tier_days as (partition by days.tenant_id, days.tier order by days.business_date)
