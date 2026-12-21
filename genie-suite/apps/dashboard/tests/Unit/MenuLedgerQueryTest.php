<?php

use App\Models\Tenant;
use App\Services\Menu\MenuLedger;
use App\Services\Menu\MenuLedgerQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ledgerRow(string $month, string $productId, string $category, float $net, float $profit, int $units, array $overrides = []): array
{
    return [
        'month' => $month,
        'outlet_id' => 'outlet-a',
        'product_id' => $productId,
        'product_name' => ucfirst($productId),
        'category_name' => $category,
        'item_class' => 'Food',
        'quantity' => $units,
        'gross_amount' => $net,
        'gross_profit' => $profit,
        ...$overrides,
    ];
}

function seedLedger(int $tenantId): void
{
    seedDimProduct($tenantId, ['product_key' => 'p-a', 'source_product_code' => 'nasi', 'source_product_subcategory' => 'Fried Rice']);
    seedDimProduct($tenantId, ['product_key' => 'p-b', 'source_product_code' => 'mee', 'source_product_subcategory' => ' ']);

    seedMonthlyMenuRows($tenantId, [
        ledgerRow('2026-05-01', 'nasi', 'Rice', 300, 120, 30),
        ledgerRow('2026-05-01', 'mee', 'Rice', 100, 60, 10),
        ledgerRow('2026-05-01', 'teh', 'Drinks', 100, 70, 40, ['item_class' => 'Beverage']),
        ledgerRow('2026-05-01', 'mug', 'Drinks', 500, 400, 5, ['item_class' => 'Merchandise']),
        ledgerRow('2026-04-01', 'nasi', 'Rice', 200, 100, 20),
        ledgerRow('2026-04-01', 'gone', 'Rice', 100, 50, 10),
        ledgerRow('2026-04-01', 'teh', 'Drinks', 125, 75, 50, ['item_class' => 'Beverage']),
    ]);
}

test('items leave out merchandise and carry the comparison and shares of the menu', function () {
    $tenant = Tenant::factory()->create();
    seedLedger($tenant->id);

    $items = app(MenuLedgerQuery::class)->for(may2026DashboardFilters($tenant->id))->items();

    expect(array_column($items, 'key'))->toBe(['nasi', 'mee', 'teh']);

    [$nasi, $mee, $teh] = $items;

    expect($nasi->category)->toBe('Rice')
        ->and($nasi->subcategory)->toBe('Fried Rice')
        ->and($nasi->itemType)->toBe('Food')
        ->and($teh->itemType)->toBe('Beverage')
        ->and($nasi->units)->toBe(30)
        ->and($nasi->grossMarginPct)->toEqualWithDelta(40.0, 0.0001)
        ->and($nasi->salesSharePct)->toEqualWithDelta(60.0, 0.0001)
        ->and($nasi->profitSharePct)->toEqualWithDelta(48.0, 0.0001)
        ->and($nasi->previousNetSales)->toBe(200.0)
        ->and($nasi->changePct)->toEqualWithDelta(50.0, 0.0001)
        ->and($nasi->grossProfitChangePct)->toEqualWithDelta(20.0, 0.0001)
        // A new item has a comparison of nothing, so no relative change.
        ->and($mee->subcategory)->toBe('Uncategorized')
        ->and($mee->previousNetSales)->toBe(0.0)
        ->and($mee->changePct)->toBeNull()
        ->and($teh->changePct)->toEqualWithDelta(-20.0, 0.0001);
});

test('categories roll up the items and compare against everything sold before, dropped items included', function () {
    $tenant = Tenant::factory()->create();
    seedLedger($tenant->id);

    $ledger = app(MenuLedgerQuery::class)->for(may2026DashboardFilters($tenant->id));
    [$rice] = $ledger->categories();

    expect(array_column($ledger->categories(), 'key'))->toBe(['Rice', 'Drinks'])
        ->and($rice->itemCount)->toBe(2)
        ->and($rice->itemType)->toBeNull()
        ->and($rice->units)->toBe(40)
        ->and($rice->netSales)->toBe(400.0)
        ->and($rice->grossProfit)->toBe(180.0)
        ->and($rice->previousNetSales)->toBe(300.0)
        ->and($rice->changePct)->toEqualWithDelta(100 / 3, 0.0001)
        ->and($rice->category)->toBeNull();

    $subcategories = $ledger->subcategories();

    expect(array_column($subcategories, 'name'))->toBe(['Fried Rice', 'Uncategorized', 'Uncategorized'])
        ->and(array_column($subcategories, 'category'))->toBe(['Rice', 'Rice', 'Drinks'])
        ->and($subcategories[0]->key)->toBe('["Rice","Fried Rice"]')
        ->and($subcategories[0]->subcategory)->toBe('Fried Rice')
        ->and($subcategories[0]->itemCount)->toBe(1)
        // Fried Rice is nasi alone: 30 of the menu's 80 units.
        ->and($subcategories[0]->unitSharePct)->toEqualWithDelta(37.5, 0.0001)
        ->and($ledger->total()->netSales)->toBe(500.0)
        ->and($ledger->total()->previousNetSales)->toBe(425.0);
});

test('a ledger without a comparison has no previous figures or changes', function () {
    $ledger = new MenuLedger([
        'nasi' => ['name' => 'Nasi', 'category' => 'Rice', 'subcategory' => 'Fried Rice', 'itemType' => 'Food', 'units' => 3, 'netSales' => 30.0, 'grossProfit' => 12.0],
    ], null);

    expect($ledger->items()[0]->previousNetSales)->toBeNull()
        ->and($ledger->items()[0]->changePct)->toBeNull()
        ->and($ledger->categories()[0]->previousNetSales)->toBeNull()
        ->and($ledger->total()->changePct)->toBeNull();
});

test('movers gain or lose share of the menu\'s units, against the menu\'s own trend', function () {
    $item = fn (string $name, int $units) => ['name' => $name, 'category' => 'Rice', 'subcategory' => 'Fried Rice', 'itemType' => 'Food', 'units' => $units, 'netSales' => $units * 10.0, 'grossProfit' => $units * 4.0];

    $ledger = new MenuLedger(
        // 200 units now: nasi 50%, mee 30%, teh 15%, kopi (new) 5%.
        ['nasi' => $item('Nasi', 100), 'mee' => $item('Mee', 60), 'teh' => $item('Teh', 30), 'kopi' => $item('Kopi', 10)],
        // 100 units before: nasi 40%, mee 40%, teh 15%, roti (dropped) 5%.
        ['nasi' => $item('Nasi', 40), 'mee' => $item('Mee', 40), 'teh' => $item('Teh', 15), 'roti' => $item('Roti', 5)],
    );

    $movers = $ledger->movers(5);

    // Mee sold more units (+50%) yet lost share: the whole menu doubled.
    expect(array_column($movers['rising'], 'key'))->toBe(['nasi'])
        ->and($movers['rising'][0]->unitSharePct)->toEqualWithDelta(50.0, 0.0001)
        ->and($movers['rising'][0]->unitShareChangePts)->toEqualWithDelta(10.0, 0.0001)
        ->and($movers['rising'][0]->unitsChangePct)->toEqualWithDelta(150.0, 0.0001)
        ->and(array_column($movers['falling'], 'key'))->toBe(['mee'])
        ->and($movers['falling'][0]->unitShareChangePts)->toEqualWithDelta(-10.0, 0.0001)
        ->and($movers['falling'][0]->unitsChangePct)->toEqualWithDelta(50.0, 0.0001);

    expect((new MenuLedger(['nasi' => $item('Nasi', 3)], null))->movers(5))
        ->toBe(['rising' => [], 'falling' => []]);
});
