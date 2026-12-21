<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function seedMenuCatalogueFixtures(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    seedMonthlyMenuRows($tenantId, [
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'item-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 50,
            'gross_amount' => 500,
            'ideal_food_cost' => 200,
            'gross_profit' => 300,
            'gross_margin_pct' => 0.6,
        ],
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'item-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 20,
            'gross_amount' => 80,
            'ideal_food_cost' => 20,
            'gross_profit' => 60,
            'gross_margin_pct' => 0.75,
        ],
    ]);

    seedMonthlyMenuSubCategoryRows($tenantId, [
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'subcategory' => 'Rice Bowls',
            'quantity' => 50,
            'gross_amount' => 500,
            'gross_profit' => 300,
        ],
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'subcategory' => 'Hot Drinks',
            'quantity' => 20,
            'gross_amount' => 80,
            'gross_profit' => 60,
        ],
    ]);

    seedDimProduct($tenantId, [
        'product_key' => 'prod-item-a',
        'source_product_code' => 'item-a',
        'source_product_subcategory' => 'Rice Bowls',
        'source_product_category' => 'Rice',
        'product_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
    ]);
    seedDimProduct($tenantId, [
        'product_key' => 'prod-item-b',
        'source_product_code' => 'item-b',
        'source_product_subcategory' => 'Hot Drinks',
        'source_product_category' => 'Drinks',
        'product_name' => 'Teh Tarik',
        'category_name' => 'Drinks',
    ]);
}

test('all items carries every item, category and sub-category, By Category by default', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMenuCatalogueFixtures($tenant->id);

    $this->actingAs($user)
        ->get(route('menu.items.index', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/AllItemsView')
            ->where('view', 'category')
            ->where('search', '')
            ->has('items', 2)
            ->where('items.0.key', 'item-a')
            ->where('items.0.category', 'Rice')
            ->where('items.0.subcategory', 'Rice Bowls')
            ->where('items.0.netSales', 500)
            // 50 of the menu's 70 units.
            ->where('items.0.unitSharePct', fn ($share) => abs($share - 50 / 70 * 100) < 0.0001)
            ->where('items.1.key', 'item-b')
            ->has('categories', 2)
            ->where('categories.0.key', 'Rice')
            ->where('categories.0.itemCount', 1)
            ->where('categories.1.key', 'Drinks')
            ->has('subcategories', 2)
            ->where('subcategories.0.key', '["Rice","Rice Bowls"]')
            ->where('subcategories.0.name', 'Rice Bowls')
            ->where('subcategories.0.category', 'Rice')
            ->where('subcategories.1.category', 'Drinks')
            // Nasi Lemak: 71% of units, RM6 a unit against RM5.14; Teh Tarik
            // neither.
            ->where('groups', ['item-a' => 'star', 'item-b' => 'dog'])
            ->has('filters')
            ->has('filterOptions'));
});

test('all items opens on the view and search in its query, and ignores a view it does not have', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('menu.items.index', [...may2026PeriodQueryParams(), 'view' => 'sub-category', 'q' => '  Rice ']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('view', 'sub-category')
            ->where('search', 'Rice'));

    $this->actingAs($user)
        ->get(route('menu.items.index', [...may2026PeriodQueryParams(), 'view' => 'outlet', 'q' => ['x']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('view', 'category')
            ->where('search', ''));
});

test('all items requires authentication', function () {
    $this->get(route('menu.items.index'))
        ->assertRedirect(route('login'));
});

test('the retired catalogue pages open all items on their category', function () {
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $items = fn (array $query) => route('menu.items.index', [...may2026PeriodQueryParams(), ...$query]);
    $period = '?'.http_build_query(may2026PeriodQueryParams());

    $this->actingAs($user)
        ->get('/menu/categories'.$period)
        ->assertRedirect($items([]));

    $this->actingAs($user)
        ->get('/menu/categories/Rice'.$period)
        ->assertRedirect($items(['q' => 'Rice']));

    $this->actingAs($user)
        ->get('/menu/categories/Rice/subcategories/Rice%20Bowls'.$period)
        ->assertRedirect($items(['view' => 'sub-category', 'q' => 'Rice']));
});

test('legacy menu catalogue queries open all items on their category', function (array $query, array $opens) {
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($user)
        ->get(route('menu', [...may2026PeriodQueryParams(), ...$query]))
        ->assertRedirect(route('menu.items.index', [...may2026PeriodQueryParams(), ...$opens]));
})->with([
    'all categories' => [['view' => 'category'], []],
    'categories tab' => [['tab' => 'categories'], []],
    'a category' => [['cat' => 'Rice'], ['q' => 'Rice']],
    'a sub-category' => [['cat' => 'Rice', 'sub' => 'Rice Bowls'], ['view' => 'sub-category', 'q' => 'Rice']],
    'items tab' => [['tab' => 'items'], ['view' => 'item']],
]);
