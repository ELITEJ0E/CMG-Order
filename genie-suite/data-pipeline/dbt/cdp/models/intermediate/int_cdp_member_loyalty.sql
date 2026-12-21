-- Each Member's tier and points balance on the as-of date (slice 8, D14), from the tier changes and the points
-- ledger up to it, so a later change or entry never counts. Members with neither have no row.
with tiers as (
    select tenant_id, member_id, to_tier as tier, business_date as tier_reached_on
    from (
        select
            *,
            row_number() over (partition by tenant_id, member_id order by recorded_at desc, change_id desc) as latest
        from {{ ref('stg_cdp__member_tier_changes') }}
        where business_date <= {{ shared.cdp_as_of_date() }}
    ) as changes
    where latest = 1
),

balances as (
    select tenant_id, member_id, balance_after as points_balance
    from (
        select
            *,
            row_number() over (partition by tenant_id, member_id order by entry_id desc) as latest
        from {{ ref('stg_cdp__point_entries') }}
        where business_date <= {{ shared.cdp_as_of_date() }}
    ) as entries
    where latest = 1
)

select
    coalesce(tiers.tenant_id, balances.tenant_id) as tenant_id,
    coalesce(tiers.member_id, balances.member_id) as member_id,
    tiers.tier,
    tiers.tier_reached_on,
    balances.points_balance
from tiers
full join balances
    on balances.tenant_id = tiers.tenant_id and balances.member_id = tiers.member_id
