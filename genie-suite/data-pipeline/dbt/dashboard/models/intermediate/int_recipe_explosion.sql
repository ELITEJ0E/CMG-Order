with recursive active_components as (
    select
        components.recipe_key,
        components.inventory_item_key,
        components.child_recipe_key,
        components.recipe_value
    from {{ ref('dim_recipe_components') }} as components
    where upper(trim(coalesce(components.component_status, ''))) = 'A'
),

bom_tree as (
    select
        components.recipe_key as root_recipe_key,
        components.recipe_key,
        components.inventory_item_key,
        components.child_recipe_key,
        components.recipe_value as exploded_recipe_value,
        false as hit_cycle,
        array[components.recipe_key] as path,
        1 as depth
    from active_components as components

    union all

    select
        tree.root_recipe_key,
        child.recipe_key,
        child.inventory_item_key,
        child.child_recipe_key,
        tree.exploded_recipe_value * child.recipe_value as exploded_recipe_value,
        child.recipe_key = any (tree.path) as hit_cycle,
        tree.path || child.recipe_key as path,
        tree.depth + 1 as depth
    from bom_tree as tree
    inner join active_components as child
        on child.recipe_key = tree.child_recipe_key
    where tree.child_recipe_key is not null
        and not tree.hit_cycle
        and tree.depth < 50
),

terminals as (
    -- Inventory leaves and unknown refs (neither inventory nor nested recipe).
    select
        tree.root_recipe_key,
        tree.inventory_item_key,
        tree.exploded_recipe_value,
        tree.hit_cycle,
        false as dangling_nested
    from bom_tree as tree
    where tree.child_recipe_key is null

    union all

    -- Nested recipe refs that resolve to no active components.
    select
        tree.root_recipe_key,
        cast(null as text) as inventory_item_key,
        tree.exploded_recipe_value,
        tree.hit_cycle,
        true as dangling_nested
    from bom_tree as tree
    where tree.child_recipe_key is not null
        and not tree.hit_cycle
        and not exists (
            select 1
            from active_components as child
            where child.recipe_key = tree.child_recipe_key
        )

    union all

    -- Cycle stops: treat as incomplete rather than dropping the branch.
    select
        tree.root_recipe_key,
        cast(null as text) as inventory_item_key,
        tree.exploded_recipe_value,
        true as hit_cycle,
        false as dangling_nested
    from bom_tree as tree
    where tree.hit_cycle

    union all

    -- Depth cap: unexpanded nested refs beyond the limit are incomplete.
    select
        tree.root_recipe_key,
        cast(null as text) as inventory_item_key,
        tree.exploded_recipe_value,
        false as hit_cycle,
        true as dangling_nested
    from bom_tree as tree
    where tree.child_recipe_key is not null
        and not tree.hit_cycle
        and tree.depth >= 50

    union all

    -- Depth cap: unexpanded nested refs beyond the limit are incomplete.
    select
        tree.root_recipe_key,
        cast(null as text) as inventory_item_key,
        tree.exploded_recipe_value,
        false as hit_cycle,
        true as dangling_nested
    from bom_tree as tree
    where tree.child_recipe_key is not null
        and not tree.hit_cycle
        and tree.depth >= 50
)

select
    terminals.root_recipe_key as recipe_key,
    terminals.inventory_item_key,
    sum(terminals.exploded_recipe_value) as exploded_recipe_value,
    bool_or(
        terminals.hit_cycle
        or terminals.dangling_nested
        or terminals.inventory_item_key is null
    ) as is_incomplete
from terminals
group by terminals.root_recipe_key, terminals.inventory_item_key
