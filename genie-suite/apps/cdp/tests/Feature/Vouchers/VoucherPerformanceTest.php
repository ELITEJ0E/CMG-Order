<?php

use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    CurrentTenant::run(3, fn () => PosOrder::factory()->create(['tenant_id' => 3, 'business_date' => '2026-04-01', 'completed_at' => '2026-04-01T04:00:00Z']));
});

test('Voucher Performance reads every Voucher by its page\'s rules: the totals against the period before, who used them, whether they came back, and each Voucher\'s own figures (HITL 3 group A)', function () {
    [$new, $lapsed, $regular, $earlier, $unused] = Member::factory()->for($this->tenant)->count(5)->create()->all();
    $a = makeVoucher(['name' => 'RM5 off']);
    $b = makeVoucher(['name' => 'Teh Tarik']);
    issueVoucher($a, $new, $lapsed, $regular, $earlier, $unused);
    issueVoucher($b, $new);
    // The period is the 91 days to 27 Oct, from 29 Jul; the one before runs from 29 Apr to 28 Jul.
    CurrentTenant::run(3, fn () => copyOf($a, $earlier)->forceFill(['issued_at' => '2026-07-10T02:00:00Z'])->save());

    orderOn($earlier, '2026-07-20', ['collected' => 2000], copyOf($a, $earlier));
    orderOn($new, '2026-10-20', ['collected' => 4000], copyOf($a, $new));
    orderOn($new, '2026-10-25', [], copyOf($b, $new));
    orderOn($lapsed, '2026-06-01');
    orderOn($lapsed, '2026-09-01', [], copyOf($a, $lapsed));
    orderOn($lapsed, '2026-09-10');
    orderOn($regular, '2026-08-20');
    orderOn($regular, '2026-08-25', [], copyOf($a, $regular));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', '!=', $unused->id)->update(['status' => 'used', 'used_at' => now()]));
    WarehouseMarts::stagePeriod(['tenant_id' => 3, 'member_id' => $lapsed->id, 'stage' => 'dormant', 'started_on' => '2026-08-01']);
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/performance?period=91')->assertInertia(fn ($page) => $page->component('Vouchers/Performance')
        ->where('hasVouchers', true)
        ->where('period.start', '2026-07-29')
        // Four uses; five copies issued in the period, four of them used since.
        ->where('performance.now', ['used' => 4, 'discount' => 2000, 'sales' => 13000, 'roi' => 5.5, 'issued' => 5, 'useRate' => 0.8])
        ->where('performance.before', ['used' => 1, 'discount' => 500, 'sales' => 2000, 'roi' => 3, 'issued' => 1, 'useRate' => 1])
        // 91 days draw 13 weeks counted back from 27 Oct (HITL 54): day N of the period is in week N / 7.
        ->where('period.interval', 'week')
        ->where('performance.series.used', fn ($used) => count($used) === 13 && $used[4] === 1 && $used[11] === 1 && $used[12] === 1 && $used->sum() === 4)
        ->where('performance.series.issued', fn ($issued) => $issued[12] === 5)
        // New on the first order; Won Back from Dormant; the second Voucher's use on a later order is a Regular's.
        ->where('performance.who', ['new' => 1, 'wonBack' => 1, 'regular' => 2])
        // Each use counts (the user, 2026-11-25): the new Member's two uses, with no order since, are both too soon.
        ->where('performance.repeat', ['within30' => 1, 'within60' => 0, 'notBack' => 1, 'tooSoon' => 2])
        ->where('performance.vouchers', [
            [
                'id' => $a->id, 'name' => 'RM5 off', 'kind' => 'discount', 'status' => 'active',
                'used' => 3, 'discount' => 1500, 'sales' => 10000, 'roi' => 8500 / 1500, 'issued' => 4, 'useRate' => 0.75,
                'users' => 3, 'who' => ['new' => 1, 'wonBack' => 1, 'regular' => 1],
                // Its new Member's use is too soon to tell, so of the two judged, one was followed within 30 days.
                'judged' => 2, 'back30' => 0.5, 'back60' => 0.5,
            ],
            [
                'id' => $b->id, 'name' => 'Teh Tarik', 'kind' => 'discount', 'status' => 'active',
                'used' => 1, 'discount' => 500, 'sales' => 3000, 'roi' => 5, 'issued' => 1, 'useRate' => 1,
                'users' => 1, 'who' => ['new' => 0, 'wonBack' => 0, 'regular' => 1],
                'judged' => 0, 'back30' => null, 'back60' => null,
            ],
        ])
        ->where('nav.voucherAnalytics', true));
});

test('Voucher Performance is for every CDP user of a Tenant with the Mobile App, who open its Vouchers to read; only those who manage Vouchers act on one', function () {
    $voucher = makeVoucher();

    signInToTenant($this->tenant, ['marketer'], ['cdp']);
    $this->get('/vouchers/performance')->assertForbidden();
    $this->get("/vouchers/{$voucher->id}")->assertForbidden();

    signInToTenant($this->tenant, ['analyst']);
    $this->get('/vouchers/performance')->assertOk()->assertInertia(fn ($page) => $page->where('nav.voucherAnalytics', true)->where('nav.vouchers', false));
    // HITL 53: the Voucher opens to read; All Vouchers, editing and every action stay with staff who manage Vouchers.
    $this->get("/vouchers/{$voucher->id}")->assertOk()->assertInertia(fn ($page) => $page->component('Vouchers/Show')->where('voucher.id', $voucher->id));
    $this->get("/vouchers/{$voucher->id}?tab=terms")->assertOk();
    $this->get('/vouchers')->assertForbidden();
    $this->get("/vouchers/{$voucher->id}/edit")->assertForbidden();
    $this->post("/vouchers/{$voucher->id}/pause")->assertForbidden();
    $this->post("/vouchers/{$voucher->id}/end")->assertForbidden();
});

test('with no Voucher yet the page says so', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/performance')->assertInertia(fn ($page) => $page->where('hasVouchers', false));
});

test('Voucher ROI counts only the order sales of uses that cost a discount: a bonus points use adds to Voucher Order Sales, not to ROI (VC-3)', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $discount = makeVoucher(['name' => 'RM5 off']);
    $bonus = makeVoucher(['name' => 'Double points']);
    issueVoucher($discount, $member);
    issueVoucher($bonus, $member);
    orderOn($member, '2026-10-20', ['collected' => 4000], copyOf($discount, $member));
    // Its copy took nothing off the bill, as a bonus points Voucher's.
    orderOn($member, '2026-10-21', ['collected' => 5000], copyOf($bonus, $member), ['discount' => 0]);
    CurrentTenant::run(3, fn () => MemberVoucher::query()->update(['status' => 'used', 'used_at' => now()]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/performance?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.now.used', 2)
        ->where('performance.now.sales', 9000)
        ->where('performance.now.roi', (4000 - 500) / 500)
        ->where('performance.vouchers', fn ($vouchers) => collect($vouchers)->firstWhere('name', 'Double points')['roi'] === null));
    $this->get('/vouchers/performance/voucher-roi?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.now.roi', (4000 - 500) / 500)
        ->where('performance.breakdown.voucher', fn ($parts) => collect($parts)->firstWhere('key', (string) $bonus->id)['now'] === ['used' => 1, 'discount' => 0, 'sales' => 5000, 'discountedSales' => 0]));
});

test('Voucher Order Sales is the order\'s value before the discount, its Gross Sales, whatever was collected or refunded; Voucher ROI moves with it (PV-40)', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher(['name' => 'RM5 off']);
    issueVoucher($voucher, $member);
    orderOn($member, '2026-10-20', ['gross' => 6000, 'collected' => 5500, 'refunded' => 1000], copyOf($voucher, $member));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->update(['status' => 'used', 'used_at' => now()]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/performance?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.now.sales', 6000)
        ->where('performance.now.roi', (6000 - 500) / 500));
});

test('two uses of one Voucher on one order count each use and its discount, but the order\'s sales once (V14)', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher(['name' => 'Buy 1 Free 1', 'stackable' => true]);
    issueVoucher($voucher, $member);
    $first = copyOf($voucher, $member);
    $order = orderOn($member, '2026-10-20', ['gross' => 6000, 'collected' => 5000], $first);
    // Its second copy, used on the same order.
    $second = CurrentTenant::run(3, fn (): MemberVoucher => tap($first->replicate(), fn (MemberVoucher $copy) => $copy->save()));
    CurrentTenant::run(3, fn () => Reservation::query()->create([
        'kind' => 'voucher', 'member_id' => $member->id, 'member_voucher_id' => $second->id, 'pos_order_id' => $order->pos_order_id,
        'outlet_id' => $order->outlet_id, 'discount' => 500, 'currency' => 'MYR', 'status' => 'confirmed',
        'expires_at' => $order->completed_at, 'confirmed_at' => $order->completed_at,
    ]));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->update(['status' => 'used', 'used_at' => now()]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/performance?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.now.used', 2)
        ->where('performance.now.discount', 1000)
        ->where('performance.now.sales', 6000)
        ->where('performance.now.roi', (6000 - 1000) / 1000)
        ->where('performance.vouchers', fn ($vouchers) => collect($vouchers)->firstWhere('name', 'Buy 1 Free 1')['sales'] === 6000));
});
