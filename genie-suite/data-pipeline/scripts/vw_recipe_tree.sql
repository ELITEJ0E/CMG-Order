-- Postgres port of MSSQL dbo.vwRecipeTreeK for genie_analytics.
-- Source tables: raw_mk_eios (dlt EIOS landing).
--
-- Differences from MSSQL:
--   * Recursive CTE instead of fixed 6-level self-joins (same leaf semantics).
--   * MasterInventoryUOM is not ingested → MasterInventoryUOMCode omitted.
--   * RecipeUOMCost = max active SupplierInventory.CostPerRecipeUOM (ADR-005).
--   * RecipeCost = RecipeValue * RecipeUOMCost.

create or replace view raw_mk_eios.vw_recipe_tree as
with recursive recipe_uom_costs as (
    select
        si."MasterInventoryID",
        max(si."CostPerRecipeUOM") as "RecipeUOMCost"
    from raw_mk_eios."SupplierInventory" as si
    where si."Status" = 'A'
        and si."CostPerRecipeUOM" is not null
    group by si."MasterInventoryID"
),

bom_tree as (
    -- Anchor: first-level components of each active root recipe.
    select
        a."MasterRecipeType",
        a."MasterRecipeCode",
        a."MasterRecipeDesc",
        a."MasterRecipeID" as root_recipe_id,
        a."MasterRecipeID" as parent_recipe_id,
        b."RecipeItemID" as component_id,
        b."RecipeRefType",
        b."RecipeValue"::numeric as "RecipeValue",
        b."ChannelsValidity",
        array[a."MasterRecipeID"]::bigint[] as path,
        1 as depth
    from raw_mk_eios."MasterRecipe" as a
    inner join raw_mk_eios."MasterRecipeDetail" as b
        on b."MasterRecipeID" = a."MasterRecipeID"
        and b."Status" = 'A'
    where a."Status" = 'A'

    union all

    -- Recurse into nested BOM components; stop at INVENTORY leaves / cycles.
    select
        tree."MasterRecipeType",
        tree."MasterRecipeCode",
        tree."MasterRecipeDesc",
        tree.root_recipe_id,
        tree.component_id as parent_recipe_id,
        child."RecipeItemID" as component_id,
        child."RecipeRefType",
        (tree."RecipeValue" * child."RecipeValue")::numeric as "RecipeValue",
        child."ChannelsValidity",
        (tree.path || tree.component_id)::bigint[] as path,
        tree.depth + 1 as depth
    from bom_tree as tree
    inner join raw_mk_eios."MasterRecipeDetail" as child
        on child."MasterRecipeID" = tree.component_id
        and child."Status" = 'A'
    where tree."RecipeRefType" is distinct from 'INVENTORY'
        and not (tree.component_id = any (tree.path))
        and tree.depth < 50
)

select distinct
    tree."MasterRecipeType",
    tree."MasterRecipeCode",
    tree."MasterRecipeDesc",
    tree.parent_recipe_id as "RecipeItemID",
    rcp."MasterRecipeCode" as "ParentRecipeCode",
    tree."RecipeRefType",
    inv."SKUNumber",
    inv."MasterInventoryName",
    tree."RecipeValue",
    tree."ChannelsValidity",
    costs."RecipeUOMCost",
    tree."RecipeValue" * costs."RecipeUOMCost" as "RecipeCost"
from bom_tree as tree
inner join raw_mk_eios."MasterInventory" as inv
    on inv."MasterInventoryID" = tree.component_id
    and inv."Status" = 'A'
left join recipe_uom_costs as costs
    on costs."MasterInventoryID" = inv."MasterInventoryID"
left join raw_mk_eios."MasterRecipe" as rcp
    on rcp."MasterRecipeID" = tree.parent_recipe_id
where tree."RecipeRefType" = 'INVENTORY';
