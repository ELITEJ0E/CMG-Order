<?php

use App\Analytics\OutletChoice;
use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| Member Contribution (CDP hi-fi v1.0 `contribution.html` and its four figure pages; HITL 3 group A, A3): each day's and
| each part's orders and Gross Sales, the Members' own beside, in the period and the one before, at the outlets picked.
| The period is the 28 days to 28 Oct, from 1 Oct; the period before 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');

    // In the dates: OUT-1 by POS dine-in, 10 orders (4 Members') for RM 300 (Members' RM 160); OUT-2 in the mini
    // program for pickup, 5 orders (5) for RM 250. The period before: OUT-1 by POS, 8 orders (2) for RM 200 (RM 60).
    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4, ['gross_sales' => 30000, 'member_gross_sales' => 16000]);
    WarehouseMarts::ordersDay(3, '2026-10-28', 5, 5, ['outlet_id' => 'OUT-2', 'channel' => 'mini_program', 'order_type' => 'pickup', 'gross_sales' => 25000, 'member_gross_sales' => 25000]);
    WarehouseMarts::ordersDay(3, '2026-09-15', 8, 2, ['gross_sales' => 20000, 'member_gross_sales' => 6000]);
    // Outside both, and another Tenant's.
    WarehouseMarts::ordersDay(3, '2026-09-02', 99, 99, ['gross_sales' => 99900, 'member_gross_sales' => 99900]);
    WarehouseMarts::ordersDay(4, '2026-10-02', 500, 500, ['gross_sales' => 500000, 'member_gross_sales' => 500000]);
});

test('the page reads each point (a day over 28 days, HITL 54), both periods\' totals and each part, the Members\' own beside', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/contribution?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Orders/Contribution')
        ->where('period.days', 28)
        ->where('outlets', ['options' => [['id' => 'OUT-1', 'name' => 'OUT-1'], ['id' => 'OUT-2', 'name' => 'OUT-2']], 'picked' => null])
        ->where('contribution.now', ['orders' => 15, 'memberOrders' => 9, 'sales' => 55000, 'memberSales' => 41000])
        ->where('contribution.before', ['orders' => 8, 'memberOrders' => 2, 'sales' => 20000, 'memberSales' => 6000])
        ->where('period.interval', 'day')
        ->has('contribution.series', 28)
        ->where('contribution.series.1', ['orders' => 10, 'memberOrders' => 4, 'sales' => 30000, 'memberSales' => 16000])
        ->where('contribution.series.0', ['orders' => 0, 'memberOrders' => 0, 'sales' => 0, 'memberSales' => 0])
        // 15 Sep is day 13 of the period before, which starts 3 Sep.
        ->where('contribution.previous.12', ['orders' => 8, 'memberOrders' => 2, 'sales' => 20000, 'memberSales' => 6000])
        ->where('contribution.breakdown.channel', fn ($rows) => collect($rows)->keyBy('key')->sortKeys()->all() === [
            'mini_program' => ['key' => 'mini_program', 'now' => ['orders' => 5, 'memberOrders' => 5, 'sales' => 25000, 'memberSales' => 25000], 'before' => ['orders' => 0, 'memberOrders' => 0, 'sales' => 0, 'memberSales' => 0]],
            'pos' => ['key' => 'pos', 'now' => ['orders' => 10, 'memberOrders' => 4, 'sales' => 30000, 'memberSales' => 16000], 'before' => ['orders' => 8, 'memberOrders' => 2, 'sales' => 20000, 'memberSales' => 6000]],
        ])
        ->where('contribution.breakdown.orderType', fn ($rows) => collect($rows)->pluck('now.sales', 'key')->sortKeys()->all() === ['dine_in' => 30000, 'pickup' => 25000])
        ->where('contribution.breakdown.outlet', fn ($rows) => collect($rows)->pluck('now.orders', 'key')->sortKeys()->all() === ['OUT-1' => 10, 'OUT-2' => 5]));

    // 91 days draw 13 weeks, each the sum of its days, so the points add up to the period's total.
    $this->get('/orders/contribution?period=91')->assertInertia(fn ($page) => $page
        ->where('period.interval', 'week')
        ->where('contribution', fn ($reading) => count($reading['series']) === 13
            && collect($reading['series'])->sum('orders') === $reading['now']['orders']
            && collect($reading['series'])->sum('memberSales') === $reading['now']['memberSales']
            && $reading['now']['orders'] > 0));
});

test('the outlets picked keep only their orders; a figure page splits the Members\' by their tier now', function () {
    signInToTenant($this->tenant, ['analyst']);

    $gold = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'GOLD'])['member_id'];
    $none = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => null])['member_id'];
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $gold, 'business_date' => '2026-10-28', 'outlet_id' => 'OUT-2', 'visits' => 3, 'gross_sales' => 15000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $none, 'business_date' => '2026-10-28', 'outlet_id' => 'OUT-2', 'visits' => 2, 'gross_sales' => 10000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $gold, 'business_date' => '2026-10-02', 'outlet_id' => 'OUT-1', 'visits' => 4, 'gross_sales' => 16000]);

    $this->get('/orders/contribution/member-sales?period=28&outlets=OUT-2')->assertOk()->assertInertia(fn ($page) => $page->component('Orders/ContributionMeasure')
        ->where('measure', 'member-sales')
        ->where('outlets.picked', ['OUT-2'])
        ->where('contribution.now', ['orders' => 5, 'memberOrders' => 5, 'sales' => 25000, 'memberSales' => 25000])
        ->where('contribution.before', ['orders' => 0, 'memberOrders' => 0, 'sales' => 0, 'memberSales' => 0])
        ->where('contribution.breakdown.tier', fn ($rows) => collect($rows)->keyBy('key')->map(fn ($row) => $row['now'])->sortKeys()->all() === [
            '' => ['orders' => 2, 'memberOrders' => 2, 'sales' => 10000, 'memberSales' => 10000],
            'GOLD' => ['orders' => 3, 'memberOrders' => 3, 'sales' => 15000, 'memberSales' => 15000],
        ])
        ->has('tierNames'));

    // None picked is every outlet (Clear shows all, the user 2026-11-25).
    $all = $this->get('/orders/contribution?period=28')->inertiaProps('contribution.now');
    $this->get('/orders/contribution?period=28&outlets=,')->assertOk()->assertInertia(fn ($page) => $page
        ->where('outlets.picked', null)
        ->where('contribution.now', $all));
});

test('an unknown figure page is not found, and the period before cut by the first order compares nothing', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/contribution/guest-aov')->assertNotFound();
    $this->get('/orders/contribution/member-aov?period=364')->assertOk()->assertInertia(fn ($page) => $page
        ->where('contribution.before', null)
        ->where('contribution.previous', null)
        ->where('contribution.breakdown.channel.0.before', null));
});

test('picking every outlet, or none, is all of them; an outlet the Tenant never had is dropped', function () {
    $ids = ['OUT-1', 'OUT-2'];

    expect(OutletChoice::picked(null, $ids))->toBeNull()
        ->and(OutletChoice::picked('', $ids))->toBeNull()
        ->and(OutletChoice::picked('OUT-2,OUT-1', $ids))->toBeNull()
        ->and(OutletChoice::picked('OUT-2, OUT-9', $ids))->toBe(['OUT-2'])
        ->and(OutletChoice::picked(',', $ids))->toBeNull()
        ->and(OutletChoice::picked('OUT-9', $ids))->toBeNull();
});
