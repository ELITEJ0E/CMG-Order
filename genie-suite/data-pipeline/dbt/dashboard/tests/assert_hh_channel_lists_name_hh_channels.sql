-- Hungry House's campaign, reward and tier rules list channels as the aliases its orders map to
-- (seed_eios_hh_value_maps), and the synthetic campaign attribution and points match an order's alias against those
-- lists. An alias the map can't give (e.g. mobile, after the Mini Program moved to mobile_web) would silently match no
-- order: each row is such an alias. The segments' typical_channels is descriptive (it names email and push), so it is
-- not held here.
with lists as (
    select 'seed_eios_hh_promo_campaigns' as seed, campaign_code as code, eligible_channels as channels
    from {{ ref('seed_eios_hh_promo_campaigns') }}
    union all
    select 'seed_eios_hh_loyalty_rewards', reward_code, redemption_channels
    from {{ ref('seed_eios_hh_loyalty_rewards') }}
    union all
    select 'seed_eios_hh_loyalty_tiers', tier_name, enrolment_channels
    from {{ ref('seed_eios_hh_loyalty_tiers') }}
),

aliases as (
    select lists.seed, lists.code, alias
    from lists
    cross join lateral unnest(string_to_array(lists.channels, '|')) as alias
    where alias <> ''
)

select aliases.seed, aliases.code, aliases.alias
from aliases
where not exists (
    select 1 from {{ ref('seed_eios_hh_value_maps') }} as value_map
    where value_map.map_type = 'channel' and value_map.mapped_value = aliases.alias
)
