<?php

use App\Data\Brief\DailyBriefData;
use App\Data\Cards\CardId;
use App\Data\Cards\HoursCardData;
use App\Data\Cards\KpiCardData;
use App\Data\Cards\MonthlyTrendCardData;
use App\Data\Cards\SameStoreTrendCardData;
use App\Data\Cards\TrendCardData;
use App\Data\Outlets\NewOutletsSummaryData;
use App\Data\Outlets\OutletRankingData;
use App\Data\Outlets\OutletSalesRowData;
use App\Data\Sales\LiveTradingData;
use App\Models\Tenant;
use App\Services\AiEngine\DailyBriefRecorder;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Cards\Adapters\BreakdownCards;
use App\Services\Cards\Adapters\KpiCards;
use App\Services\Cards\Adapters\MixCards;
use App\Services\Cards\Adapters\OneOffCards;
use App\Services\Cards\Adapters\TableCards;
use App\Services\Cards\Adapters\TrendCards;
use App\Services\Cards\CardRegistry;
use App\Services\Cards\CardResolver;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberFunnel;
use App\Services\Members\MemberKpis;
use App\Services\Members\MemberMeasure;
use App\Services\Members\MemberMeasureBreakdown;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuEngineering;
use App\Services\Menu\MenuKpis;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\MenuMeasure;
use App\Services\Menu\MenuMeasureBreakdown;
use App\Services\Menu\TopItemsShare;
use App\Services\Operations\OperationsHours;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OperationsMeasure;
use App\Services\Operations\OperationsMeasureBreakdown;
use App\Services\Operations\OutletOperationsQuery;
use App\Services\Outlets\OutletGrowth;
use App\Services\Rewards\RewardKpis;
use App\Services\Rewards\RewardMeasureBreakdown;
use App\Services\Rewards\RewardTiers;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMeasureBreakdown;
use App\Services\Sales\SalesMetricsQuery;
use App\Services\Sales\SalesMix;
use App\Services\Sales\SalesMixLens;
use App\Services\Sales\SalesMixPage;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April at three outlets: A doubles from 100 to 200, B
 * halves from 200 to 100, C holds at 300. RM 600 from 6 orders in May, in
 * the monthly mart and on each month's last day in the daily one.
 */
function seedResolverFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
        ['source_outlet_id' => 'outlet-c', 'outlet_name' => 'Outlet C'],
    ]);

    seedMonthlySalesRows($tenantId, [
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100],
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-b', 'total_orders' => 2, 'net_sales' => 200],
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 200],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-b', 'total_orders' => 1, 'net_sales' => 100],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
    ]);
    seedDailySalesRows($tenantId, [
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-b', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-b', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
    ]);
}

test('the standard board resolves each card to its figures, by id, in order', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);

    $figures = app(CardResolver::class)->resolve(CardRegistry::STANDARD_BOARD, may2026DashboardFilters($tenant->id));

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, CardRegistry::STANDARD_BOARD))
        ->and($figures['today.brief'])->toBeNull()
        ->and($figures['today.live-updates'])->toBeInstanceOf(LiveTradingData::class)
        ->and($figures['sales.net-sales'])->toBeInstanceOf(KpiCardData::class)
        ->and($figures['sales.net-sales']->metric->value)->toEqual(600)
        ->and($figures['sales.net-sales']->notes)->toBeNull()
        ->and($figures['sales.orders']->metric->value)->toEqual(6)
        ->and($figures['sales.aov']->metric->value)->toEqual(100)
        ->and($figures['sales.gross-profit'])->toBeInstanceOf(KpiCardData::class)
        ->and($figures['outlets.ranking'])->toHaveKeys(['sameStoreGrowth', 'netSalesChange', 'grossMargin'])
        ->and($figures['outlets.ranking']['netSalesChange'])->toBeInstanceOf(OutletRankingData::class)
        ->and($figures['outlets.ranking']['netSalesChange']->top[0]->id)->toBe('outlet-a')
        ->and($figures['menu.movers'])->toHaveKeys(['rising', 'falling']);
});

test('Today\'s Brief is the Tenant\'s latest', function () {
    $tenant = Tenant::factory()->create();
    $recorder = app(DailyBriefRecorder::class);
    $brief = $recorder->finish($recorder->start($tenant->id, '2026-05-31', []), true, 200, payload: [
        'headline' => 'Sales held.',
        'items' => [['text' => 'Net sales held at RM 600', 'status' => 'Monitor', 'context' => 'Net Sales held.']],
    ]);

    $figures = app(CardResolver::class)->resolve([CardId::TodayBrief], may2026DashboardFilters($tenant->id));

    expect($figures['today.brief'])->toBeInstanceOf(DailyBriefData::class)
        ->and($figures['today.brief']->id)->toBe($brief->id);
});

test('the KPI cards of one area read its service once and only the cards asked for come back', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);

    $salesKpis = Mockery::spy(app(SalesKpis::class));
    app()->instance(SalesKpis::class, $salesKpis);

    $figures = app(CardResolver::class)->resolve(
        [CardId::SalesAov, CardId::SalesNetSales],
        may2026DashboardFilters($tenant->id),
    );

    expect(array_keys($figures))->toBe(['sales.aov', 'sales.net-sales']);
    $salesKpis->shouldHaveReceived('for')->once();
});

/** May against April through the Delivery channel, which Members drops. */
function deliveryFilters(int $tenantId): DashboardFilters
{
    return new DashboardFilters(
        channels: ['delivery'],
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2026-04-01',
        compareEndDate: '2026-04-30',
        tenantId: $tenantId,
    );
}

test('each KPI card is the figure its page shows, read as the page reads it', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);
    $filters = deliveryFilters($tenant->id);

    $figures = app(CardResolver::class)->resolve(KpiCards::cards(), $filters);

    // The services memoize per request, so a card read as its page reads it
    // (the same arguments: Members' scope, Operations' outlets) holds the very
    // figure the service gives that page.
    $operations = app(OperationsKpis::class)->for($filters, app(OutletOperationsQuery::class)->byOutlet($filters));
    $members = app(MemberKpis::class)->for(MemberScope::of($filters));
    $rewards = app(RewardKpis::class)->for($filters);
    $growth = app(OutletGrowth::class);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, KpiCards::cards()))
        ->and($figures['sales.aov']->metric)->toBe(app(SalesKpis::class)->for($filters)['aov'])
        ->and($figures['sales.aov']->notes)->toBeNull()
        ->and($figures['operations.cancellation-rate']->metric)->toBe($operations['cancellationRate'])
        ->and($figures['outlets.same-store-growth']->metric)->toEqual($growth->sameStoreMetric($filters))
        ->and($figures['outlets.sales-per-outlet']->metric)->toBe($growth->salesPerOutlet($filters)['metric'])
        ->and($figures['outlets.new-outlet-performance'])->toBeInstanceOf(NewOutletsSummaryData::class)
        ->and($figures['outlets.new-outlet-performance'])->toEqual($growth->newOutletsSummary($filters))
        ->and($figures['menu.average-selling-price']->metric)->toBe(app(MenuKpis::class)->for($filters)['avgSellingPrice'])
        ->and($figures['menu.top-10-items-share']->metric)->toEqual(
            app(TopItemsShare::class)->metric($filters, app(MenuLedgerQuery::class)->for($filters)),
        )
        ->and($figures['members.members-at-risk']->metric)->toBe($members['metrics']['membersAtRisk'])
        ->and($figures['members.active-members']->notes)->toBe($members['notes'])
        ->and($figures['rewards.member-vs-non-member-order-value']->metric)->toBe($rewards['metrics']['memberAovUplift'])
        ->and($figures['rewards.points-outstanding']->notes)->toBe($rewards['notes']);
});

test('each trend card is its measure page\'s first panel, with the figures that page gives it', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);
    seedDailyPointsOutstandingRows($tenant->id, [
        ['business_date' => '2026-04-30', 'points_outstanding' => 5000],
        ['business_date' => '2026-05-31', 'points_outstanding' => 8000],
    ]);
    $filters = deliveryFilters($tenant->id);

    $figures = app(CardResolver::class)->resolve(TrendCards::cards(), $filters);

    $sales = app(SalesKpis::class)->for($filters);
    $operations = app(OperationsKpis::class)->for($filters, app(OutletOperationsQuery::class)->byOutlet($filters));
    $members = app(MemberKpis::class)->for(MemberScope::of($filters))['metrics'];
    $rewards = app(RewardKpis::class)->for($filters)['metrics'];
    $performance = app(SalesMetricsQuery::class)->outletPerformance($filters);
    $hours = app(OperationsHours::class)->for($filters, OperationsMeasure::PrepTime);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, TrendCards::cards()))
        // Net Sales' line can be set beside Orders, AOV and Gross Profit.
        ->and($figures['sales.net-sales.trend'])->toBeInstanceOf(TrendCardData::class)
        ->and($figures['sales.net-sales.trend']->metric)->toBe($sales['netSales'])
        ->and($figures['sales.net-sales.trend']->compare)->toBe(['orders' => $sales['orders'], 'aov' => $sales['aov'], 'grossProfit' => $sales['grossProfit']])
        ->and($figures['sales.orders.trend']->compare)->toBe([])
        // A time is drawn by hour.
        ->and($figures['operations.prep-time.trend'])->toBeInstanceOf(HoursCardData::class)
        ->and($figures['operations.prep-time.trend']->metric)->toBe($operations['prepTime'])
        ->and($figures['operations.prep-time.trend']->byHour)->toEqual($hours['byHour'])
        ->and($figures['operations.refund-rate.trend'])->toBeInstanceOf(TrendCardData::class)
        ->and($figures['operations.refund-rate.trend']->metric)->toBe($operations['refundRate'])
        ->and($figures['outlets.same-store-growth.trend'])->toBeInstanceOf(SameStoreTrendCardData::class)
        ->and($figures['outlets.same-store-growth.trend']->metric)->toBe(app(OutletGrowth::class)->sameStoreMetric($filters))
        ->and($figures['outlets.same-store-growth.trend']->net)->toBe($performance['sameStoreNet'])
        ->and($figures['outlets.same-store-growth.trend']->outletsSelling)->toBe(count($performance['outlets']))
        ->and($figures['menu.top-10-items-share.trend']->metric)->toBe(
            app(TopItemsShare::class)->metric($filters, app(MenuLedgerQuery::class)->for($filters)),
        )
        // New Members' line can be set beside Orders, a point a day in the Members scope.
        ->and(array_keys($figures['members.new-members.trend']->compare))->toBe(['orders'])
        ->and($figures['members.new-members.trend']->compare['orders'])->toEqual(app(SalesKpis::class)->dailyOrders(MemberScope::of($filters)))
        ->and($figures['members.active-members.trend']->compare)->toBe(['newMembers' => $members['newMembers']])
        ->and($figures['rewards.member-vs-non-member-order-value.trend'])->toBeInstanceOf(MonthlyTrendCardData::class)
        ->and($figures['rewards.member-vs-non-member-order-value.trend']->months)->toEqual(app(RewardKpis::class)->monthlyUplift($filters))
        ->and($figures['rewards.reward-cost.trend']->compare)->toBe(['memberSalesShare' => $rewards['memberSalesShare']])
        // Points Outstanding's is Liability Against Member Sales, month by month.
        ->and($figures['rewards.liability-against-member-sales'])->toBeInstanceOf(MonthlyTrendCardData::class)
        ->and($figures['rewards.liability-against-member-sales']->metric)->toBe($rewards['pointsOutstanding'])
        ->and($figures['rewards.liability-against-member-sales']->months)->toHaveCount(2)
        ->and($figures['rewards.liability-against-member-sales']->months)->toEqual(app(RewardMeasureBreakdown::class)->monthlyLiability(MemberScope::of($filters)));
});

test('each breakdown card is its measure page\'s breakdown, with the rows that page gives it', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);
    $filters = deliveryFilters($tenant->id);
    $members = MemberScope::of($filters);

    $figures = app(CardResolver::class)->resolve(BreakdownCards::cards(), $filters);

    $ledger = app(MenuLedgerQuery::class)->for($filters);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, BreakdownCards::cards()))
        // A measure's rows are keyed by its page's tabs.
        ->and(array_keys($figures['sales.net-sales.breakdown']))->toBe(['outlets', 'channels', 'order-types', 'categories'])
        ->and($figures['sales.net-sales.breakdown']['channels'])->toEqual(
            app(SalesMeasureBreakdown::class)->for($filters, SalesMeasure::NetSales, BreakdownDimension::Channel),
        )
        ->and(array_keys($figures['operations.delivery-time.breakdown']))->toBe(['outlets', 'channels'])
        ->and($figures['operations.delivery-time.breakdown']['outlets'])->toEqual(
            app(OperationsMeasureBreakdown::class)->for($filters, OperationsMeasure::DeliveryTime, BreakdownDimension::Outlet),
        )
        ->and($figures['menu.food-cost.breakdown']['categories'])->toEqual(
            app(MenuMeasureBreakdown::class)->for($filters, MenuMeasure::FoodCost, BreakdownDimension::Category),
        )
        // Members and Rewards in the Members scope, as their pages read them.
        ->and($figures['members.new-members.breakdown']['joined-through'])->toEqual(
            app(MemberMeasureBreakdown::class)->for($members, MemberMeasure::NewMembers, BreakdownDimension::JoinedThrough),
        )
        ->and($figures['members.member-retention-rate.breakdown']['outlets'])->toEqual(
            app(MemberMeasureBreakdown::class)->retention($members, BreakdownDimension::Outlet),
        )
        ->and($figures['rewards.reward-cost.breakdown']['tiers'])->toEqual(
            app(RewardMeasureBreakdown::class)->rewardCost($members, BreakdownDimension::Tier),
        )
        ->and($figures['rewards.points-outstanding.breakdown'])->toEqual([
            'tiers' => app(RewardMeasureBreakdown::class)->liability($members),
        ])
        // Same-Store Growth and Sales per Outlet by region.
        ->and($figures['outlets.same-store-growth.breakdown'])->toEqual(app(OutletGrowth::class)->sameStoreByRegion(
            $filters,
            app(SalesMetricsQuery::class)->outletPerformance($filters)['outlets'],
        ))
        ->and($figures['outlets.sales-per-outlet.breakdown'])->toEqual(app(OutletGrowth::class)->salesPerOutlet($filters)['byRegion'])
        ->and($figures['menu.top-10-items-share.breakdown'])->toEqual([
            'items' => $ledger->topByUnits(TopItemsShare::COUNT),
            'outlets' => app(TopItemsShare::class)->outlets($filters, $ledger),
        ]);
});

test('Members and Rewards breakdowns read without channel or order type, as their pages do', function () {
    $members = Mockery::spy(app(MemberMeasureBreakdown::class));
    $rewards = Mockery::spy(app(RewardMeasureBreakdown::class));
    app()->instance(MemberMeasureBreakdown::class, $members);
    app()->instance(RewardMeasureBreakdown::class, $rewards);
    $scoped = Mockery::on(fn (DashboardFilters $filters) => $filters->channels === []);

    app(CardResolver::class)->resolve(
        [CardId::MembersNewMembersBreakdown, CardId::MembersMemberRetentionRateBreakdown, CardId::RewardsRewardCostBreakdown, CardId::RewardsPointsOutstandingBreakdown],
        deliveryFilters(Tenant::factory()->create()->id),
    );

    $members->shouldHaveReceived('for')->with($scoped, MemberMeasure::NewMembers, Mockery::any())->twice();
    $members->shouldHaveReceived('retention')->with($scoped, Mockery::any())->twice();
    $rewards->shouldHaveReceived('rewardCost')->with($scoped, Mockery::any())->twice();
    $rewards->shouldHaveReceived('liability')->with($scoped)->once();
});

test('each mix card is its mix on Sales or a panel of its mix page, with the figures that page gives it', function () {
    $tenant = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'region_name' => 'North'],
    ]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 100],
        ['business_date' => '2026-05-02', 'outlet_id' => 'outlet-a', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-b', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 1, 'net_sales' => 100],
    ]);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-05-02', 'hour' => 12, 'outlet_id' => 'outlet-a', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-20', 'hour' => 19, 'outlet_id' => 'outlet-b', 'total_orders' => 1, 'net_sales' => 100],
    ]);
    seedDailySalesByPaymentMethodRows($tenant->id, [
        ['business_date' => '2026-05-02', 'outlet_id' => 'outlet-a', 'payment_method' => 'card', 'net_sales' => 300],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-b', 'payment_method' => 'cash', 'net_sales' => 100],
    ]);
    $filters = may2026DashboardFilters($tenant->id);

    $figures = app(CardResolver::class)->resolve(MixCards::cards(), $filters);

    $daypartPage = app(SalesMixPage::class)->for($filters, SalesMixLens::Daypart);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, MixCards::cards()))
        ->and($figures['sales.channel-mix'])->toEqual(app(SalesMix::class)->for($filters, SalesMixLens::Channel))
        ->and($figures['sales.payment-method-mix'])->toEqual(app(SalesMix::class)->for($filters, SalesMixLens::PaymentMethod))
        ->and($figures['sales.dayparts'])->toEqual($daypartPage['segments'])
        ->and($figures['sales.dayparts.share-over-time'])->toEqual($daypartPage['segments'])
        ->and($figures['sales.dayparts.by-outlet'])->toEqual($daypartPage)
        ->and($figures['sales.order-types'])->toEqual(app(SalesMixPage::class)->for($filters, SalesMixLens::OrderType)['segments'])
        // Every lens has segments in the fixture, so the figures above aren't empty.
        ->and(array_filter($figures, fn (array $figure) => ($figure['segments'] ?? $figure) === []))->toBe([]);
});

test('each table card is its page\'s table, with the rows that page gives it', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);
    $filters = may2026DashboardFilters($tenant->id);

    $figures = app(CardResolver::class)->resolve(TableCards::cards(), $filters);

    $operations = app(OutletOperationsQuery::class)->byOutlet($filters);
    $ledger = app(MenuLedgerQuery::class)->for($filters);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, TableCards::cards()))
        ->and($figures['operations.outlets-by-time'])->toEqual($operations)
        ->and($figures['operations.outlets-by-rate'])->toEqual($operations)
        ->and($figures['outlets.all']['sales'])->toHaveCount(3)
        ->and($figures['outlets.all']['sales'])->toEqual(array_map(
            OutletSalesRowData::fromPerformance(...),
            app(SalesMetricsQuery::class)->outletPerformance($filters)['outlets'],
        ))
        ->and($figures['outlets.all']['operations'])->toEqual($operations)
        ->and($figures['outlets.new-outlets'])->toEqual(app(OutletGrowth::class)->newOutlets($filters)['outlets'])
        ->and($figures['menu.items'])->toEqual([
            'items' => $ledger->items(),
            'categories' => $ledger->categories(),
            'subcategories' => $ledger->subcategories(),
            'groups' => MenuEngineering::groupsOf($ledger->items()),
        ])
        ->and($figures['members.recency-distribution'])->toEqual(app(MemberMeasureBreakdown::class)->recency(MemberScope::of($filters)))
        ->and($figures['rewards.members-by-tier'])->toEqual(app(RewardTiers::class)->for($filters));
});

test('Recency Distribution reads without channel or order type, as its page does', function () {
    $members = Mockery::spy(app(MemberMeasureBreakdown::class));
    app()->instance(MemberMeasureBreakdown::class, $members);

    app(CardResolver::class)->resolve([CardId::MembersRecencyDistribution], deliveryFilters(Tenant::factory()->create()->id));

    $members->shouldHaveReceived('recency')->with(Mockery::on(fn (DashboardFilters $filters) => $filters->channels === []))->once();
});

test('each one-off card is its page\'s own panel, with the figures that page gives it', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);
    // Outlet N opened in March; two items sold at Outlet A in May.
    seedDimOutlets($tenant->id, [['source_outlet_id' => 'outlet-n', 'outlet_name' => 'Outlet N', 'start_operation_date' => '2026-03-02']]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-n', 'net_sales' => 140],
        ['business_date' => '2026-05-05', 'outlet_id' => 'outlet-n', 'net_sales' => 210],
    ]);
    seedMonthlyMenuRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'burger', 'product_name' => 'Burger', 'category_name' => 'Burgers', 'quantity' => 50, 'gross_amount' => 600, 'gross_profit' => 300],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'fries', 'product_name' => 'Fries', 'category_name' => 'Sides', 'quantity' => 40, 'gross_amount' => 160, 'gross_profit' => 40],
    ]);
    $filters = may2026DashboardFilters($tenant->id);

    $figures = app(CardResolver::class)->resolve(OneOffCards::cards(), $filters);

    expect(array_keys($figures))->toBe(array_map(fn (CardId $id) => $id->value, OneOffCards::cards()))
        ->and($figures['outlets.sales-since-opening']['outlets'])->toHaveCount(1)
        ->and($figures['outlets.sales-since-opening'])->toEqual(app(OutletGrowth::class)->newOutlets($filters))
        ->and($figures['menu.engineering']->items)->toHaveCount(2)
        ->and($figures['menu.engineering'])->toEqual(MenuEngineering::of(app(MenuLedgerQuery::class)->for($filters)->items()))
        ->and($figures['members.acquisition-funnel'])->toEqual(app(MemberFunnel::class)->for(MemberScope::of($filters)));
});

test('Acquisition Funnel reads without channel or order type, as its page does', function () {
    $funnel = Mockery::spy(app(MemberFunnel::class));
    app()->instance(MemberFunnel::class, $funnel);

    app(CardResolver::class)->resolve([CardId::MembersAcquisitionFunnel], deliveryFilters(Tenant::factory()->create()->id));

    $funnel->shouldHaveReceived('for')->with(Mockery::on(fn (DashboardFilters $filters) => $filters->channels === []))->once();
});

test('a board of every KPI card reads each area\'s service once', function () {
    $tenant = Tenant::factory()->create();
    seedResolverFixture($tenant->id);

    $spies = [];
    foreach ([SalesKpis::class, OperationsKpis::class, OutletOperationsQuery::class, MenuKpis::class, MemberKpis::class, RewardKpis::class] as $service) {
        app()->instance($service, $spies[$service] = Mockery::spy(app($service)));
    }

    app(CardResolver::class)->resolve(KpiCards::cards(), deliveryFilters($tenant->id));

    $spies[SalesKpis::class]->shouldHaveReceived('for')->once();
    $spies[OperationsKpis::class]->shouldHaveReceived('for')->once();
    $spies[OutletOperationsQuery::class]->shouldHaveReceived('byOutlet')->once();
    $spies[MenuKpis::class]->shouldHaveReceived('for')->once();
    $spies[MemberKpis::class]->shouldHaveReceived('for')->once();
    $spies[RewardKpis::class]->shouldHaveReceived('for')->once();
});

test('an area\'s service is not read when none of its cards is asked for', function () {
    $menuKpis = Mockery::spy(app(MenuKpis::class));
    app()->instance(MenuKpis::class, $menuKpis);

    $figures = app(CardResolver::class)->resolve([CardId::MenuTop10ItemsShare], may2026DashboardFilters(Tenant::factory()->create()->id));

    expect(array_keys($figures))->toBe(['menu.top-10-items-share']);
    $menuKpis->shouldNotHaveReceived('for');
});

test('a card whose family isn\'t built has no figures to resolve', function () {
    app(CardResolver::class)->resolve([CardId::MenuItemsWithNoSales], may2026DashboardFilters());
})->throws(InvalidArgumentException::class, 'menu.items-with-no-sales');
