{#
  Demo overlay: synthetic per-order loyalty points for HH. Earn from
  int_hh_synthetic_member_tiers (trailing 12-month spend →
  dim_hh_loyalty_tiers.points_earn_per_rm as of that order); redeem from
  dim_hh_loyalty_rewards.points_price with as-of tier/channel eligibility.
  Deterministic ~5% redeem rate via hashtext; running balance never negative
  (recursive walk per member). Retire when POS carries earn/redeem + order_id.
  See HH_EIOS_SEED_SUBSTITUTES.md. is_synthetic = true — not POS truth.
#}
with recursive hh_member_orders as (
    select
        orders.order_key,
        orders.tenant_id,
        orders.data_source_id,
        orders.ingested_at,
        orders.source_order_id,
        orders.source_user_id as source_customer_id,
        {{ dbt_utils.generate_surrogate_key([
            'orders.data_source_id',
            'orders.source_user_id'
        ]) }} as member_key,
        orders.outlet_key,
        orders.business_date,
        orders.ordered_at,
        orders.channel,
        greatest(
            coalesce(orders.gross_amount, 0) - coalesce(orders.discount_amount, 0),
            0
        ) as payable_amount,
        as_of.points_earn_per_rm,
        as_of.tier_rank,
        as_of.tier as tier_name,
        floor(
            greatest(
                coalesce(orders.gross_amount, 0) - coalesce(orders.discount_amount, 0),
                0
            ) * coalesce(as_of.points_earn_per_rm, 0)
        )::bigint as base_points,
        extract(isodow from orders.business_date) in (6, 7) as is_weekend
    from {{ ref('fct_orders') }} as orders
    inner join {{ ref('stg_eios_hh_customers') }} as customers
        on customers.data_source_id = orders.data_source_id
        and cast(customers.customer_id as text) = orders.source_user_id
    inner join {{ ref('int_hh_synthetic_member_tiers') }} as as_of
        on as_of.order_key = orders.order_key
    where {{ is_complete_order('orders.order_status') }}
        and orders.source_user_id not in ('0', '0.0')
),

member_orders_enriched as (
    select
        hh_member_orders.*,
        case
            when hh_member_orders.is_weekend
                then hh_member_orders.base_points * 2
            else hh_member_orders.base_points
        end as points_collected,
        case
            when hh_member_orders.is_weekend then 'RWD-012'
        end as earn_boost_reward_code
    from hh_member_orders
),

numbered_orders as (
    select
        member_orders_enriched.*,
        row_number() over (
            partition by member_orders_enriched.member_key
            order by member_orders_enriched.ordered_at, member_orders_enriched.order_key
        ) as member_order_seq
    from member_orders_enriched
),

{#
  The reward an order redeems, if it is one of the ~5% that redeem: one pick
  per order among the rewards its tier and channel may use. A lateral lookup,
  not a ranked join of every order to its rewards: Postgres estimates each CTE
  here at one row, so it ran that join as a nested loop that re-ranked the
  candidates once per order: 245M rows compared for HH's 70k member orders,
  and the walk took 109 s (5 s this way, same rows; 2026-12-14). reward_code
  breaks a tie in the hash, which row_number() left to chance.
#}
numbered_with_redeem as (
    select
        numbered_orders.*,
        redeem_pick.reward_code as redeem_reward_code,
        redeem_pick.points_price as redeem_points_price
    from numbered_orders
    left join lateral (
        select
            rewards.reward_code,
            rewards.points_price
        from {{ ref('dim_hh_loyalty_rewards') }} as rewards
        where abs(hashtext(numbered_orders.source_order_id || 'loyalty_redeem')) % 100 < 5
            and rewards.tenant_id = numbered_orders.tenant_id
            and rewards.points_price > 0
            and rewards.reward_type = 'Points Redemption'
            and (
                rewards.eligible_tiers = 'All Members'
                or (
                    lower(rewards.eligible_tiers) = 'bronze'
                    and lower(numbered_orders.tier_name) = 'bronze'
                )
                or (
                    rewards.eligible_tiers = 'Bronze+'
                    and numbered_orders.tier_rank >= 1
                )
                or (
                    rewards.eligible_tiers = 'Silver+'
                    and numbered_orders.tier_rank >= 2
                )
                or (
                    rewards.eligible_tiers = 'Gold+'
                    and numbered_orders.tier_rank >= 3
                )
                or (
                    lower(rewards.eligible_tiers) = 'platinum'
                    and lower(numbered_orders.tier_name) = 'platinum'
                )
            )
            and position(
                '|' || numbered_orders.channel || '|'
                in '|' || rewards.redemption_channels || '|'
            ) > 0
        order by
            abs(hashtext(numbered_orders.source_order_id || rewards.reward_code)),
            rewards.reward_code
        limit 1
    ) as redeem_pick on true
),

ledger_walk as (
    select
        numbered_with_redeem.order_key,
        numbered_with_redeem.tenant_id,
        numbered_with_redeem.data_source_id,
        numbered_with_redeem.ingested_at,
        numbered_with_redeem.source_order_id,
        numbered_with_redeem.source_customer_id,
        numbered_with_redeem.member_key,
        numbered_with_redeem.outlet_key,
        numbered_with_redeem.business_date,
        numbered_with_redeem.ordered_at,
        numbered_with_redeem.channel,
        numbered_with_redeem.payable_amount,
        numbered_with_redeem.points_earn_per_rm,
        numbered_with_redeem.tier_rank,
        numbered_with_redeem.tier_name,
        numbered_with_redeem.base_points,
        numbered_with_redeem.is_weekend,
        numbered_with_redeem.points_collected,
        numbered_with_redeem.earn_boost_reward_code,
        numbered_with_redeem.member_order_seq,
        numbered_with_redeem.redeem_reward_code,
        numbered_with_redeem.redeem_points_price,
        case
            when numbered_with_redeem.redeem_reward_code is not null
                and numbered_with_redeem.points_collected >= numbered_with_redeem.redeem_points_price
                then numbered_with_redeem.redeem_points_price
            else 0
        end as points_redeemed,
        case
            when numbered_with_redeem.redeem_reward_code is not null
                and numbered_with_redeem.points_collected >= numbered_with_redeem.redeem_points_price
                then numbered_with_redeem.redeem_reward_code
        end as redeem_reward_code_final,
        numbered_with_redeem.points_collected
        - case
            when numbered_with_redeem.redeem_reward_code is not null
                and numbered_with_redeem.points_collected >= numbered_with_redeem.redeem_points_price
                then numbered_with_redeem.redeem_points_price
            else 0
        end as running_balance
    from numbered_with_redeem
    where numbered_with_redeem.member_order_seq = 1

    union all

    select
        next_order.order_key,
        next_order.tenant_id,
        next_order.data_source_id,
        next_order.ingested_at,
        next_order.source_order_id,
        next_order.source_customer_id,
        next_order.member_key,
        next_order.outlet_key,
        next_order.business_date,
        next_order.ordered_at,
        next_order.channel,
        next_order.payable_amount,
        next_order.points_earn_per_rm,
        next_order.tier_rank,
        next_order.tier_name,
        next_order.base_points,
        next_order.is_weekend,
        next_order.points_collected,
        next_order.earn_boost_reward_code,
        next_order.member_order_seq,
        next_order.redeem_reward_code,
        next_order.redeem_points_price,
        case
            when next_order.redeem_reward_code is not null
                and ledger_walk.running_balance + next_order.points_collected >= next_order.redeem_points_price
                then next_order.redeem_points_price
            else 0
        end as points_redeemed,
        case
            when next_order.redeem_reward_code is not null
                and ledger_walk.running_balance + next_order.points_collected >= next_order.redeem_points_price
                then next_order.redeem_reward_code
        end as redeem_reward_code_final,
        ledger_walk.running_balance
        + next_order.points_collected
        - case
            when next_order.redeem_reward_code is not null
                and ledger_walk.running_balance + next_order.points_collected >= next_order.redeem_points_price
                then next_order.redeem_points_price
            else 0
        end as running_balance
    from ledger_walk
    inner join numbered_with_redeem as next_order
        on next_order.member_key = ledger_walk.member_key
        and next_order.member_order_seq = ledger_walk.member_order_seq + 1
)

select
    ledger_walk.order_key,
    ledger_walk.tenant_id,
    ledger_walk.data_source_id,
    ledger_walk.ingested_at,
    ledger_walk.source_order_id,
    ledger_walk.source_customer_id,
    ledger_walk.member_key,
    ledger_walk.outlet_key,
    ledger_walk.business_date,
    ledger_walk.ordered_at,
    ledger_walk.points_collected,
    ledger_walk.points_redeemed,
    ledger_walk.earn_boost_reward_code,
    ledger_walk.redeem_reward_code_final as redeem_reward_code,
    coalesce(
        ledger_walk.redeem_reward_code_final,
        ledger_walk.earn_boost_reward_code
    ) as reward_code,
    true as is_synthetic,
    current_timestamp as refreshed_at
from ledger_walk
where ledger_walk.points_collected > 0
    or ledger_walk.points_redeemed > 0
