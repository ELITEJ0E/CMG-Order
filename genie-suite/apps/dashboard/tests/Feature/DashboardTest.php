<?php

use App\Data\Cards\CardId;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\DashboardLayout;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Cards\CardRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('dashboard draws the standard board: live trading, the sales figures, the outlet rankings and the movers, by area and card id', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
        ['source_outlet_id' => 'outlet-c', 'outlet_name' => 'Outlet C'],
    ]);

    // Against April, and against May 2025 for same-store growth: A rises
    // 100%, B falls 50%, C holds.
    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100],
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-b', 'total_orders' => 2, 'net_sales' => 200],
        ['month' => '2026-04-01', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 200],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-b', 'total_orders' => 1, 'net_sales' => 100],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
    ]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-b', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-b', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2025-05-31', 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2025-05-31', 'outlet_id' => 'outlet-b', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2025-05-31', 'outlet_id' => 'outlet-c', 'total_orders' => 3, 'net_sales' => 300],
    ]);

    $this->actingAs($user)
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard/DashboardView')
            ->has('filters')
            ->has('filterOptions')
            ->where('layout', [
                'today.brief', 'today.live-updates',
                'sales.net-sales', 'sales.orders', 'sales.aov', 'sales.gross-profit',
                'outlets.ranking', 'menu.movers',
            ])
            // The cards built so far, in library order (the CDP is on locally).
            ->where('library', fn ($library) => array_keys($library->all()) === array_keys(app(CardRegistry::class)->forPlan(true))
                && $library['sales.net-sales']['title'] === 'Net Sales')
            ->missingAll(['todayCards', 'salesCards', 'outletsCards', 'menuCards'])
            ->loadDeferredProps(fn ($cards) => $cards
                ->where('todayCards', fn ($today) => array_keys($today->all()) === ['today.live-updates']
                    && array_diff(['day', 'throughHour', 'todaySales', 'todayOrders', 'outletsInScope', 'notReporting'], array_keys($today['today.live-updates'])) === [])
                ->where('salesCards', fn ($sales) => array_keys($sales->all()) === ['sales.net-sales', 'sales.orders', 'sales.aov', 'sales.gross-profit']
                    && $sales['sales.net-sales']['metric']['value'] === 600
                    && $sales['sales.orders']['metric']['value'] === 6)
                ->where('outletsCards', function ($outlets) {
                    $ranking = $outlets['outlets.ranking'];

                    return $ranking['sameStoreGrowth']['count'] === 3
                        && $ranking['sameStoreGrowth']['top'][0]['id'] === 'outlet-a'
                        && $ranking['sameStoreGrowth']['top'][0]['value'] === 100
                        && $ranking['sameStoreGrowth']['bottom'] === []
                        && $ranking['netSalesChange']['top'][2]['id'] === 'outlet-b'
                        && $ranking['netSalesChange']['top'][2]['value'] === -100
                        && isset($ranking['grossMargin']);
                })
                ->where('menuCards', fn ($menu) => array_keys($menu['menu.movers']) === ['rising', 'falling'])));
});

test('the standard board\'s cards load after the page, each area in its own request', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertInertia(fn ($page) => $page
            ->missingAll(['todayCards', 'salesCards', 'outletsCards', 'menuCards'])
            ->loadDeferredProps(fn ($cards) => $cards
                ->hasAll(['todayCards', 'salesCards', 'outletsCards', 'menuCards'])));

    $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertJsonPath('deferredProps', [
            'today' => ['todayCards'],
            'sales' => ['salesCards'],
            'outlets' => ['outletsCards'],
            'menu' => ['menuCards'],
        ]);
});

test('a saved layout\'s cards load by area, each area in its own request', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    DashboardLayout::store($user, [CardId::SalesNetSales, CardId::MenuMovers, CardId::SalesOrders, CardId::RewardsRewardCost]);

    $this->actingAs($user)
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps('sales', fn ($sales) => $sales
                ->where('salesCards', fn ($cards) => array_keys($cards->all()) === ['sales.net-sales', 'sales.orders'])
                ->missingAll(['menuCards', 'rewardsCards'])));

    $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertJsonPath('deferredProps', [
            'sales' => ['salesCards'],
            'menu' => ['menuCards'],
            'rewards' => ['rewardsCards'],
        ]);
});

test('without the CDP the library offers no Members or Rewards card', function () {
    config(['dashboard.local_cdp' => false]);
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('library', fn ($library) => array_keys($library->all()) === array_keys(app(CardRegistry::class)->forPlan(false))
                && ! $library->has('members.active-members')
                && ! $library->has('rewards.reward-cost')
                && $library->has('sales.net-sales')));
});

test('dashboard filters the sales figures by outlet and channel from query params', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
    ]);

    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'channel' => 'pos', 'total_orders' => 2, 'net_sales' => 200],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'total_orders' => 3, 'net_sales' => 300],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-b', 'channel' => 'pos', 'total_orders' => 4, 'net_sales' => 400],
    ]);

    $this->actingAs($user)
        ->get(route('home', array_merge(may2026PeriodQueryParams(), [
            'outlets' => ['outlet-a'],
            'channels' => ['pos'],
        ])))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard/DashboardView')
            ->has('filters', fn ($filters) => $filters
                ->where('outlets', ['outlet-a'])
                ->where('channels', ['pos'])
                ->where('orderTypes', ['all-order-types'])
                ->where('period', 'monthly')
                ->where('startDate', '2026-05-01')
                ->where('endDate', '2026-05-31')
                ->etc())
            ->loadDeferredProps('sales', fn ($cards) => $cards
                ->where('salesCards', fn ($sales) => $sales['sales.orders']['metric']['value'] === 2
                    && $sales['sales.net-sales']['metric']['value'] === 200)));
});

test('outlet filter options come from dim_outlets for authenticated tenant', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'display_name' => 'KLCC'],
        ['source_outlet_id' => 'outlet-d', 'outlet_name' => 'Unsold Outlet'],
    ]);
    seedDimOutlets($otherTenant->id, [
        ['source_outlet_id' => 'other-outlet', 'outlet_name' => 'Other Tenant Outlet'],
    ]);

    seedMonthlySalesRows($tenant->id, [
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'KLCC',
            'channel' => 'grab',
            'order_type' => 'delivery',
            'total_orders' => 1,
            'net_sales' => 100,
        ],
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'KLCC',
            'channel' => 'store',
            'order_type' => 'delivery',
            'total_orders' => 1,
            'net_sales' => 50,
        ],
    ]);

    $this->actingAs($user)
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('filterOptions', fn ($filterOptions) => $filterOptions
                ->has('outlets', 3)
                ->where('outlets.0.id', 'all-outlets')
                ->where('outlets.1.id', 'outlet-a')
                ->where('outlets.1.label', 'KLCC')
                ->where('outlets.1.region', null)
                ->where('outlets.2.id', 'outlet-d')
                ->where('outlets.2.label', 'Unsold Outlet')
                ->has('channels', 3)
                ->where('channels.0.id', 'all-channels')
                ->where('channels.1.id', 'grab')
                ->where('channels.1.label', 'GrabFood')
                ->where('channels.2.id', 'store')
                ->where('channels.2.label', 'In-store')
                ->has('orderTypes', 2)
                ->where('orderTypes.0.id', 'all-order-types')
                ->where('orderTypes.1.id', 'delivery')
                ->where('orderTypes.1.label', 'Delivery')
                ->etc()));
});

test('the rail counts the Tenant\'s outlets still trading on the business day', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    // 23:30 UTC on 14 May is already 15 May in Kuala Lumpur.
    $this->travelTo(Carbon::parse('2026-05-14 23:30:00', 'UTC'));

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'trading', 'outlet_name' => 'Trading'],
        ['source_outlet_id' => 'last-day-today', 'stop_operation_date' => '2026-05-15'],
        ['source_outlet_id' => 'closing-later', 'stop_operation_date' => '2090-12-31'],
        ['source_outlet_id' => 'closed', 'stop_operation_date' => '2026-05-14'],
    ]);
    seedDimOutlets($otherTenant->id, [
        ['source_outlet_id' => 'other-outlet'],
    ]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('auth.user.outletCount', 3));
});

test('dashboard requires authentication', function () {
    $this->get(route('home'))
        ->assertRedirect(route('login'));
});

test('pages whose figures run to the last Sync carry today, in the business timezone; pages to the Watermark carry none', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    // 23:30 UTC on 14 May is already 15 May in Kuala Lumpur.
    $this->travelTo(Carbon::parse('2026-05-14 23:30:00', 'UTC'));

    $this->actingAs($user)
        ->get(route('sales', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('today', '2026-05-15'));

    $this->actingAs($user)
        ->get(route('members', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('today', null));
});
