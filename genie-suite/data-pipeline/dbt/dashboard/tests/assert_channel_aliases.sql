-- The channel aliases the Dashboard reads (the Members funnel's App Users, the channel charts' labels): Genie's and
-- Hungry House's Mini Program is mobile_web, EIOS's own stays mobile, both "Mini Program"; Genie's app is app,
-- "Mobile App". Each of Hungry House's seven channels and three order types has the same alias from genie (the Hungry
-- House Demo) as from EIOS, so a chart names it alike for both. And every alias the genie maps can give has a label,
-- so a new Genie value can't show as 'Unknown'. A row is a missing or wrong mapping.
with expected (seed, map_type, source_value, mapped_value) as (
    values
        ('hh', 'channel', 'Mini Program', 'mobile_web'),
        ('eios', 'channel', 'MOBILE', 'mobile'),
        ('display', 'channel', 'mobile', 'Mini Program'),
        ('display', 'channel', 'mobile_web', 'Mini Program'),
        ('display', 'channel', 'app', 'Mobile App')
),

actual as (
    select 'hh' as seed, map_type, source_value, mapped_value from {{ ref('seed_eios_hh_value_maps') }}
    union all
    select 'eios', map_type, source_value, mapped_value from {{ ref('seed_eios_value_maps') }}
    union all
    select 'display', map_type, alias, display_value from {{ ref('seed_eios_value_displays') }}
),

genie (map_type, source_value, alias) as (
    values
    {%- for map_type, aliases in genie_value_maps().items() %}
        {%- set last_map = loop.last %}
        {%- for source_value, alias in aliases.items() %}
        ('{{ map_type }}', '{{ source_value }}', '{{ alias }}'){{ ',' if not (last_map and loop.last) }}
        {%- endfor %}
    {%- endfor %}
),

-- EIOS's name for each value beside Genie's (data-pipeline/eios_hh/archetype.py maps the same pairs, by EIOS's IDs).
hungry_house (map_type, eios_value, genie_value) as (
    values
        ('channel', 'POS', 'pos'),
        ('channel', 'BYOD', 'qr'),
        ('channel', 'Kiosk', 'kiosk'),
        ('channel', 'Mini Program', 'mini_program'),
        ('channel', 'GrabFood', 'grabfood'),
        ('channel', 'ShopeeFood', 'shopeefood'),
        ('channel', 'FoodPanda', 'foodpanda'),
        ('order_type', 'Dine-in', 'dine_in'),
        ('order_type', 'Takeaway', 'takeaway'),
        ('order_type', 'Delivery', 'delivery')
)

select expected.seed, expected.source_value, expected.mapped_value, 'missing' as problem
from expected
left join actual
    on actual.seed = expected.seed
    and actual.map_type = expected.map_type
    and actual.source_value = expected.source_value
    and actual.mapped_value = expected.mapped_value
where actual.seed is null

union all

select 'genie', hungry_house.genie_value, eios.mapped_value, 'not the alias EIOS''s ' || hungry_house.eios_value || ' has'
from hungry_house
left join actual as eios
    on eios.seed = 'hh'
    and eios.map_type = hungry_house.map_type
    and eios.source_value = hungry_house.eios_value
left join genie
    on genie.map_type = hungry_house.map_type
    and genie.source_value = hungry_house.genie_value
where eios.mapped_value is null
    or genie.alias is distinct from eios.mapped_value

union all

select 'genie', genie.source_value, genie.alias, 'no display label'
from genie
where not exists (
    select 1 from {{ ref('seed_eios_value_displays') }} as displays
    where displays.map_type = genie.map_type and displays.alias = genie.alias
)
