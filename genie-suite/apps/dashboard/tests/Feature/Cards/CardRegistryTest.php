<?php

use App\Data\Cards\Area;
use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardId;
use App\Data\Cards\CardKind;
use App\Data\Shared\Coverage;
use App\Services\Cards\CardRegistry;

function registry(): CardRegistry
{
    return app(CardRegistry::class);
}

test('the library holds every card once, in the prototype\'s counts', function () {
    $all = registry()->all();

    expect($all)->toHaveCount(102)
        ->and(array_keys($all))->toBe(array_map(fn (CardId $id) => $id->value, CardId::cases()));

    $byKind = array_count_values(array_map(fn (CardDefinitionData $card) => $card->kind->value, $all));

    expect($byKind)->toBe(['today' => 2, 'kpi' => 26, 'chart' => 35, 'table' => 39]);
});

test('a card\'s area is the first part of its id', function () {
    foreach (registry()->all() as $id => $card) {
        expect($card->area)->toBe(Area::from(explode('.', $id)[0]));
    }

    expect(Area::Members->needsCdp())->toBeTrue()
        ->and(Area::Rewards->needsCdp())->toBeTrue()
        ->and(Area::Sales->needsCdp())->toBeFalse();
});

test('sizes follow the kind: only a chart or table is wide or one or two rows', function () {
    foreach (registry()->all() as $card) {
        match ($card->kind) {
            CardKind::Kpi => expect([$card->wide, $card->rows, $card->cells()])->toBe([false, 1, 1]),
            CardKind::Today => expect([$card->wide, $card->rows, $card->cells()])->toBe([false, 1, 2]),
            CardKind::Chart, CardKind::Table => expect($card->rows)->toBeIn([1, 2]),
        };
    }

    $card = fn (CardId $id) => registry()->get($id);

    expect($card(CardId::MenuEngineering)->cells())->toBe(8)
        ->and($card(CardId::SalesChannelsByOutlet)->cells())->toBe(8)
        ->and($card(CardId::SalesOrderTypes)->cells())->toBe(4)
        ->and($card(CardId::SalesOrderTypeMix)->cells())->toBe(2)
        ->and($card(CardId::SalesNetSalesTrend)->cells())->toBe(4);
});

test('the standard board is today\'s My Dashboard, 16 of the 48 cells', function () {
    $cells = array_sum(array_map(fn (CardId $id) => registry()->get($id)->cells(), CardRegistry::STANDARD_BOARD));

    expect($cells)->toBe(16)
        ->and(CardRegistry::CELLS)->toBe(48);
});

test('Members and Rewards cards run to the Watermark, the rest to the last Sync', function () {
    foreach (registry()->all() as $card) {
        expect($card->coverage)->toBe($card->area->needsCdp() ? Coverage::Watermark : Coverage::LastSync);
    }
});

test('the menu cards follow the item chip and no other card does', function () {
    foreach (registry()->all() as $card) {
        expect(in_array('item', array_map(fn ($filter) => $filter->value, $card->filters), true))
            ->toBe($card->area === Area::Menu);
    }
});

test('Add Cards lists each group\'s cards under the prototype\'s subheadings', function () {
    $outline = [];

    foreach (registry()->all() as $card) {
        $key = $card->section ?? '';
        $outline[$key] = ($outline[$key] ?? 0) + 1;
    }

    // Today's and Sales' overview cards sit straight under their group.
    expect($outline[''])->toBe(10)
        ->and(array_keys($outline))->toBe([
            '', 'Net Sales', 'Gross Profit', 'Orders', 'Average Order Value', 'Channels', 'Order Types', 'Dayparts', 'Payment Methods',
            'Performance', 'Fulfilment', 'Average Order Prep Time', 'Average Order Serve Time', 'Average Delivery Time', 'Order Fulfilment Rate', 'Cancellation Rate', 'Refund Rate',
            'Growth', 'All Outlets', 'Same-Store Growth', 'Sales per Outlet', 'New Outlet Performance',
            'Margin', 'Popularity', 'All Items', 'Food Cost', 'Avg Selling Price', 'Units Sold', 'Top 10 Items\' Share', 'Items with No Sales',
            'Members', 'Active Members', 'New Members', 'Member Retention Rate', 'Members at Risk',
            'Rewards', 'Member Sales Share', 'Member AOV Uplift', 'Reward Cost', 'Points Outstanding',
        ]);

    $section = fn (CardId $id) => registry()->get($id)->section;

    expect($section(CardId::TodayBrief))->toBeNull()
        ->and($section(CardId::SalesPaymentMethodMix))->toBeNull()
        ->and($section(CardId::OperationsOutletsByTime))->toBe('Performance')
        ->and($section(CardId::OperationsOutletsByRate))->toBe('Fulfilment')
        ->and($section(CardId::MenuMovers))->toBe('Popularity')
        ->and($section(CardId::MembersAcquisitionFunnel))->toBe('Members')
        ->and($section(CardId::MembersRecencyDistribution))->toBe('Members at Risk')
        ->and($section(CardId::RewardsMembersByTier))->toBe('Rewards');
});

test('a stored id is read through the aliases, and an unknown one is dropped', function () {
    expect(registry()->find('sales.net-sales'))->toBe(CardId::SalesNetSales)
        ->and(registry()->find('sales.gross-margin'))->toBeNull();
});

test('a card is available once its family has an adapter', function () {
    // Built so far: the standard board's cards, every KPI card but Items
    // with No Sales (HITL 48 a), every trend (Liability Against Member Sales
    // is Points Outstanding's), breakdown, mix and table but the Item List
    // (HITL 48 a), and the one-offs: every card but those two.
    $kpis = array_keys(array_filter(
        registry()->all(),
        fn (CardDefinitionData $card) => $card->kind === CardKind::Kpi && $card->id !== CardId::MenuItemsWithNoSales,
    ));
    $trends = array_values(array_filter(array_keys(registry()->all()), fn (string $id) => str_ends_with($id, '.trend')));
    $breakdowns = array_values(array_filter(array_keys(registry()->all()), fn (string $id) => str_ends_with($id, '.breakdown')));
    $mixes = array_values(array_filter(array_keys(registry()->all()), fn (string $id) => preg_match('/^sales\.([a-z-]+-mix|channels|order-types|dayparts|payment-methods)(\.share-over-time|\.by-outlet)?$/', $id) === 1));

    expect($kpis)->toHaveCount(25)
        ->and($trends)->toHaveCount(22)
        ->and($breakdowns)->toHaveCount(22)
        ->and($mixes)->toHaveCount(16)
        ->and(array_keys(registry()->available()))->toEqualCanonicalizing(array_values(array_unique([
            ...array_map(fn (CardId $id) => $id->value, CardRegistry::STANDARD_BOARD),
            ...$kpis,
            ...$trends,
            ...$breakdowns,
            ...$mixes,
            'operations.outlets-by-time',
            'operations.outlets-by-rate',
            'outlets.all',
            'outlets.new-outlets',
            'menu.items',
            'members.recency-distribution',
            'rewards.members-by-tier',
            'rewards.liability-against-member-sales',
            'outlets.sales-since-opening',
            'menu.engineering',
            'members.acquisition-funnel',
        ])))
        ->and(array_keys(array_diff_key(registry()->all(), registry()->available())))->toBe(['menu.items-with-no-sales', 'menu.items-with-no-sales.list']);
});

test('a plan without the CDP is offered no Members or Loyalty card', function () {
    expect(array_keys(registry()->forPlan(true)))->toBe(array_keys(registry()->available()));

    foreach (registry()->forPlan(false) as $card) {
        expect($card->area->needsCdp())->toBeFalse();
    }
});
