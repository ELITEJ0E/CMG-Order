<?php

use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| Ordering Habits (CDP hi-fi v1.0 `habits.html` and its figure pages; HITL 3 group A, A4): Member orders at the outlets
| picked; Orders per Member, the Median Visit Cadence and the Repeat Rate brand-wide; when Members order, what they buy
| together, and how much of it a Voucher paid for. The period is the 28 days to 28 Oct, from 1 Oct; the period before
| 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');

    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4);
    WarehouseMarts::ordersDay(3, '2026-10-28', 5, 5, ['outlet_id' => 'OUT-2']);
    WarehouseMarts::ordersDay(3, '2026-09-15', 8, 2);

    // Gold orders 3 times, once on a Voucher (often); Silver once (never); Bronze twice at OUT-2, both on a Voucher
    // (mostly); one with no tier 5 times, once on a Voucher (now and then). In the period before, Gold once.
    $this->gold = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'GOLD', 'main_channel' => 'pos'])['member_id'];
    $this->silver = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'SILVER', 'main_channel' => 'pos'])['member_id'];
    $this->bronze = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'BRONZE', 'main_channel' => 'mini_program'])['member_id'];
    $this->none = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => null, 'main_channel' => 'pos'])['member_id'];
    $day = fn (string $member, string $date, int $visits, int $used, array $facts = []) => WarehouseMarts::daily([
        'tenant_id' => 3, 'member_id' => $member, 'business_date' => $date, 'visits' => $visits, 'voucher_visits' => $used, ...$facts,
    ]);
    $day($this->gold, '2026-10-02', 2, 1);
    $day($this->gold, '2026-10-10', 1, 0);
    $day($this->silver, '2026-10-05', 1, 0);
    $day($this->bronze, '2026-10-28', 2, 2, ['outlet_id' => 'OUT-2', 'channel' => 'mini_program']);
    $day($this->none, '2026-10-20', 4, 1);
    $day($this->none, '2026-10-21', 1, 0);
    $day($this->gold, '2026-09-15', 1, 0);
    // Another Tenant's.
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => $this->gold, 'business_date' => '2026-10-02', 'visits' => 50]);

    // Gaps between orders: Gold's two orders on the 2nd are 0 apart, then 8 days to the 10th; the one with no tier 2
    // then 1 day apart; Gold's first order has no gap. In the period before, one 30-day gap.
    foreach ([[$this->gold, '2026-10-02', null], [$this->gold, '2026-10-02', 0], [$this->gold, '2026-10-10', 8], [$this->none, '2026-10-20', 2], [$this->none, '2026-10-21', 1], [$this->gold, '2026-09-15', 30]] as [$member, $date, $gap]) {
        WarehouseMarts::orderGap(['tenant_id' => 3, 'member_id' => $member, 'business_date' => $date, 'gap_days' => $gap]);
    }

    // When: Saturday 3 Oct 7pm is the busiest; Monday 5 Oct 9am; Thursday 1 Oct 8pm; Wednesday 28 Oct noon and 4pm at
    // OUT-2.
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-03', 'hour' => 19, 'member_orders' => 6]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-10', 'hour' => 19, 'member_orders' => 2]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-05', 'hour' => 9, 'member_orders' => 1]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-01', 'hour' => 20, 'member_orders' => 3]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-28', 'hour' => 12, 'member_orders' => 4, 'outlet_id' => 'OUT-2']);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-28', 'hour' => 16, 'member_orders' => 2, 'outlet_id' => 'OUT-2']);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-09-26', 'hour' => 19, 'member_orders' => 90]);

    // What: 8 orders of nasi lemak with teh tarik, 4 of nasi lemak alone, 8 of a breakfast set's roti canai and kopi
    // o (one combo, never a pair), 8 of kopi o alone at OUT-2, and 9 of mee goreng with kopi o before the dates.
    $orders = fn (string $prefix, int $count, array $items, array $facts = []) => collect(range(1, $count))
        ->each(fn (int $n) => WarehouseMarts::orderItems("{$prefix}-{$n}", $items, ['tenant_id' => 3, 'business_date' => '2026-10-02', ...$facts]));
    $orders('nasi-teh', 8, ['NASI-LEMAK', 'TEH-TARIK']);
    $orders('nasi', 4, ['NASI-LEMAK']);
    $orders('set', 8, ['ROTI-CANAI', 'KOPI-O'], ['combo_id' => 'SET-BREAKFAST']);
    $orders('kopi', 8, ['KOPI-O'], ['outlet_id' => 'OUT-2']);
    $orders('mee', 9, ['MEE-GORENG', 'KOPI-O'], ['business_date' => '2026-09-20']);
});

test('the page reads Member orders, the brand-wide figures by point, when Members order, what they buy together and their Voucher use', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/habits?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Orders/Habits')
        ->where('outlets.picked', null)
        ->where('habits.memberOrders.now', 9)
        ->where('habits.memberOrders.before', 2)
        ->has('habits.memberOrders.series', 28)
        ->where('habits.memberOrders.series.1', 4)
        ->where('habits.members.now', ['orders' => 11, 'members' => 4, 'repeat' => 3])
        ->where('habits.members.before', ['orders' => 1, 'members' => 1, 'repeat' => 0])
        ->has('habits.members.series', 28)
        // 2 Oct is point 1: Gold's two orders that day.
        ->where('habits.members.series.1', ['orders' => 2, 'members' => 1, 'repeat' => 1])
        ->where('habits.members.series.0', ['orders' => 0, 'members' => 0, 'repeat' => 0])
        // The median of 0, 8, 2 and 1 days.
        ->where('habits.cadence.now', 1.5)
        ->where('habits.cadence.before', 30)
        ->where('habits.cadence.series.9', 8)
        ->where('habits.cadence.series.1', 0)
        ->where('habits.cadence.series.0', null)
        ->where('habits.heat.busiest', ['weekday' => 6, 'hour' => 19])
        // Monday to Thursday has orders at 9am and 8pm only: 10am to noon is the first quiet two hours from 8am.
        ->where('habits.heat.quietest', 10)
        ->where('habits.heat.cells', [
            ['weekday' => 1, 'hour' => 9, 'orders' => 1],
            ['weekday' => 3, 'hour' => 12, 'orders' => 4],
            ['weekday' => 3, 'hour' => 16, 'orders' => 2],
            ['weekday' => 4, 'hour' => 20, 'orders' => 3],
            ['weekday' => 6, 'hour' => 19, 'orders' => 8],
        ])
        ->where('habits.together.orders', 28)
        ->where('habits.together.items', [
            ['item' => 'KOPI-O', 'orders' => 16],
            ['item' => 'NASI-LEMAK', 'orders' => 12],
            ['item' => 'ROTI-CANAI', 'orders' => 8],
            ['item' => 'TEH-TARIK', 'orders' => 8],
        ])
        // 8 orders together of 28, against 12 and 8 alone: 8 × 28 / (12 × 8) = 2.33 times chance.
        ->where('habits.together.pairs', fn ($pairs) => count($pairs) === 1
            && $pairs[0]['first'] === 'NASI-LEMAK' && $pairs[0]['second'] === 'TEH-TARIK' && $pairs[0]['together'] === 8
            && abs($pairs[0]['attach'] - 8 / 12) < 1e-9 && abs($pairs[0]['lift'] - 8 * 28 / 96) < 1e-9)
        ->where('habits.together.addOns.TEH-TARIK.0.second', 'NASI-LEMAK')
        ->where('habits.together.addOns.TEH-TARIK.0.attach', 1)
        ->missing('habits.together.addOns.KOPI-O')
        ->where('habits.reliance', ['never' => 1, 'sometimes' => 1, 'often' => 1, 'mostly' => 1])
        ->has('itemNames'));
});

test('the outlets picked keep their Member orders, heatmap, baskets and Voucher use; the brand-wide figures stay', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/habits?period=28&outlets=OUT-2')->assertOk()->assertInertia(fn ($page) => $page
        ->where('outlets.picked', ['OUT-2'])
        ->where('habits.memberOrders.now', 5)
        ->where('habits.members.now', ['orders' => 11, 'members' => 4, 'repeat' => 3])
        ->where('habits.cadence.now', 1.5)
        ->where('habits.heat.cells', [['weekday' => 3, 'hour' => 12, 'orders' => 4], ['weekday' => 3, 'hour' => 16, 'orders' => 2]])
        // Open from noon to 4pm: the quiet morning hours are before opening, so 1pm to 3pm.
        ->where('habits.heat.quietest', 13)
        ->where('habits.together.orders', 8)
        ->where('habits.together.pairs', [])
        ->where('habits.reliance', ['never' => 0, 'sometimes' => 0, 'often' => 0, 'mostly' => 1]));
});

test('Discount Reliance comes only with the Mobile App, and no orders leave the heatmap empty', function () {
    signInToTenant($this->tenant, ['analyst'], ['cdp']);
    // No orders at all: a warehouse with none loaded.
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');

    $this->get('/orders/habits?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('habits.reliance', null)
        ->where('habits.memberOrders.now', 0)
        ->where('habits.heat', ['cells' => [], 'busiest' => null, 'quietest' => null])
        ->where('habits.together', ['orders' => 0, 'items' => [], 'pairs' => [], 'addOns' => []]));
});

test('a figure page reads its line by point against the period before, then each tier and preferred order channel over its weight', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/habits/orders-per-member?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Orders/HabitsMeasure')
        ->where('measure', 'orders-per-member')
        ->where('parts', ['tier', 'channel'])
        ->where('reading.now', 2.75)
        ->where('reading.before', 1)
        ->has('reading.series.ordersPerMember', 28)
        ->where('reading.series.ordersPerMember.1', 2)
        ->where('reading.series.ordersPerMember.0', null)
        ->where('reading.series.uniqueMembers.1', 1)
        ->where('reading.previous.12', 1)
        ->where('reading.breakdown.tier', fn ($rows) => collect($rows)->keyBy('key')->sortKeys()->all() === [
            '' => ['key' => '', 'now' => 5, 'before' => null, 'weight' => 1],
            'BRONZE' => ['key' => 'BRONZE', 'now' => 2, 'before' => null, 'weight' => 1],
            'GOLD' => ['key' => 'GOLD', 'now' => 3, 'before' => 1, 'weight' => 1],
            'SILVER' => ['key' => 'SILVER', 'now' => 1, 'before' => null, 'weight' => 1],
        ])
        ->has('tierNames'));

    $this->get('/orders/habits/repeat-rate?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.now', 0.75)
        ->where('reading.before', 0)
        ->where('reading.breakdown.channel', fn ($rows) => collect($rows)->pluck('now', 'key')->sortKeys()->all() === ['mini_program' => 1, 'pos' => 2 / 3]));

    // A cadence's weight is the gaps its median is read from.
    $this->get('/orders/habits/visit-cadence?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.now', 1.5)
        ->where('reading.before', 30)
        ->where('reading.breakdown.tier', fn ($rows) => collect($rows)->keyBy('key')->map(fn ($row) => [$row['now'], $row['weight']])->sortKeys()->all() === [
            '' => [1.5, 2],
            'GOLD' => [4, 2],
        ]));
});

test('Member Orders opens Member Contribution\'s page, and an unknown figure page is not found', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/habits/member-orders?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Orders/ContributionMeasure')
        ->where('measure', 'member-orders')
        ->where('contribution.now.memberOrders', 9));
    $this->get('/orders/habits/busiest-time')->assertNotFound();
    $this->get('/orders/contribution/member-orders')->assertNotFound();
});

test('the edges: a pair under the lift or the minimum, add-ons by attach rate, the bands\' bounds, orders only after midnight, other Tenants', function () {
    signInToTenant($this->tenant, ['analyst']);

    // At OUT-3 only, so the outlet keeps them apart from the rest. Apple with banana 8 times and with egg 9 times, but
    // apple is in 25 of 32 orders, so neither is 1.5 times chance; cake with date only 7 times.
    $orders = fn (string $prefix, int $count, array $items, int $tenant = 3) => collect(range(1, $count))
        ->each(fn (int $n) => WarehouseMarts::orderItems("{$prefix}-{$n}", $items, ['tenant_id' => $tenant, 'business_date' => '2026-10-06', 'outlet_id' => 'OUT-3']));
    WarehouseMarts::ordersDay(3, '2026-10-06', 32, 32, ['outlet_id' => 'OUT-3']);
    $orders('ab', 8, ['APPLE', 'BANANA']);
    $orders('ae', 9, ['APPLE', 'EGG']);
    $orders('a', 8, ['APPLE']);
    $orders('cd', 7, ['CAKE', 'DATE']);
    $orders('other-tenant', 20, ['CAKE', 'DATE'], 4);

    // Late night only: 1am on Tuesday's business day, so no hour of the day is open.
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-06', 'hour' => 1, 'member_orders' => 3, 'outlet_id' => 'OUT-3']);
    WarehouseMarts::ordersHour(['tenant_id' => 4, 'business_date' => '2026-10-06', 'hour' => 12, 'member_orders' => 50, 'outlet_id' => 'OUT-3']);

    // A Voucher on 1 of 4 orders and on 1 of 2 are both often (25% to 50%, both ends in); 1 of 5 is now and then.
    foreach ([[4, 1], [2, 1], [5, 1]] as [$visits, $used]) {
        $member = WarehouseMarts::profile(['tenant_id' => 3])['member_id'];
        WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $member, 'business_date' => '2026-10-06', 'outlet_id' => 'OUT-3', 'visits' => $visits, 'voucher_visits' => $used]);
    }

    $this->get('/orders/habits?period=28&outlets=OUT-3')->assertOk()->assertInertia(fn ($page) => $page
        ->where('habits.heat', ['cells' => [['weekday' => 2, 'hour' => 1, 'orders' => 3]], 'busiest' => ['weekday' => 2, 'hour' => 1], 'quietest' => null])
        ->where('habits.together.orders', 32)
        ->where('habits.together.pairs', [])
        ->where('habits.together.addOns.APPLE', fn ($addOns) => collect($addOns)->map(fn ($pair) => [$pair['second'], $pair['together']])->all() === [['EGG', 9], ['BANANA', 8]])
        ->missing('habits.together.addOns.CAKE')
        ->where('habits.reliance', ['never' => 0, 'sometimes' => 1, 'often' => 2, 'mostly' => 0]));
});

test('the trading day starts at 7am, as Breakfast does: an order at 6am closes the night before, so the day is open late', function () {
    signInToTenant($this->tenant, ['analyst']);

    // At OUT-4 only: Tuesday 6 Oct at 6am and noon. 6am is the night's, so open from noon to the small hours, and the
    // quietest two hours are the first after noon with none (from 8am, were 6am the day's).
    WarehouseMarts::ordersDay(3, '2026-10-06', 7, 7, ['outlet_id' => 'OUT-4']);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-06', 'hour' => 6, 'member_orders' => 2, 'outlet_id' => 'OUT-4']);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-06', 'hour' => 12, 'member_orders' => 5, 'outlet_id' => 'OUT-4']);

    $this->get('/orders/habits?period=28&outlets=OUT-4')->assertOk()->assertInertia(fn ($page) => $page
        ->where('habits.heat.cells', [['weekday' => 2, 'hour' => 6, 'orders' => 2], ['weekday' => 2, 'hour' => 12, 'orders' => 5]])
        ->where('habits.heat.quietest', 13));
});

test('dates the first order cuts compare nothing', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/orders/habits?period=364')->assertOk()->assertInertia(fn ($page) => $page
        ->where('habits.memberOrders.before', null)
        ->where('habits.memberOrders.previous', null)
        ->where('habits.members.before', null)
        ->where('habits.cadence.before', null)
        ->where('habits.cadence.previous', null)
        ->where('habits.members.now.members', 4));

    $this->get('/orders/habits/repeat-rate?period=364')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.before', null)
        ->where('reading.previous', null)
        ->where('reading.breakdown.tier.0.before', null));
});
