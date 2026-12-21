-- Every item-backed reward must resolve to a row on the Ideal Unit Cost book.
select
    rewards.reward_code,
    rewards.cost_item_code
from {{ ref('seed_eios_hh_loyalty_rewards') }} as rewards
left join {{ ref('seed_eios_hh_item_unit_costs') }} as book
    on book.item_code = rewards.cost_item_code
    and book.effective_to is null
where rewards.cost_basis = 'item_unit_cost'
    and book.item_code is null
