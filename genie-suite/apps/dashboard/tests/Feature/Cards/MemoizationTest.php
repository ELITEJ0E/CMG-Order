<?php

use App\Data\Cards\CardId;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Cards\CardResolver;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesKpis;
use App\Services\Warehouse\Warehouses;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Bundle memoization (card-registry.md, Loading it, 2): the services several
 * cards share read once per request for the same filters, so two cards over
 * one service cost one read.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    $this->travelTo(Carbon::parse('2026-06-01 02:00:00', 'UTC'));
});

/** The analytics queries `$read` runs. */
function analyticsQueries(Closure $read): int
{
    $queries = 0;
    DB::listen(function (QueryExecuted $query) use (&$queries) {
        if ($query->connectionName === Warehouses::connectionName(TEST_WAREHOUSE)) {
            $queries++;
        }
    });

    $read();

    return $queries;
}

function mayFilters(int $tenantId, array $outlets = []): DashboardFilters
{
    return new DashboardFilters(
        outlets: $outlets,
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        tenantId: $tenantId,
    );
}

test('a shared service reads once per request for the same filters, and again for other filters', function () {
    $tenant = Tenant::factory()->create();

    $first = analyticsQueries(fn () => app(SalesKpis::class)->for(mayFilters($tenant->id)));
    // Equal filters in another object, from another resolve: the same scoped
    // instance and the same once() hash.
    $again = analyticsQueries(fn () => app(SalesKpis::class)->for(mayFilters($tenant->id)));
    $other = analyticsQueries(fn () => app(SalesKpis::class)->for(mayFilters($tenant->id, ['outlet-a'])));

    expect($first)->toBeGreaterThan(0)
        ->and($again)->toBe(0)
        ->and($other)->toBe($first);
});

test('two cards over one service, resolved apart, read it once', function () {
    $tenant = Tenant::factory()->create();
    $resolver = app(CardResolver::class);

    $netSales = analyticsQueries(fn () => $resolver->resolve([CardId::SalesNetSales], mayFilters($tenant->id)));
    $orders = analyticsQueries(fn () => $resolver->resolve([CardId::SalesOrders], mayFilters($tenant->id)));

    expect($netSales)->toBeGreaterThan(0)
        ->and($orders)->toBe(0);
});

test('a measure\'s trend card, after its KPI card, reads nothing more', function (CardId $kpi, CardId $trend) {
    $tenant = Tenant::factory()->create();
    $resolver = app(CardResolver::class);

    $first = analyticsQueries(fn () => $resolver->resolve([$kpi], mayFilters($tenant->id)));
    $then = analyticsQueries(fn () => $resolver->resolve([$trend], mayFilters($tenant->id)));

    expect($first)->toBeGreaterThan(0)
        ->and($then)->toBe(0);
})->with([
    'Net Sales' => [CardId::SalesNetSales, CardId::SalesNetSalesTrend],
    'Refund Rate' => [CardId::OperationsRefundRate, CardId::OperationsRefundRateTrend],
    'Same-Store Growth' => [CardId::OutletsSameStoreGrowth, CardId::OutletsSameStoreGrowthTrend],
    'Sales per Outlet' => [CardId::OutletsSalesPerOutlet, CardId::OutletsSalesPerOutletTrend],
    'Top 10 Items\' Share' => [CardId::MenuTop10ItemsShare, CardId::MenuTop10ItemsShareTrend],
    'Active Members' => [CardId::MembersActiveMembers, CardId::MembersActiveMembersTrend],
    'Reward Cost' => [CardId::RewardsRewardCost, CardId::RewardsRewardCostTrend],
]);

test('a mix page\'s three cards read it once', function () {
    $tenant = Tenant::factory()->create();
    $resolver = app(CardResolver::class);

    $first = analyticsQueries(fn () => $resolver->resolve([CardId::SalesDayparts], mayFilters($tenant->id)));
    $then = analyticsQueries(fn () => $resolver->resolve(
        [CardId::SalesDaypartsShareOverTime, CardId::SalesDaypartsByOutlet],
        mayFilters($tenant->id),
    ));

    expect($first)->toBeGreaterThan(0)
        ->and($then)->toBe(0);
});

test('the once() hash holds the Tenant and whether the period is Today, which toArray() drops', function () {
    $tenantA = mayFilters(1);
    $tenantB = mayFilters(2);

    expect($tenantA->toArray())->toBe($tenantB->toArray())
        ->and($tenantA->onceHash())->not->toBe($tenantB->onceHash())
        ->and($tenantA->onceHash())->toBe(mayFilters(1)->onceHash());

    // Today's comparison keeps periodIsToday (it reads to the hour today has
    // reached); the same day asked for plainly reads it whole.
    $comparison = (new DashboardFilters(startDate: '2026-06-01', endDate: '2026-06-01', tenantId: 1))->comparison();
    $plain = new DashboardFilters(
        outlets: $comparison->outlets,
        channels: $comparison->channels,
        orderTypes: $comparison->orderTypes,
        period: $comparison->period,
        startDate: $comparison->startDate,
        endDate: $comparison->endDate,
        compareStartDate: $comparison->compareStartDate,
        compareEndDate: $comparison->compareEndDate,
        tenantId: 1,
        compare: $comparison->compare,
        align: $comparison->align,
    );

    expect($comparison->periodIsToday)->toBeTrue()
        ->and($plain->periodIsToday)->toBeFalse()
        ->and($plain->toArray())->toBe($comparison->toArray())
        ->and($plain->onceHash())->not->toBe($comparison->onceHash());
});

test('a later request reads afresh, as each request does in production', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedDimOutlets($tenant->id, [['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A']]);
    seedMonthlySalesRows($tenant->id, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100]]);

    $netSales = function () use ($user): float {
        // An object, so the arrow functions below share it rather than copy it.
        $seen = new stdClass;
        $this->actingAs($user)
            ->get(route('home', may2026PeriodQueryParams()))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('sales', fn ($cards) => $cards
                ->where('salesCards', function ($sales) use ($seen) {
                    $seen->value = $sales['sales.net-sales']['metric']['value'];

                    return true;
                })));

        return $seen->value;
    };

    expect($netSales())->toEqual(100);

    seedMonthlySalesRows($tenant->id, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 50]]);

    expect($netSales())->toEqual(150);
});
