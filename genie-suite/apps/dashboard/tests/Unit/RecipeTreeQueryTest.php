<?php

use App\Models\Tenant;
use App\Services\Menu\RecipeTreeQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetRecipeDimFixtures());

test('recipe tree returns no_recipe when product has no active recipe', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    expect($tree['resolution'])->toBe('no_recipe')
        ->and($tree['idealUnitCost'])->toBeNull()
        ->and($tree['issues'][0]['code'])->toBe('no_recipe')
        ->and($tree['nodes'])->toHaveCount(1);
});

test('recipe tree returns ambiguous_recipe when multiple active recipes match', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id);
    seedDimRecipe($tenant->id, ['recipe_key' => 'recipe-1', 'recipe_code' => 'item-a']);
    seedDimRecipe($tenant->id, [
        'recipe_key' => 'recipe-2',
        'source_recipe_id' => '2',
        'recipe_code' => 'item-a',
        'recipe_description' => 'Duplicate',
    ]);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    expect($tree['resolution'])->toBe('ambiguous_recipe')
        ->and($tree['idealUnitCost'])->toBeNull()
        ->and($tree['issues'][0]['code'])->toBe('ambiguous_recipe');
});

test('recipe tree returns empty_bom with zero cost when recipe has no components', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id, ['recipe_key' => 'recipe-1']);
    seedDimRecipe($tenant->id);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    expect($tree['resolution'])->toBe('empty_bom')
        ->and($tree['idealUnitCost'])->toBe(0.0)
        ->and($tree['recipeKey'])->toBe('recipe-1')
        ->and($tree['nodes'])->toHaveCount(1)
        ->and($tree['links'])->toBeEmpty();
});

test('recipe tree resolves nested bom with inventory costs', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id, ['recipe_key' => 'recipe-root']);
    seedDimRecipe($tenant->id, [
        'recipe_key' => 'recipe-root',
        'recipe_code' => 'item-a',
        'recipe_description' => 'Root',
    ]);
    seedDimRecipe($tenant->id, [
        'recipe_key' => 'recipe-child',
        'source_recipe_id' => '2',
        'recipe_code' => 'sub-a',
        'recipe_description' => 'Sauce Mix',
    ]);
    seedDimInventoryItem($tenant->id, [
        'inventory_item_key' => 'inv-rice',
        'inventory_name' => 'Rice',
        'cost_per_recipe_uom' => 2,
    ]);
    seedDimInventoryItem($tenant->id, [
        'inventory_item_key' => 'inv-oil',
        'source_inventory_id' => '11',
        'inventory_name' => 'Oil',
        'sku_number' => 'SKU-OIL',
        'cost_per_recipe_uom' => 1,
    ]);
    seedDimRecipeComponent($tenant->id, [
        'recipe_component_key' => 'comp-bom',
        'recipe_key' => 'recipe-root',
        'recipe_ref_type' => 'BOM',
        'child_recipe_key' => 'recipe-child',
        'inventory_item_key' => null,
        'source_recipe_item_id' => '2',
        'recipe_value' => 2,
    ]);
    seedDimRecipeComponent($tenant->id, [
        'recipe_component_key' => 'comp-rice',
        'recipe_key' => 'recipe-root',
        'recipe_ref_type' => 'INVENTORY',
        'inventory_item_key' => 'inv-rice',
        'source_recipe_detail_id' => '2',
        'source_recipe_item_id' => '10',
        'recipe_value' => 1,
    ]);
    seedDimRecipeComponent($tenant->id, [
        'recipe_component_key' => 'comp-oil',
        'recipe_key' => 'recipe-child',
        'recipe_ref_type' => 'INVENTORY',
        'inventory_item_key' => 'inv-oil',
        'source_recipe_detail_id' => '3',
        'source_recipe_id' => '2',
        'source_recipe_item_id' => '11',
        'recipe_value' => 0.5,
    ]);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    // 1*2 (rice) + 2*0.5*1 (oil through BOM) = 3
    expect($tree['resolution'])->toBe('resolved')
        ->and($tree['idealUnitCost'])->toBe(3.0)
        ->and($tree['costComplete'])->toBeTrue()
        ->and($tree['issues'])->toBeEmpty()
        ->and(collect($tree['nodes'])->pluck('kind')->all())->toContain('root', 'bom', 'inventory')
        ->and($tree['links'])->not->toBeEmpty()
        ->and($tree['tree']['kind'])->toBe('root')
        ->and($tree['tree']['children'])->not->toBeEmpty();
});

test('recipe tree marks incomplete when inventory leaf is missing cost', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id, ['recipe_key' => 'recipe-1']);
    seedDimRecipe($tenant->id);
    seedDimInventoryItem($tenant->id, [
        'inventory_item_key' => 'inv-priced',
        'source_inventory_id' => '9',
        'inventory_name' => 'Rice',
        'cost_per_recipe_uom' => 2,
    ]);
    seedDimInventoryItem($tenant->id, [
        'inventory_item_key' => 'inv-1',
        'cost_per_recipe_uom' => null,
    ]);
    seedDimRecipeComponent($tenant->id, [
        'recipe_component_key' => 'comp-priced',
        'inventory_item_key' => 'inv-priced',
        'source_recipe_detail_id' => '9',
        'source_recipe_item_id' => '9',
        'recipe_value' => 1,
    ]);
    seedDimRecipeComponent($tenant->id, [
        'inventory_item_key' => 'inv-1',
        'source_recipe_detail_id' => '10',
        'source_recipe_item_id' => '10',
        'recipe_value' => 1,
    ]);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    expect($tree['resolution'])->toBe('incomplete')
        ->and($tree['costComplete'])->toBeFalse()
        ->and($tree['idealUnitCost'])->toBe(2.0)
        ->and($tree['issues'][0]['code'])->toBe('missing_cost')
        ->and($tree['issues'][0]['message'])->toContain('RecipeDetailID')
        ->and($tree['issues'][0]['message'])->toContain('RecipeItemID')
        ->and($tree['tree']['children'])->not->toBeEmpty()
        ->and(collect($tree['nodes'])->firstWhere('status', 'missing_cost')['sourceRecipeItemId'])->toBe('10');
});

test('recipe tree marks incomplete when nested recipe has no components', function () {
    $tenant = Tenant::factory()->create();
    seedDimProduct($tenant->id, ['recipe_key' => 'recipe-root']);
    seedDimRecipe($tenant->id, [
        'recipe_key' => 'recipe-root',
        'recipe_code' => 'item-a',
    ]);
    seedDimRecipe($tenant->id, [
        'recipe_key' => 'recipe-empty',
        'source_recipe_id' => '2',
        'recipe_code' => 'sub-empty',
        'recipe_description' => 'Empty Nest',
    ]);
    seedDimRecipeComponent($tenant->id, [
        'recipe_component_key' => 'comp-bom',
        'recipe_key' => 'recipe-root',
        'recipe_ref_type' => 'BOM',
        'child_recipe_key' => 'recipe-empty',
        'inventory_item_key' => null,
        'source_recipe_item_id' => '2',
        'recipe_value' => 1,
    ]);

    $tree = app(RecipeTreeQuery::class)->forProduct('item-a', $tenant->id);

    expect($tree['resolution'])->toBe('incomplete')
        ->and($tree['costComplete'])->toBeFalse()
        ->and($tree['idealUnitCost'])->toBe(0.0)
        ->and($tree['issues'][0]['code'])->toBe('unresolved_nested')
        ->and($tree['issues'][0]['message'])->toContain('RecipeItemID')
        ->and($tree['issues'][0]['message'])->toContain('RecipeDetailID');
});
