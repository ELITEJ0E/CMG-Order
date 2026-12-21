<?php

use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\Member;
use App\Customer\Offers\OfferIssue;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherTests;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    fakeGeniePos();
    // Thursday, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-29T04:00:00Z');
    enableLoyalty();
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    // 300 points, at the default 1 point per RM1.
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-1']));
    $this->voucher = makeVoucher(['name' => 'RM5 off', 'description' => 'Any bill.']);
    $this->reward = makeReward($this->voucher, 250);
});

function makeReward(Voucher $voucher, int $points, array $attributes = []): Reward
{
    return CurrentTenant::run(3, fn (): Reward => Reward::query()->create([
        'voucher_id' => $voucher->id,
        'name' => $voucher->name,
        'description' => $voucher->description,
        'points' => $points,
        'active' => true,
        'created_by' => 1,
        ...$attributes,
    ]));
}

function exchange(?Reward $reward = null, ?Member $member = null, ?string $idempotencyKey = null): TestResponse
{
    return appPost('rewards/'.($reward ?? test()->reward)->id.'/exchanges', ['member_id' => ($member ?? test()->member)->id], $idempotencyKey);
}

function shop(?Member $member = null): TestResponse
{
    return appGet('rewards', ['member_id' => ($member ?? test()->member)->id]);
}

test('the shop lists the Rewards on sale, cheapest first, with their Voucher\'s terms and what the Member can buy', function () {
    $dear = makeReward(makeVoucher(['name' => 'RM20 off', 'amount' => 2000]), 1000);
    makeReward(makeVoucher(['name' => 'Off sale']), 10, ['active' => false]);
    makeReward(makeVoucher(['name' => 'Ended', 'ended_at' => now()]), 20);
    makeReward(makeVoucher(['name' => 'Expired', 'valid_until' => '2026-10-28']), 30);
    // A draft is never offered (ADR-041 §3).
    makeReward(makeVoucher(['name' => 'Draft', 'status' => 'draft']), 40);

    $shop = shop()->assertOk();

    expect(collect($shop->json('data'))->map(fn (array $row) => [$row['name'], $row['points'], $row['affordable'], $row['unused_copies']])->all())->toBe([
        ['RM5 off', 250, true, 0],
        ['RM20 off', 1000, false, 0],
    ])->and($shop->json('data.0'))->toMatchArray([
        'reward_id' => $this->reward->id,
        'voucher_id' => $this->voucher->id,
        'description' => 'Any bill.',
        'discount_type' => 'amount',
        'amount' => 500,
        'min_spend' => 0,
        'valid_from' => '2026-01-01',
        'valid_until' => '2026-12-31',
    ])->and($shop->json('data.1.reward_id'))->toBe($dear->id);
});

test('exchanging spends the points at once as a redeem entry and puts a copy of the Voucher in the Wallet', function () {
    $response = exchange()->assertCreated();
    $copy = CurrentTenant::run(3, fn () => MemberVoucher::query()->sole());

    expect($response->json())->toMatchArray([
        'reward_id' => $this->reward->id,
        'points' => 250,
        'member_voucher_id' => $copy->id,
        'exchanged_at' => '2026-10-29T04:00:00Z',
    ])->and($response->json('member'))->toMatchArray(['member_id' => $this->member->id, 'points_balance' => 50, 'points_available' => 50])
        ->and(ledger($this->member))->toBe([['earn', 300, 300, 'ORD-1'], ['redeem', -250, 50, null]])
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->latest('id')->first()->member_voucher_id))->toBe($copy->id)
        ->and($response->json('exchange_id'))->toBe(CurrentTenant::run(3, fn () => PointEntry::query()->latest('id')->first()->id));

    appGet("members/{$this->member->id}/vouchers")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.voucher_id', $this->voucher->id)->assertJsonPath('data.0.copies', 1);
    appGet("members/{$this->member->id}/points")->assertJsonPath('data.0.kind', 'redeem')->assertJsonPath('data.0.member_voucher_id', $copy->id);
    shop()->assertJsonPath('data.0.unused_copies', 1)->assertJsonPath('data.0.affordable', false);
});

test('each exchange is a copy under the Reward\'s one Voucher Issue, keyed so Campaign ROI never counts it', function () {
    $mei = $this->member;
    $ali = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($ali, 30000, ['pos_order_id' => 'ORD-2']));

    exchange(member: $mei)->assertCreated();
    exchange(member: $ali)->assertCreated();

    CurrentTenant::run(3, function () {
        $issue = OfferIssue::query()->sole();

        expect([$issue->source, $issue->source_name, $issue->issue_key, $issue->members, $issue->issued, $issue->already_held, $issue->issued_by])
            ->toBe(['reward', 'RM5 off', "reward:{$this->reward->id}", 2, 2, 0, null])
            ->and(MemberVoucher::query()->where('offer_issue_id', $issue->id)->count())->toBe(2)
            ->and($this->voucher->fresh()->first_issued_at)->not->toBeNull();
    });
});

test('a Member can exchange again while they hold unused copies, and each copy is held on its own order (13e)', function () {
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-2']));
    $first = exchange()->assertCreated()->json('member_voucher_id');
    $second = exchange()->assertCreated()->json('member_voucher_id');

    expect($second)->not->toBe($first)
        ->and(ledger($this->member))->toHaveCount(4)
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('status', 'unused')->count()))->toBe(2);
    shop()->assertJsonPath('data.0.unused_copies', 2);
    appGet("members/{$this->member->id}/vouchers")->assertJsonCount(1, 'data')->assertJsonPath('data.0.copies', 2);

    // Bought copies are held oldest first (13f).
    $held = array_map(fn (): string => appPost('vouchers/reservations', [
        'member_id' => $this->member->id, 'voucher_id' => $this->voucher->id, 'order_id' => (string) Str::uuid(),
        'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190,
    ])->assertCreated()->assertJsonPath('discount', 500)->json('member_voucher_id'), [1, 2]);
    expect($held)->toBe([$first, $second]);

    // A Campaign's copy adds to them too, and counts in the shop.
    issueVoucher($this->voucher, $this->member);
    shop()->assertJsonPath('data.0.unused_copies', 3);
});

test('the shop counts the copies the Member was given, not a test copy Send to Test Members put in their Wallet (HITL 63)', function () {
    $phone = testPhone($this->member->phone);
    CurrentTenant::run(3, fn () => app(VoucherTests::class)->send($this->voucher, [$phone->id], User::factory()->create(['tenant_id' => 3])));
    exchange()->assertCreated();

    // The Member holds both, unused: the test copy and the one they bought.
    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $this->member->id)->where('status', 'unused')->orderBy('test')->pluck('test')->all()))
        ->toBe([false, true]);
    shop()->assertJsonPath('data.0.reward_id', $this->reward->id)->assertJsonPath('data.0.unused_copies', 1);
});

test('several Rewards sell one Voucher at their own prices, each counting its own exchanges (13e)', function () {
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-2']));
    $cheaper = makeReward($this->voucher, 100, ['name' => 'RM5 off, members\' price']);

    shop()->assertJsonPath('data.0.reward_id', $cheaper->id)->assertJsonPath('data.1.reward_id', $this->reward->id);
    exchange($cheaper)->assertCreated();
    exchange()->assertCreated()->assertJsonPath('member.points_available', 600 - 100 - 250);

    CurrentTenant::run(3, function () use ($cheaper) {
        expect(OfferIssue::query()->orderBy('id')->get()->map(fn (OfferIssue $issue) => [$issue->issue_key, $issue->issued])->all())
            ->toBe([["reward:{$cheaper->id}", 1], ["reward:{$this->reward->id}", 1]]);
    });
    shop()->assertJsonPath('data.0.unused_copies', 2)->assertJsonPath('data.1.unused_copies', 2);
});

test('the shop lists, and the exchange allows, only Rewards open to the Member\'s Tier (13e)', function () {
    // RM300 spent: Bronze. Silver is from RM500.
    $gold = makeReward($this->voucher, 100, ['name' => 'Gold price', 'tiers' => ['GOLD', 'PLATINUM']]);
    $bronze = makeReward(makeVoucher(['name' => 'Bronze only']), 50, ['tiers' => ['BRONZE']]);

    expect(collect(shop()->json('data'))->pluck('reward_id')->all())->toBe([$bronze->id, $this->reward->id]);
    exchange($gold)->assertConflict()->assertJsonPath('code', 'reward_not_for_tier');
    exchange($bronze)->assertCreated();

    // RM1,500 in the trailing 12 months reaches Gold.
    deliver(paid($this->member, 120000, ['pos_order_id' => 'ORD-2']));

    expect(collect(shop()->json('data'))->pluck('reward_id')->all())->toBe([$gold->id, $this->reward->id]);
    exchange($gold)->assertCreated();
    exchange($bronze)->assertConflict()->assertJsonPath('code', 'reward_not_for_tier');
});

test('a Reward whose Tiers all left the programme is open to no one (13e, D9)', function () {
    makeReward($this->voucher, 100, ['name' => 'Old tier', 'tiers' => ['DIAMOND']]);

    expect(collect(shop()->json('data'))->pluck('name')->all())->toBe(['RM5 off']);
});

test('the Member must be able to spend the points now: what points-to-cash holds is not spendable', function () {
    holdPoints($this->member, 100, 'ORD-9');

    exchange()->assertConflict()->assertJsonPath('code', 'insufficient_points')->assertJsonPath('points_available', 200);
    shop()->assertJsonPath('data.0.affordable', false);
    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(0);
});

test('a Reward off sale, or whose Voucher ended or expired, cannot be exchanged', function (array $reward, array $voucher) {
    CurrentTenant::run(3, function () use ($reward, $voucher) {
        $this->reward->update($reward);
        $this->voucher->update($voucher);
    });

    exchange()->assertConflict()->assertJsonPath('code', 'reward_unavailable');
})->with([
    'off sale' => [['active' => false], []],
    'Voucher ended' => [[], ['ended_at' => '2026-10-29T03:00:00Z']],
    'Voucher expired' => [[], ['valid_until' => '2026-10-28']],
]);

test('another Tenant\'s Reward, or one that does not exist, is 404 reward_not_found', function () {
    $theirs = CurrentTenant::run(4, fn () => Reward::query()->create([
        'voucher_id' => Voucher::query()->create(['name' => 'Theirs', 'discount_type' => 'amount', 'amount' => 100, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31', 'created_by' => 1])->id,
        'name' => 'Theirs', 'points' => 1, 'active' => true, 'created_by' => 1,
    ]));

    exchange($theirs)->assertNotFound()->assertJsonPath('code', 'reward_not_found');
    appPost('rewards/999999/exchanges', ['member_id' => $this->member->id])->assertNotFound()->assertJsonPath('code', 'reward_not_found');
    appPost('rewards/abc/exchanges', ['member_id' => $this->member->id])->assertNotFound()->assertJsonPath('code', 'reward_not_found');
});

test('the Member must be the Tenant\'s live Member', function () {
    $unknown = (string) Str::uuid();

    appGet('rewards', ['member_id' => $unknown])->assertNotFound()->assertJsonPath('code', 'member_not_found');
    appPost("rewards/{$this->reward->id}/exchanges", ['member_id' => $unknown])->assertNotFound()->assertJsonPath('code', 'member_not_found');
    appPost("rewards/{$this->reward->id}/exchanges", ['member_id' => 'not-a-uuid'])->assertBadRequest()->assertJsonPath('code', 'invalid_request');

    CurrentTenant::run(3, fn () => app(AnonymiseMember::class)->handle($this->member, null, User::factory()->create(['tenant_id' => 3])));
    exchange()->assertNotFound()->assertJsonPath('code', 'member_not_found');
});

test('the shop is closed while the loyalty programme is off', function () {
    enableLoyalty(['enabled' => false], '2026-10-29T03:00:00Z');

    shop()->assertOk()->assertJsonCount(0, 'data');
    exchange()->assertConflict()->assertJsonPath('code', 'loyalty_not_enabled');
});

test('the shop is the mobile app\'s only: the mini program gets 403 rewards_app_only', function () {
    consumerGet('rewards', ['member_id' => $this->member->id])->assertForbidden()->assertJsonPath('code', 'rewards_app_only');
    consumerPost("rewards/{$this->reward->id}/exchanges", ['member_id' => $this->member->id])->assertForbidden()->assertJsonPath('code', 'rewards_app_only');
});

test('an exchange sent again with its Idempotency-Key answers the first and spends nothing more', function () {
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-2']));
    $key = (string) Str::uuid();

    $first = exchange(idempotencyKey: $key)->assertCreated();
    exchange(idempotencyKey: $key)->assertCreated()->assertJsonPath('member_voucher_id', $first->json('member_voucher_id'));

    expect(ledger($this->member))->toHaveCount(3);
});

test('the copy is used on an app order like any other, and once used the Member can exchange for it again', function () {
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-2']));
    $copy = exchange()->assertCreated()->json('member_voucher_id');
    $order = (string) Str::uuid();

    $held = appPost('vouchers/reservations', [
        'member_id' => $this->member->id, 'voucher_id' => $this->voucher->id, 'order_id' => $order,
        'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190,
    ])->assertCreated()->assertJsonPath('discount', 500)->json('reservation_id');
    deliver(paid($this->member, 1690, ['pos_order_id' => $order, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$held]]));

    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->findOrFail($copy)->status->value))->toBe('used');
    exchange()->assertCreated();
});

test('a Member exchanges a Reward up to its limit per Member; the shop says how many more times (HITL 45)', function () {
    deliver(paid($this->member, 100000, ['pos_order_id' => 'ORD-2']));
    $limited = makeReward($this->voucher, 100, ['name' => 'Twice each', 'redemptions_per_member' => 2]);
    // Copies of its Voucher from elsewhere do not count against it.
    issueVoucher($this->voucher, $this->member);
    exchange()->assertCreated();

    shop()->assertJsonPath('data.0.reward_id', $limited->id)
        ->assertJsonPath('data.0.redemptions_per_member', 2)
        ->assertJsonPath('data.0.redemptions_left', 2)
        ->assertJsonPath('data.1.redemptions_per_member', null)
        ->assertJsonPath('data.1.redemptions_left', null);

    exchange($limited)->assertCreated();
    exchange($limited)->assertCreated();
    shop()->assertJsonPath('data.0.redemptions_left', 0);
    exchange($limited)->assertStatus(409)->assertJsonPath('code', 'reward_limit_reached');
    // The unlimited Reward for the same Voucher still sells.
    exchange()->assertCreated();
});

test('a Reward can be exchanged until its last day to redeem, then leaves the shop (HITL 45)', function () {
    // Today, Thursday 29 Oct in Kuala Lumpur, is its last day.
    $reward = makeReward($this->voucher, 100, ['name' => 'Until today', 'redeem_until' => '2026-10-29']);

    shop()->assertJsonPath('data.0.redeem_until', '2026-10-29');
    exchange($reward)->assertCreated();

    CurrentTenant::run(3, fn () => $reward->update(['redeem_until' => '2026-10-28']));
    exchange($reward)->assertStatus(409)->assertJsonPath('code', 'reward_unavailable');
    expect(collect(shop()->json('data'))->pluck('reward_id')->all())->toBe([$this->reward->id]);
});
