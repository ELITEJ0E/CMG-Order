<?php

use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's menu: categories, items with their modifier groups, and the groups with their options, all the
 * Tenant's. Records are deactivated, never deleted.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

/** A modifier group with options, made through the API; answers its JSON. */
function modifierGroup(array $group = [], array $options = [['code' => 'O1', 'name' => 'Regular', 'price' => 0, 'is_default' => true], ['code' => 'O2', 'name' => 'Large', 'price' => 200]], int $tenantId = 3): array
{
    $created = admin('POST', 'modifier-groups', [...['code' => 'MOD-005', 'name' => 'Size', 'full_name' => 'Drink Size', 'min' => 1, 'max' => 1, 'slot' => 1], ...$group], $tenantId)->assertCreated()->json();

    foreach ($options as $option) {
        admin('POST', "modifier-groups/{$created['id']}/options", $option, $tenantId)->assertCreated();
    }

    return admin('GET', "modifier-groups/{$created['id']}", tenantId: $tenantId)->assertOk()->json();
}

test('the Back Office keeps categories in its order, and deactivates them', function () {
    $burgers = admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers', 'group' => 'Core menu', 'sort' => 2])
        ->assertCreated()
        ->assertJson(['code' => 'BURGERS', 'name' => 'Burgers', 'group' => 'Core menu', 'sort' => 2, 'active' => true])
        ->json();
    admin('POST', 'categories', ['code' => 'COMBOS', 'name' => 'Combo Meals', 'sort' => 1])->assertCreated()->assertJsonPath('group', null);

    admin('GET', 'categories')->assertOk()->assertJsonPath('data.*.code', ['COMBOS', 'BURGERS']);
    admin('PATCH', "categories/{$burgers['id']}", ['name' => 'Burgers & Wraps', 'group' => null])->assertOk()->assertJson(['name' => 'Burgers & Wraps', 'group' => null, 'code' => 'BURGERS']);
    admin('DELETE', "categories/{$burgers['id']}")->assertOk()->assertJsonPath('active', false);
    admin('GET', "categories/{$burgers['id']}")->assertOk()->assertJsonPath('active', false);
    admin('PATCH', "categories/{$burgers['id']}", ['active' => true])->assertOk()->assertJsonPath('active', true);
});

test('a category is refused without a name, with a code used already or not a code', function (array $body, string $field) {
    admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'])->assertCreated();

    assertProblem(admin('POST', 'categories', $body), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'no name' => [['code' => 'SIDES'], 'name'],
    'a code used already' => [['code' => 'BURGERS', 'name' => 'Again'], 'code'],
    'lower case' => [['code' => 'sides', 'name' => 'Sides'], 'code'],
    'a space' => [['code' => 'COLD DRINKS', 'name' => 'Cold'], 'code'],
]);

test('the Back Office creates an item with its modifier groups, each with its own defaults or the group\'s', function () {
    $category = admin('POST', 'categories', ['code' => 'COMBOS', 'name' => 'Combo Meals'])->json();
    $drinks = modifierGroup(['code' => 'MOD-021', 'name' => '4 drinks', 'full_name' => 'Feast drinks', 'min' => 4, 'max' => 4, 'slot' => 3], [
        ['code' => 'COKE', 'name' => 'Coca-Cola', 'price' => 0, 'takes_quantity' => true],
        ['code' => 'TEA', 'name' => 'Iced Lemon Tea', 'price' => 0, 'takes_quantity' => true],
    ]);
    $size = modifierGroup();

    $item = admin('POST', 'items', [
        'code' => 'COM-005',
        'category_id' => $category['id'],
        'name' => 'Family Feast',
        'price' => 9710,
        'daypart' => ['name' => 'Dinner', 'starts' => '17:00', 'ends' => '02:00'],
        'badge' => 'new',
        'combo_contents' => ['Pepperoni Pizza', 'Classic Beef Burger'],
        'modifier_groups' => [
            ['modifier_group_id' => $drinks['id'], 'required' => true, 'default_options' => [
                ['option_id' => $drinks['options'][0]['id'], 'quantity' => 2],
                ['option_id' => $drinks['options'][1]['id'], 'quantity' => 2],
            ]],
            ['modifier_group_id' => $size['id']],
        ],
    ])->assertCreated()->json();

    expect($item)->toMatchArray([
        'code' => 'COM-005',
        'price' => 9710,
        'subcategory' => null,
        'station' => null,
        'daypart' => ['name' => 'Dinner', 'starts' => '17:00', 'ends' => '02:00'],
        'badge' => 'new',
        'active' => true,
        'modifier_groups' => [
            ['modifier_group_id' => $drinks['id'], 'required' => true, 'default_options' => [
                ['option_id' => $drinks['options'][0]['id'], 'quantity' => 2],
                ['option_id' => $drinks['options'][1]['id'], 'quantity' => 2],
            ]],
            ['modifier_group_id' => $size['id'], 'required' => false, 'default_options' => null],
        ],
    ]);

    admin('PATCH', "items/{$item['id']}", ['price' => 9900, 'daypart' => null, 'badge' => null])
        ->assertOk()
        ->assertJson(['price' => 9900, 'daypart' => null, 'badge' => null])
        ->assertJsonCount(2, 'modifier_groups');
    admin('PATCH', "items/{$item['id']}", ['modifier_groups' => [['modifier_group_id' => $size['id'], 'required' => true]]])
        ->assertOk()
        ->assertJsonPath('modifier_groups', [['modifier_group_id' => $size['id'], 'required' => true, 'default_options' => null]]);
    admin('GET', 'items')->assertOk()->assertJsonPath('data.*.code', ['COM-005']);
    admin('DELETE', "items/{$item['id']}")->assertOk()->assertJsonPath('active', false);
});

test('an item is refused with defaults its group does not allow', function (Closure $links) {
    $category = admin('POST', 'categories', ['code' => 'COMBOS', 'name' => 'Combo Meals'])->json();
    $size = modifierGroup();
    $other = modifierGroup(['code' => 'MOD-006', 'name' => 'Ice', 'full_name' => 'Ice Level']);

    assertProblem(admin('POST', 'items', ['code' => 'DRK-001', 'category_id' => $category['id'], 'name' => 'Cola', 'price' => 500, 'modifier_groups' => $links($size, $other)]), 422, 'validation_failed')
        ->assertJsonValidationErrors('modifier_groups.0.default_options');
})->with([
    'another group\'s option' => [fn (array $size, array $other) => [['modifier_group_id' => $size['id'], 'default_options' => [['option_id' => $other['options'][0]['id']]]]]],
    'more than the max' => [fn (array $size) => [['modifier_group_id' => $size['id'], 'default_options' => [['option_id' => $size['options'][0]['id']], ['option_id' => $size['options'][1]['id']]]]]],
    'a quantity on an option without one' => [fn (array $size) => [['modifier_group_id' => $size['id'], 'default_options' => [['option_id' => $size['options'][0]['id'], 'quantity' => 2]]]]],
]);

test('an item is refused with a category, a group or a field that is not right', function (Closure $body, string $field) {
    $category = admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'])->json();
    $theirs = admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'], 4)->json();
    $size = modifierGroup();

    assertProblem(admin('POST', 'items', [
        'code' => 'BUR-001', 'category_id' => $category['id'], 'name' => 'Classic', 'price' => 1720,
        ...$body($theirs, $size),
    ]), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'another Tenant\'s category' => [fn (array $theirs) => ['category_id' => $theirs['id']], 'category_id'],
    'a negative price' => [fn () => ['price' => -1], 'price'],
    'a price in ringgit' => [fn () => ['price' => 17.2], 'price'],
    'an unknown badge' => [fn () => ['badge' => 'hot'], 'badge'],
    'a daypart without its end' => [fn () => ['daypart' => ['name' => 'Breakfast', 'starts' => '07:00']], 'daypart.ends'],
    'a daypart at 25:00' => [fn () => ['daypart' => ['name' => 'Late', 'starts' => '22:00', 'ends' => '25:00']], 'daypart.ends'],
    'a group twice' => [fn (array $theirs, array $size) => ['modifier_groups' => [['modifier_group_id' => $size['id']], ['modifier_group_id' => $size['id']]]], 'modifier_groups.1.modifier_group_id'],
    'an unknown group' => [fn () => ['modifier_groups' => [['modifier_group_id' => '01a25ec0-7292-7272-b64a-a9dd24a6d18b']]], 'modifier_groups.0.modifier_group_id'],
]);

test('the Back Office keeps modifier groups and their options, and deactivates either', function () {
    $group = modifierGroup();

    expect($group)->toMatchArray(['code' => 'MOD-005', 'min' => 1, 'max' => 1, 'slot' => 1, 'takeaway_only' => false, 'active' => true])
        ->and($group['options'])->sequence(
            fn ($option) => $option->toMatchArray(['code' => 'O1', 'name' => 'Regular', 'price' => 0, 'is_default' => true, 'takes_quantity' => false, 'sort' => 1]),
            fn ($option) => $option->toMatchArray(['code' => 'O2', 'name' => 'Large', 'price' => 200, 'is_default' => false, 'sort' => 2]),
        );

    admin('PATCH', "modifier-groups/{$group['id']}", ['max' => 2])->assertOk()->assertJsonPath('max', 2);
    assertProblem(admin('PATCH', "modifier-groups/{$group['id']}", ['min' => 3]), 422, 'validation_failed')->assertJsonValidationErrors('min');
    admin('PATCH', "modifier-groups/{$group['id']}/options/{$group['options'][1]['id']}", ['price' => 250, 'takes_quantity' => true])
        ->assertOk()
        ->assertJson(['price' => 250, 'takes_quantity' => true]);
    admin('DELETE', "modifier-groups/{$group['id']}/options/{$group['options'][0]['id']}")->assertOk()->assertJsonPath('active', false);
    admin('GET', "modifier-groups/{$group['id']}/options")->assertOk()->assertJsonPath('data.*.active', [false, true]);
    admin('DELETE', "modifier-groups/{$group['id']}")->assertOk()->assertJsonPath('active', false);
    admin('GET', 'modifier-groups')->assertOk()->assertJsonPath('data.0.options.1.price', 250);
});

test('a modifier group is refused with limits that do not make sense', function (array $body, string $field) {
    assertProblem(admin('POST', 'modifier-groups', [...['code' => 'MOD-001', 'name' => 'Cheese', 'full_name' => 'Cheese Options', 'min' => 0, 'max' => 2, 'slot' => 4], ...$body]), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'max under min' => [['min' => 3, 'max' => 2], 'max'],
    'max 0' => [['max' => 0], 'max'],
    'slot 5' => [['slot' => 5], 'slot'],
    'no full name' => [['full_name' => null], 'full_name'],
]);

test('an option code is used once in its group, and may be used again in another', function () {
    $size = modifierGroup();
    $ice = modifierGroup(['code' => 'MOD-006', 'name' => 'Ice', 'full_name' => 'Ice Level'], []);

    assertProblem(admin('POST', "modifier-groups/{$size['id']}/options", ['code' => 'O1', 'name' => 'Again', 'price' => 0]), 422, 'validation_failed')
        ->assertJsonValidationErrors('code');
    admin('POST', "modifier-groups/{$ice['id']}/options", ['code' => 'O1', 'name' => 'No Ice', 'price' => 0])->assertCreated();
});

test('an option is reached only through its own group', function () {
    $size = modifierGroup();
    $ice = modifierGroup(['code' => 'MOD-006', 'name' => 'Ice', 'full_name' => 'Ice Level']);

    assertProblem(admin('PATCH', "modifier-groups/{$ice['id']}/options/{$size['options'][0]['id']}", ['price' => 100]), 404, 'not_found');
    assertProblem(admin('DELETE', "modifier-groups/{$ice['id']}/options/{$size['options'][0]['id']}"), 404, 'not_found');
});

test('a Tenant never sees or changes another Tenant\'s menu', function () {
    $category = admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'], 4)->json();
    $group = modifierGroup(tenantId: 4);

    admin('GET', 'categories')->assertOk()->assertJsonPath('data', []);
    admin('GET', 'modifier-groups')->assertOk()->assertJsonPath('data', []);
    assertProblem(admin('GET', "categories/{$category['id']}"), 404, 'not_found');
    assertProblem(admin('PATCH', "modifier-groups/{$group['id']}", ['name' => 'Mine']), 404, 'not_found');
    assertProblem(admin('DELETE', "modifier-groups/{$group['id']}/options/{$group['options'][0]['id']}"), 404, 'not_found');
    admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'])->assertCreated();
});
