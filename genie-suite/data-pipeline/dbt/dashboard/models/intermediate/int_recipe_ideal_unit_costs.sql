select
    explosion.recipe_key,
    coalesce(
        sum(
            case
                when not explosion.is_incomplete
                    and explosion.inventory_item_key is not null
                    and inventory.cost_per_recipe_uom is not null
                then explosion.exploded_recipe_value * inventory.cost_per_recipe_uom
            end
        ),
        0
    ) as ideal_unit_cost,
    bool_and(
        not explosion.is_incomplete
        and explosion.inventory_item_key is not null
        and inventory.cost_per_recipe_uom is not null
    ) as ideal_cost_complete
from {{ ref('br_recipe_inventory') }} as explosion
left join {{ ref('dim_inventory_items') }} as inventory
    on inventory.inventory_item_key = explosion.inventory_item_key
group by explosion.recipe_key
