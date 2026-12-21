<?php

use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| The Acquisition Funnel's page (CDP hi-fi v1.0 `acquisition-funnel.html`; HITL 3 group A, A2): the period's orders,
| the Members' orders and the Members behind them, each against the period before, then Member Share of Orders by
| outlet and by order channel. With the Mobile App it ends with App Users, and ranks App Use the same way (HITL 14).
| The period is the 28 days to 28 Oct, from 1 Oct; the period before 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
});

test('the steps count the period and the period before; each part has its orders and Members\' orders in both', function () {
    signInToTenant($this->tenant, ['analyst']);

    // In the dates: 10 at OUT-1 by POS (4 Members'), 6 at OUT-2 in the mini program (6), 2 at OUT-1 in the app (0).
    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4);
    WarehouseMarts::ordersDay(3, '2026-10-20', 6, 6, ['outlet_id' => 'OUT-2', 'channel' => 'mini_program', 'order_type' => 'pickup']);
    WarehouseMarts::ordersDay(3, '2026-10-28', 2, 0, ['channel' => 'app']);
    // The period before: OUT-1 by POS only; OUT-3 had orders then and none now. Outside both, and another Tenant.
    WarehouseMarts::ordersDay(3, '2026-09-15', 8, 2);
    WarehouseMarts::ordersDay(3, '2026-09-03', 5, 5, ['outlet_id' => 'OUT-3']);
    WarehouseMarts::ordersDay(3, '2026-09-02', 99, 99);
    WarehouseMarts::ordersDay(4, '2026-10-02', 500, 500);

    // Members behind the orders: two in the dates (one twice), one in the period before.
    $a = WarehouseMarts::profile(['tenant_id' => 3])['member_id'];
    $b = WarehouseMarts::profile(['tenant_id' => 3])['member_id'];
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $a, 'business_date' => '2026-10-02', 'visits' => 1]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $a, 'business_date' => '2026-10-20', 'visits' => 1]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $b, 'business_date' => '2026-10-28', 'visits' => 1]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $b, 'business_date' => '2026-09-15', 'visits' => 1]);

    $this->get('/lifecycle/acquisition-funnel?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Funnel')
        ->where('period.days', 28)
        ->where('funnel.steps.now', ['orders' => 18, 'memberOrders' => 10, 'members' => 2, 'appUsers' => 0])
        ->where('funnel.steps.before', ['orders' => 13, 'memberOrders' => 7, 'members' => 1, 'appUsers' => 0])
        ->where('funnel.breakdown.outlet', fn ($rows) => collect($rows)->keyBy('key')->sortKeys()->all() === [
            'OUT-1' => ['key' => 'OUT-1', 'now' => ['orders' => 12, 'memberOrders' => 4], 'before' => ['orders' => 8, 'memberOrders' => 2]],
            'OUT-2' => ['key' => 'OUT-2', 'now' => ['orders' => 6, 'memberOrders' => 6], 'before' => ['orders' => 0, 'memberOrders' => 0]],
            'OUT-3' => ['key' => 'OUT-3', 'now' => ['orders' => 0, 'memberOrders' => 0], 'before' => ['orders' => 5, 'memberOrders' => 5]],
        ])
        ->where('funnel.breakdown.channel', fn ($rows) => collect($rows)->keyBy('key')->map(fn ($row) => [$row['now']['orders'], $row['now']['memberOrders']])->sortKeys()->all() === [
            'app' => [2, 0], 'mini_program' => [6, 6], 'pos' => [10, 4],
        ]));
});

test('with the period before cut by the first order, nothing is compared', function () {
    signInToTenant($this->tenant, ['analyst']);
    // The year to 28 Oct starts before the first order (1 Jan), so it is cut and has no period before.
    WarehouseMarts::ordersDay(3, '2026-10-12', 3, 1);

    $this->get('/lifecycle/acquisition-funnel?period=364')->assertOk()->assertInertia(fn ($page) => $page
        ->where('funnel.steps.now', ['orders' => 3, 'memberOrders' => 1, 'members' => 0, 'appUsers' => 0])
        ->where('funnel.steps.before', null)
        ->where('funnel.breakdown.outlet.0.before', null));
});

test('App Users are the Unique Members who also used the Mobile App in the same dates, ranked as App Use by outlet and by order channel', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4);

    $member = fn (array $days): string => tap(WarehouseMarts::profile(['tenant_id' => 3])['member_id'], function (string $id) use ($days): void {
        foreach ($days as $day => $where) {
            WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $id, 'business_date' => $day, ...$where]);
        }
    });
    // A ordered at OUT-1 and OUT-2 and used the app in the dates; B ordered at OUT-1 and used only the mini program; C
    // ordered at OUT-2 in the mini program and used the app twice; D used the app but ordered only in the period before.
    $a = $member(['2026-10-02' => [], '2026-10-10' => ['outlet_id' => 'OUT-2']]);
    $b = $member(['2026-10-03' => []]);
    $c = $member(['2026-10-04' => ['outlet_id' => 'OUT-2', 'channel' => 'mini_program'], '2026-09-10' => []]);
    $d = $member(['2026-09-10' => []]);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $a, 'business_date' => '2026-10-28']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $b, 'business_date' => '2026-10-03', 'app' => 'mini_program']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $c, 'business_date' => '2026-10-04']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $c, 'business_date' => '2026-10-05']);
    // In the period before C used the app on a day of its own; D used it in the dates, without an order in them.
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $c, 'business_date' => '2026-09-12']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $d, 'business_date' => '2026-10-15']);
    // Another Tenant's Member and app day.
    WarehouseMarts::appDay(['tenant_id' => 4, 'member_id' => $a, 'business_date' => '2026-10-02']);

    $this->get('/lifecycle/acquisition-funnel?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('funnel.steps.now.members', 3)
        ->where('funnel.steps.now.appUsers', 2)
        ->where('funnel.steps.before.members', 2)
        ->where('funnel.steps.before.appUsers', 1)
        ->where('funnel.appUse.outlet', fn ($rows) => collect($rows)->keyBy('key')->sortKeys()->all() === [
            'OUT-1' => ['key' => 'OUT-1', 'now' => ['members' => 2, 'appUsers' => 1], 'before' => ['members' => 2, 'appUsers' => 1]],
            'OUT-2' => ['key' => 'OUT-2', 'now' => ['members' => 2, 'appUsers' => 2], 'before' => ['members' => 0, 'appUsers' => 0]],
        ])
        ->where('funnel.appUse.channel', fn ($rows) => collect($rows)->keyBy('key')->map(fn ($row) => [$row['now']['members'], $row['now']['appUsers']])->sortKeys()->all() === [
            'mini_program' => [1, 1], 'pos' => [2, 1],
        ]));

    // Without the Mobile App there are no App Users and no App Use.
    signInToTenant($this->tenant, ['analyst'], ['cdp']);
    $this->get('/lifecycle/acquisition-funnel?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('funnel.steps.now.appUsers', null)
        ->where('funnel.steps.before.appUsers', null)
        ->where('funnel.appUse', null));
});
