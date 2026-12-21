<?php

use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

test('a Voucher\'s Performance: its trend against the period before, who used it, whether they came back, and where', function () {
    [$new, $lapsed, $regular, $earlier, $voided, $returned] = Member::factory()->for($this->tenant)->count(6)->create()->all();
    $voucher = makeVoucher();
    issueVoucher($voucher, $new, $lapsed, $regular, $earlier, $voided, $returned);
    CurrentTenant::run(3, fn () => $voucher->forceFill(['first_issued_at' => '2026-07-01T02:00:00Z'])->save());
    CurrentTenant::run(3, fn () => PosOrder::factory()->create(['tenant_id' => 3, 'business_date' => '2026-04-01', 'completed_at' => '2026-04-01T04:00:00Z']));

    // The period is the 91 days to 27 Oct, from 29 Jul; the one before runs from 29 Apr to 28 Jul.
    orderOn($earlier, '2026-07-20', ['collected' => 2000], copyOf($voucher, $earlier));
    orderOn($new, '2026-10-20', ['collected' => 4000, 'channel' => 'app', 'outlet_id' => 'OUT-2'], copyOf($voucher, $new));
    orderOn($new, '2026-10-25');
    orderOn($lapsed, '2026-06-01');
    orderOn($lapsed, '2026-09-01', [], copyOf($voucher, $lapsed));
    orderOn($regular, '2026-08-20');
    orderOn($regular, '2026-08-25', ['collected' => 2500, 'refunded' => 500], copyOf($voucher, $regular));
    orderOn($regular, '2026-10-10');
    // Neither counts: a voided order, and one that gave the copy back.
    orderOn($voided, '2026-10-01', ['voided_at' => '2026-10-01T05:00:00Z'], copyOf($voucher, $voided));
    orderOn($returned, '2026-10-02', [], copyOf($voucher, $returned), ['returned_at' => '2026-10-03T00:00:00Z']);
    CurrentTenant::run(3, fn () => MemberVoucher::query()->whereIn('member_id', [$new->id, $lapsed->id, $regular->id, $earlier->id])->update(['status' => 'used', 'used_at' => now()]));

    WarehouseMarts::stagePeriod(['tenant_id' => 3, 'member_id' => $lapsed->id, 'stage' => 'dormant', 'started_on' => '2026-08-01']);
    // Only Dormant the day before is won back: Lapsing or At risk counts as a Regular (HITL 33).
    WarehouseMarts::stagePeriod(['tenant_id' => 3, 'member_id' => $regular->id, 'stage' => 'lapsing', 'started_on' => '2026-08-01']);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}?period=91")->assertInertia(fn ($page) => $page->component('Vouchers/Show')
        ->where('tab', 'performance')
        ->where('period.start', '2026-07-29')
        // Order sales before the discount, the orders' gross: a refund does not lower them (PV-40).
        ->where('performance.now', ['used' => 3, 'discount' => 1500, 'sales' => 9500, 'roi' => (9500 - 1500) / 1500])
        ->where('performance.before', ['used' => 1, 'discount' => 500, 'sales' => 2000, 'roi' => 3])
        // 91 days draw 13 weeks counted back from 27 Oct (HITL 54): day N of the period is in week N / 7.
        ->where('performance.series.used', fn ($used) => count($used) === 13 && $used[0] === 0 && $used[3] === 1 && $used[4] === 1 && $used[11] === 1)
        // Weeks that end before its first issue, 1 Jul (day 64 of the period before, week 9), are gaps.
        ->where('performance.previous.used', fn ($used) => $used[0] === null && $used[8] === null && $used[9] === 0 && $used[11] === 1)
        ->where('performance.who', ['new' => 1, 'wonBack' => 1, 'regular' => 1])
        ->where('performance.repeat', ['within30' => 1, 'within60' => 1, 'notBack' => 0, 'tooSoon' => 1])
        ->where('performance.breakdown.channel', [['key' => 'pos', 'used' => 2, 'discount' => 1000], ['key' => 'app', 'used' => 1, 'discount' => 500]])
        ->where('performance.breakdown.outlet', [['key' => 'OUT-1', 'used' => 2, 'discount' => 1000], ['key' => 'OUT-2', 'used' => 1, 'discount' => 500]])
        ->where('outletNames', [])
        ->where('profile', ['startedOn' => '2026-07-01', 'issued' => 6, 'used' => 4, 'useRate' => 4 / 6, 'outstanding' => 2, 'redeemed' => null, 'newMembers' => null])
        ->where('distribution', [['source' => 'campaign', 'name' => 'Everyone', 'id' => null, 'points' => null]])
        // Not collected by promo code: no code batches, and no Promo Code (PromoCodesTest).
        ->where('codes', [])
        ->where('voucher.promo', null));
});

test("a Voucher's Repeat Orders count each Member once, by their next order after their last use (v1.1, W9)", function () {
    [$twice, $once] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    $voucher = makeVoucher();
    issueVoucher($voucher, $twice, $once);
    CurrentTenant::run(3, fn () => $voucher->forceFill(['first_issued_at' => '2026-07-01T02:00:00Z'])->save());

    // Twice: used on 1 Aug, back 5 Aug, used again 10 Aug, then not back: one Member, not back in 60 days.
    orderOn($twice, '2026-08-01', [], copyOf($voucher, $twice));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $twice->id)->update(['status' => 'used', 'used_at' => now()]));
    orderOn($twice, '2026-08-05');
    issueVoucher($voucher, $twice);
    orderOn($twice, '2026-08-10', [], copyOf($voucher, $twice));
    // Once: used on 1 Sep, back 20 Sep.
    orderOn($once, '2026-09-01', [], copyOf($voucher, $once));
    orderOn($once, '2026-09-20');
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}?period=91")->assertInertia(fn ($page) => $page
        ->where('performance.now.used', 3)
        ->where('performance.repeat', ['within30' => 1, 'within60' => 0, 'notBack' => 1, 'tooSoon' => 0]));
});

test('a Voucher not yet issued has no Performance; its Terms and Issues tabs read without the period', function () {
    $voucher = makeVoucher(['description' => 'RM5 off any order.']);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Show')
        ->where('performance', null)
        ->where('period', null)
        ->where('profile.startedOn', null)
        ->where('distribution', []));
    $this->get("/vouchers/{$voucher->id}?tab=terms")->assertInertia(fn ($page) => $page->where('tab', 'terms')->where('performance', null)->where('voucher.description', 'RM5 off any order.'));
    $this->get("/vouchers/{$voucher->id}?tab=issues")->assertInertia(fn ($page) => $page->where('tab', 'issues')->where('issues', []));
    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page->component('Vouchers/Edit')->where('voucher.id', $voucher->id)->has('choices.items')->has('choices.outlets'));
});

test('who used it reads as unknown when the warehouse cannot be read; the rest still shows', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher();
    issueVoucher($voucher, $member);
    orderOn($member, '2026-10-01');
    orderOn($member, '2026-10-20', [], copyOf($voucher, $member));
    config(['database.connections.warehouse.database' => 'no_such_database']);
    DB::purge('warehouse');
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page->where('performance.who', null)->where('performance.now.used', 1));
});

test('Compare vouchers lists the Tenant\'s other Vouchers, the most used first, and draws the picked ones over the same days, gaps before they started (HITL 30)', function () {
    [$member, $other] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    $voucher = makeVoucher();
    $used = makeVoucher(['name' => 'RM3 off']);
    $draft = makeVoucher(['name' => 'Free drink', 'status' => 'draft']);
    issueVoucher($voucher, $member);
    issueVoucher($used, $other);
    CurrentTenant::run(3, fn () => $used->forceFill(['first_issued_at' => '2026-10-01T02:00:00Z'])->save());
    CurrentTenant::run(3, fn () => PosOrder::factory()->create(['tenant_id' => 3, 'business_date' => '2026-04-01', 'completed_at' => '2026-04-01T04:00:00Z']));
    orderOn($other, '2026-10-20', [], copyOf($used, $other));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $other->id)->update(['status' => 'used', 'used_at' => now()]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page
        // A draft has no figures to compare (ADR-041 §3).
        ->where('compareWith', fn ($rows) => $rows->pluck('id')->all() === [$used->id] && ! $rows->pluck('id')->contains($draft->id))
        ->where('compareWith.0.counts.used', 1)
        ->where('compared', []));

    // Its own ID, a repeat and an unknown one are dropped; the picks keep their order. A pick reloads `compared` only.
    $this->get("/vouchers/{$voucher->id}?period=91&with={$draft->id},{$used->id},{$voucher->id},{$used->id},999999,x")->assertInertia(fn ($page) => $page
        ->where('compared.0.id', $draft->id)
        ->where('compared.0.series.used', fn ($weeks) => count($weeks) === 13 && collect($weeks)->every(fn ($week) => $week === null))
        ->where('compared.1.name', 'RM3 off')
        // The period runs from 29 Jul in 13 weeks: 1 Oct, its first issue, is day 64, in week 9, and 20 Oct day 83, in week 11.
        ->where('compared.1.series.used', fn ($weeks) => $weeks[8] === null && $weeks[9] === 0 && $weeks[11] === 1)
        ->where('compared.1.series.discount', fn ($weeks) => $weeks[11] === 500)
        ->count('compared', 2)
        ->reloadOnly('compared', fn ($reload) => $reload->count('compared', 2)->missing('performance')->missing('compareWith')));

    // The period's Previous Year beside a pick; an older link's picks in `compare` still open, against the period before.
    $this->get("/vouchers/{$voucher->id}?period=91&compare=year&with={$used->id}")->assertInertia(fn ($page) => $page
        ->where('period.compare.mode', 'year')
        ->where('compared.0.id', $used->id)
        ->count('compared', 1));
    $this->get("/vouchers/{$voucher->id}?period=91&compare={$used->id}")->assertInertia(fn ($page) => $page
        ->where('period.compare.mode', 'previous')
        ->where('compared.0.id', $used->id));
});

test('Compare vouchers is not read off the Performance tab', function () {
    $voucher = makeVoucher();
    makeVoucher(['name' => 'RM3 off']);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}?with=1")->assertInertia(fn ($page) => $page->where('compareWith', [])->where('compared', []));
});

test('a Direct to Wallet Voucher counts the copies made as orders held it, with no Use Rate or Outstanding, and its Distribution says so (ADR-049)', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher(['distribution' => 'wallet', 'validity' => 'until_paused', 'valid_from' => '2026-10-01', 'valid_until' => null]);
    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addWalletCopy($voucher, $member->id));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}?tab=terms")->assertInertia(fn ($page) => $page
        ->where('voucher.distribution', 'wallet')
        ->where('voucher.givenThrough', ['wallet'])
        ->where('voucher.termsFixed', true)
        // Started on its first day in Wallets, not its first copy.
        ->where('profile', ['startedOn' => '2026-10-01', 'issued' => 1, 'used' => 0, 'useRate' => null, 'outstanding' => null, 'redeemed' => null, 'newMembers' => null])
        ->where('distribution', [['source' => 'wallet', 'name' => null, 'id' => null, 'points' => null]]));
});
