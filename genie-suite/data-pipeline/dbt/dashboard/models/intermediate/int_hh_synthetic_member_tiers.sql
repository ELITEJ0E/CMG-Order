{#
  Demo overlay: reconstructed HH membership tier as of each complete member
  order. Trailing 12-month payable spend is mapped to
  dim_hh_loyalty_tiers.equivalent_annual_spend_rm so members promote and
  demote on spend, not on points earned (points_earn_per_rm depends on tier).
  is_synthetic = true — not POS truth. Retire when POS carries tier-change
  history. See HH_EIOS_SEED_SUBSTITUTES.md.
#}

with member_orders as (
    select
        orders.order_key,
        orders.tenant_id,
        orders.data_source_id,
        orders.source_user_id as source_customer_id,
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

spend_window as (
    select
        member_orders.*,
        sum(member_orders.payable_amount) over (
            partition by
                member_orders.data_source_id,
                member_orders.source_customer_id
            order by member_orders.business_date
            range between interval '365 days' preceding and current row
        ) as trailing_12m_spend
    from member_orders
),

qualified as (
    select
        spend_window.order_key,
        spend_window.tenant_id,
        spend_window.data_source_id,
        spend_window.source_customer_id,
        spend_window.member_key,
        spend_window.business_date,
        spend_window.trailing_12m_spend,
        tiers.tier_name as tier,
        tiers.tier_rank,
        tiers.points_earn_per_rm,
        row_number() over (
            partition by spend_window.order_key
            order by tiers.equivalent_annual_spend_rm desc
        ) as pick
    from spend_window
    inner join {{ ref('dim_hh_loyalty_tiers') }} as tiers
        on tiers.tenant_id = spend_window.tenant_id
        and spend_window.trailing_12m_spend >= tiers.equivalent_annual_spend_rm
)

select
    qualified.order_key,
    qualified.tenant_id,
    qualified.data_source_id,
    qualified.source_customer_id,
    qualified.member_key,
    qualified.business_date,
    qualified.trailing_12m_spend,
    qualified.tier,
    qualified.tier_rank,
    qualified.points_earn_per_rm,
    true as is_synthetic
from qualified
where qualified.pick = 1
