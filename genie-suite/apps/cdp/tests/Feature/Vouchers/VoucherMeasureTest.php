<?php

use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    CurrentTenant::run(3, fn () => PosOrder::factory()->create(['tenant_id' => 3, 'business_date' => '2026-04-01', 'completed_at' => '2026-04-01T04:00:00Z']));
});

test('a Voucher Performance figure\'s page reads every figure day by day in both periods and splits the uses by Voucher, order channel, outlet and how the copy was given (HITL 3 group A, A1b)', function () {
    [$one, $two, $three] = Member::factory()->for($this->tenant)->count(3)->create()->all();
    $a = makeVoucher(['name' => 'RM5 off']);
    $b = makeVoucher(['name' => 'Free drink']);
    issueVoucher($a, $one, $two, $three);
    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->issue($b->id, [$one->id], IssueSource::reward(1, 'Free drink')));
    // The period is the 91 days to 27 Oct, from 29 Jul; the one before runs from 29 Apr to 28 Jul.
    CurrentTenant::run(3, fn () => copyOf($a, $three)->forceFill(['issued_at' => '2026-07-10T02:00:00Z'])->save());

    orderOn($three, '2026-07-20', ['collected' => 2000, 'outlet_id' => 'OUT-1', 'channel' => 'pos'], copyOf($a, $three));
    orderOn($two, '2026-09-01', ['outlet_id' => 'OUT-1', 'channel' => 'pos'], copyOf($a, $two));
    orderOn($one, '2026-10-20', ['collected' => 4000, 'outlet_id' => 'OUT-2', 'channel' => 'app'], copyOf($a, $one));
    orderOn($one, '2026-10-25', ['outlet_id' => 'OUT-1', 'channel' => 'pos'], copyOf($b, $one));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->update(['status' => 'used', 'used_at' => now()]));
    signInToTenant($this->tenant, ['analyst']);

    // Every use here cost a discount, so all its sales count for Voucher ROI (VC-3).
    $parts = fn (int $used, int $discount, int $sales): array => ['used' => $used, 'discount' => $discount, 'sales' => $sales, 'discountedSales' => $sales];

    $this->get('/vouchers/performance/voucher-roi?period=91')->assertInertia(fn ($page) => $page->component('Vouchers/Measure')
        ->where('measure', 'roi')
        ->where('performance.now', ['used' => 3, 'discount' => 1500, 'sales' => 10000, 'roi' => 8500 / 1500, 'issued' => 3, 'useRate' => 1])
        ->where('performance.before', ['used' => 1, 'discount' => 500, 'sales' => 2000, 'roi' => 3, 'issued' => 1, 'useRate' => 1])
        // 91 days draw 13 weeks counted back from 27 Oct (HITL 54): day N of the period is in week N / 7.
        ->where('performance.series.used', fn ($used) => count($used) === 13 && $used[4] === 1 && $used[11] === 1 && $used[12] === 1)
        // The period before, week N under week N: 20 Jul is its 83rd day, in week 11; 10 Jul in week 10.
        ->where('performance.previous.used', fn ($used) => count($used) === 13 && $used[11] === 1 && $used->sum() === 1)
        ->where('performance.previous.issued', fn ($issued) => $issued[10] === 1)
        // Use Rate by point, for Compare with (VC-5, VC-8): the copies used of those issued in it; none issued, none.
        ->where('performance.previous.useRate', fn ($rate) => count($rate) === 13 && $rate[10] == 1 && $rate[0] === null)
        ->where('performance.breakdown.voucher', [
            ['key' => (string) $a->id, 'now' => $parts(2, 1000, 7000), 'before' => $parts(1, 500, 2000)],
            ['key' => (string) $b->id, 'now' => $parts(1, 500, 3000), 'before' => $parts(0, 0, 0)],
        ])
        ->where('performance.breakdown.channel', [
            ['key' => 'pos', 'now' => $parts(2, 1000, 6000), 'before' => $parts(1, 500, 2000)],
            ['key' => 'app', 'now' => $parts(1, 500, 4000), 'before' => $parts(0, 0, 0)],
        ])
        ->where('performance.breakdown.outlet', [
            ['key' => 'OUT-1', 'now' => $parts(2, 1000, 6000), 'before' => $parts(1, 500, 2000)],
            ['key' => 'OUT-2', 'now' => $parts(1, 500, 4000), 'before' => $parts(0, 0, 0)],
        ])
        // How each used copy was given: a Campaign's Broadcast, or a Reward's exchange.
        ->where('performance.breakdown.source', [
            ['key' => 'campaign', 'now' => $parts(2, 1000, 7000), 'before' => $parts(1, 500, 2000)],
            ['key' => 'reward', 'now' => $parts(1, 500, 3000), 'before' => $parts(0, 0, 0)],
        ])
        ->where('voucherNames', [$a->id => 'RM5 off', $b->id => 'Free drink'])
        ->where('compareWith', fn ($vouchers) => collect($vouchers)->pluck('name')->all() === ['RM5 off', 'Free drink'])
        ->where('compared', []));
});

test('Compare vouchers draws up to four picked Vouchers, in the order picked, over the same days', function () {
    [$one] = Member::factory()->for($this->tenant)->count(1)->create()->all();
    $a = makeVoucher(['name' => 'RM5 off']);
    $b = makeVoucher(['name' => 'Free drink']);
    issueVoucher($a, $one);
    issueVoucher($b, $one);
    // A Voucher's line starts at its first issue (gaps before it, as on its page).
    CurrentTenant::run(3, fn () => $b->forceFill(['first_issued_at' => '2026-08-01T02:00:00Z'])->save());
    orderOn($one, '2026-10-20', [], copyOf($b, $one));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/performance/vouchers-used?period=91&with={$b->id},999,{$a->id},x")->assertInertia(fn ($page) => $page
        ->where('compared.0.id', $b->id)
        // Its first issue, 1 Aug, is in the first week, so the line starts there; 20 Oct is in week 11.
        ->where('compared.0.series.used', fn ($used) => $used[0] === 0 && $used[11] === 1 && $used[12] === 0)
        ->where('compared.1.id', $a->id)
        ->count('compared', 2));

    // The period's own `compare` beside the picks: both hold.
    $this->get("/vouchers/performance/vouchers-used?period=91&compare=year&with={$b->id}")->assertInertia(fn ($page) => $page
        ->where('period.compare.mode', 'year')
        ->where('compared.0.id', $b->id)
        ->count('compared', 1));

    // An older link, with the picks in `compare`, still opens them, compared with the period before.
    $this->get("/vouchers/performance/vouchers-used?period=91&compare={$b->id},{$a->id}")->assertInertia(fn ($page) => $page
        ->where('period.compare.mode', 'previous')
        ->where('compared.0.id', $b->id)
        ->where('compared.1.id', $a->id));
});

test('the figure pages are Voucher Performance\'s: for a Tenant with the Mobile App, and only its four figures', function () {
    makeVoucher();

    signInToTenant($this->tenant, ['marketer'], ['cdp']);
    $this->get('/vouchers/performance/vouchers-used')->assertForbidden();

    signInToTenant($this->tenant, ['marketer']);
    foreach (['vouchers-used' => 'used', 'discount-given' => 'discount', 'voucher-order-sales' => 'sales', 'voucher-roi' => 'roi'] as $slug => $measure) {
        $this->get("/vouchers/performance/{$slug}")->assertOk()->assertInertia(fn ($page) => $page->where('measure', $measure));
    }
    $this->get('/vouchers/performance/vouchers-issued')->assertNotFound();
});
