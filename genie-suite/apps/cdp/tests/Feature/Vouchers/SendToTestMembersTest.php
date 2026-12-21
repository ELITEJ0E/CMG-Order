<?php

use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherTests;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\WarehouseMarts;

/*
| Send to Test Members (CDP HITL 63): a Voucher's copy in the Wallets of the Members whose Test Phones staff tick. Each copy is
| marked as a test: it counts in no Voucher figure and takes nothing from the caps; the order it is used on still
| counts in sales.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    $this->staff = Member::factory()->for($this->tenant)->create(['phone' => '60123456789', 'first_name' => 'Aina', 'last_name' => null]);
    $this->colleague = Member::factory()->for($this->tenant)->create(['phone' => '60198765432']);
    $this->account = testPhone('60123456789', name: 'Aina');
    // Not Preselected in Send Test: the dialog leaves it unticked to begin with (HITL 73).
    $this->other = testPhone('60198765432', preselected: false);
    // A phone no Member has: no Wallet to put a copy in.
    $this->stranger = testPhone('60111111111', name: 'Spare');
});

function testCopies(Voucher $voucher): array
{
    return CurrentTenant::run(3, fn (): array => MemberVoucher::query()->where('voucher_id', $voucher->id)->where('test', true)->orderBy('member_id')->pluck('member_id')->all());
}

test('marketers put the Voucher in the Wallets of the Members whose Test Phones they tick, as a test send by them on the Issues tab', function () {
    $voucher = makeVoucher(['status' => 'active']);
    $user = signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page
        ->where('testPhones', [
            ['id' => $this->account->id, 'name' => 'Aina', 'phone' => '+60 12-345 6789', 'member' => true, 'preselected' => true],
            ['id' => $this->other->id, 'name' => null, 'phone' => '+60 19-876 5432', 'member' => true, 'preselected' => false],
            ['id' => $this->stranger->id, 'name' => 'Spare', 'phone' => '+60 11-111 1111', 'member' => false, 'preselected' => true],
        ])
        ->where('canAddTestPhone', true));

    $this->from("/vouchers/{$voucher->id}")->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id, $this->stranger->id]])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/vouchers/{$voucher->id}")
        ->assertSessionHas('status', "RM5 off is in 1 test Member's Wallet.");

    expect(testCopies($voucher))->toBe([$this->staff->id]);
    $copy = copyOf($voucher, $this->staff);
    expect($copy->status->value)->toBe('unused')
        ->and($copy->expires_on->toDateString())->toBe('2026-12-31');

    $issue = CurrentTenant::run(3, fn () => OfferIssue::query()->sole());
    expect([$issue->source, $issue->source_name, $issue->issued_by, $issue->members, $issue->issued])->toBe(['test', 'Test send', $user->id, 1, 1]);

    $this->get("/vouchers/{$voucher->id}?tab=issues")->assertInertia(fn ($page) => $page
        ->where('issues.0.source', 'test')
        ->where('issues.0.by', $user->name)
        // A test is not how Members get it, and it does not start the Voucher: its terms can still change (D9).
        ->where('distribution', [])
        ->where('voucher.issuedAt', null));

    // The test account's profile lists it as a test send.
    signInToTenant($this->tenant, ['support']);
    $this->get("/members/{$this->staff->id}")->assertInertia(fn ($page) => $page->where('wallet.latest.0.source', 'test'));
});

test('a test copy counts in no Voucher figure and takes nothing from the caps; its order still counts in sales', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher(['status' => 'active', 'cap_total' => 2, 'cap_per_member' => 1]);
    issueVoucher($voucher, $member);
    CurrentTenant::run(3, fn () => $voucher->forceFill(['first_issued_at' => '2026-10-01T02:00:00Z'])->save());
    signInToTenant($this->tenant, ['marketer']);

    // The cap is reached, and the test account holds a copy already: a test still goes.
    issueVoucher($voucher, $this->staff);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id, $this->other->id]])->assertSessionHasNoErrors();
    expect(testCopies($voucher))->toEqualCanonicalizing([$this->staff->id, $this->colleague->id]);

    orderOn($member, '2026-10-20', [], copyOf($voucher, $member));
    orderOn($this->staff, '2026-10-21', ['collected' => 9000], CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $this->staff->id)->where('test', true)->sole()));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('voucher_id', $voucher->id)->update(['status' => 'used', 'used_at' => now()]));

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page
        ->where('voucher.counts', ['issued' => 2, 'used' => 2, 'held' => 0, 'discount' => 500])
        ->where('performance.now.used', 1)
        ->where('performance.now.sales', 3000)
        ->where('profile.issued', 2));

    expect(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)->copiesLeft()))->toBe(0);
});

test('a paused, ended or expired Voucher cannot be tested, and a test needs a ticked phone', function (array $attributes, array $accounts, string $error) {
    $voucher = makeVoucher($attributes);
    signInToTenant($this->tenant, ['admin']);

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => $accounts === [] ? [] : [$this->account->id]])
        ->assertSessionHasErrors(['phones' => $error]);

    expect(testCopies($voucher))->toBe([]);
})->with([
    'paused' => [['status' => 'paused'], [1], 'That Voucher is paused: resume it to test it.'],
    'ended' => [['status' => 'ended', 'ended_at' => '2026-10-20T02:00:00Z'], [1], 'That Voucher has ended.'],
    'ended, its status not yet moved' => [['status' => 'active', 'ended_at' => '2026-10-20T02:00:00Z'], [1], 'That Voucher has ended.'],
    'expired' => [['status' => 'active', 'valid_until' => '2026-10-01'], [1], 'That Voucher has expired.'],
    'no phone ticked' => [['status' => 'active'], [], 'Tick at least one test phone a Member has.'],
]);

test('another Tenant\'s Test Phone, and a phone no Member has, get nothing', function () {
    $voucher = makeVoucher(['status' => 'active']);
    $other = Tenant::factory()->create(['id' => 4]);
    $theirs = testPhone(Member::factory()->for($other)->create(['phone' => '60177777777'])->phone, 4);
    signInToTenant($this->tenant, ['marketer']);

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$theirs->id, $this->stranger->id]])->assertSessionHasErrors(['phones' => 'Tick at least one test phone a Member has.']);
});

test('test sends are limited each hour, per staff user', function () {
    $voucher = makeVoucher(['status' => 'active']);
    signInToTenant($this->tenant, ['marketer']);

    foreach (range(1, VoucherTests::PER_HOUR) as $ignored) {
        $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();
    }

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])
        ->assertSessionHasErrors(['phones' => 'You have sent 5 tests this hour. Try again in 60 minutes.']);
});

test('only staff who manage Vouchers send tests; support see no Test Phones', function () {
    $voucher = makeVoucher(['status' => 'active']);
    signInToTenant($this->tenant, ['support']);

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertForbidden();
});

/*
| Before launch (CDP prototype v1.1's Ready to Issue, HITL 73 and 105): a Ready or Scheduled Voucher can be tested,
| and its test copy is usable from today for as many days as the Voucher runs. A test does not start it. A Draft is
| not finished, so it is not tested (ADR-041 §3).
*/

/**
 * The Voucher's page as staff see it: its stage, and the figures a test must not touch.
 *
 * @return array{stage: string, issued: int, used: int, profileIssued: int, issuedAt: string|null, distribution: array<mixed>}
 */
function testedVoucherPage(Voucher $voucher): array
{
    $props = test()->get("/vouchers/{$voucher->id}")->assertOk()->viewData('page')['props'];

    return [
        'stage' => $props['voucher']['stage']['key'],
        'issued' => $props['voucher']['counts']['issued'],
        'used' => $props['voucher']['counts']['used'],
        'profileIssued' => $props['profile']['issued'],
        'issuedAt' => $props['voucher']['issuedAt'],
        'distribution' => $props['distribution'],
    ];
}

/**
 * Hold the Member's copy of the Voucher on a mobile app order, as the app's backend does.
 */
function holdTestCopy(Member $member, Voucher $voucher, string $orderId): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => $member->id, 'voucher_id' => $voucher->id, 'order_id' => $orderId,
        'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190,
    ]);
}

test('a Ready or Scheduled Voucher can be tested: its test copy runs from today for as many days as the Voucher, and it stays as it was', function (array $attributes, string $stage, array $days) {
    $voucher = makeVoucher(['cap_total' => 1, ...$attributes]);
    signInToTenant($this->tenant, ['marketer']);
    $before = testedVoucherPage($voucher);
    expect($before['stage'])->toBe($stage);

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', "RM5 off is in 1 test Member's Wallet.");

    $copy = copyOf($voucher, $this->staff);
    expect($copy->test)->toBeTrue()
        ->and([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe($days)
        // Not an issue: the stage, the figures and the cap are as before, and the terms can still change (D9).
        ->and(testedVoucherPage($voucher))->toBe([...$before, 'issued' => 0])
        ->and($before)->toMatchArray(['issued' => 0, 'profileIssued' => 0, 'issuedAt' => null, 'distribution' => []])
        ->and(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)->copiesLeft()))->toBe(1);
})->with([
    // Started already: its own days, which include today.
    'ready' => [['status' => 'active'], 'ready', ['2026-01-01', '2026-12-31']],
    // Its 30 days, from today (Tuesday 27 October).
    'scheduled' => [['status' => 'active', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30'], 'scheduled', ['2026-10-27', '2026-11-25']],
    'scheduled, its copies valid 7 days from the issue' => [['status' => 'active', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'validity' => 'days', 'validity_days' => 7], 'scheduled', ['2026-10-27', '2026-11-02']],
    'scheduled, its copies valid to the month end' => [['status' => 'active', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'validity' => 'month_end'], 'scheduled', ['2026-10-27', '2026-10-31']],
]);

test('a test copy of a Scheduled Voucher is in the Wallet today and the till uses it; the Voucher is still not issued', function (array $attributes, string $stage) {
    fakeGeniePos();
    $voucher = makeVoucher(['valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', ...$attributes]);
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();

    appGet("members/{$this->staff->id}/vouchers", ['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190])->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.voucher_id', $voucher->id)
        ->assertJsonPath('data.0.valid_from', '2026-10-27')
        ->assertJsonPath('data.0.valid_until', '2026-11-25')
        ->assertJsonPath('data.0.not_applicable_reason', null)
        ->assertJsonPath('data.0.discount', 500);

    $order = (string) Str::uuid();
    $reservation = holdTestCopy($this->staff, $voucher, $order)->assertCreated()->assertJsonPath('discount', 500)->json('reservation_id');
    deliver(paid($this->staff, 1690, ['pos_order_id' => $order, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$reservation]]));

    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('voucher_id', $voucher->id)->sole()->status->value))->toBe('used')
        ->and(testedVoucherPage($voucher))->toBe(['stage' => $stage, 'issued' => 0, 'used' => 0, 'profileIssued' => 0, 'issuedAt' => null, 'distribution' => []]);
    appGet("members/{$this->staff->id}/vouchers")->assertOk()->assertJsonCount(0, 'data');
})->with([
    'scheduled' => [['status' => 'active'], 'scheduled'],
]);

test('a Draft is not finished, so Send to Test Members refuses it, and a test copy an older draft was sent is not usable (ADR-041 §3)', function () {
    fakeGeniePos();
    $voucher = makeVoucher(['status' => 'draft']);
    signInToTenant($this->tenant, ['marketer']);

    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])
        ->assertSessionHasErrors(['phones' => 'That Voucher is still a draft: create it to test it.']);
    expect(testCopies($voucher))->toHaveCount(0);

    // A test copy an older draft was sent (HITL 105, before Create made Vouchers live) is not usable while it is a draft.
    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($voucher, $this->staff->id, IssueSource::test(1))->forceFill(['test' => true])->save());
    appGet("members/{$this->staff->id}/vouchers")->assertOk()->assertJsonCount(0, 'data');
    // Nor can the app hold it on an order: the consumer contract has no draft code, so it reads as ended.
    holdTestCopy($this->staff, $voucher, (string) Str::uuid())->assertStatus(409)->assertJsonPath('code', 'voucher_ended');
});

test('a test copy is held while its Voucher is active or paused, and leaves the Wallet once it ends', function () {
    fakeGeniePos();
    $voucher = makeVoucher(['status' => 'active']);
    signInToTenant($this->tenant, ['admin']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();
    $held = fn () => appGet("members/{$this->staff->id}/vouchers")->assertOk()->json('data.*.voucher_id');
    $profile = fn () => $this->get("/members/{$this->staff->id}")->assertOk()->viewData('page')['props']['wallet']['latest'][0]['status'];

    expect($held())->toBe([$voucher->id])->and($profile())->toBe('held');

    $this->post("/vouchers/{$voucher->id}/pause")->assertSessionHasNoErrors();
    expect($held())->toBe([$voucher->id]);

    $this->post("/vouchers/{$voucher->id}/end")->assertSessionHasNoErrors();
    expect($held())->toBe([])->and($profile())->toBe('expired');
    holdTestCopy($this->staff, $voucher, (string) Str::uuid())->assertStatus(409)->assertJsonPath('code', 'voucher_ended');
});

test('a test send is not how Members get a Voucher: All Vouchers leaves it out of Given Through, and the Voucher stays Ready there', function () {
    $voucher = makeVoucher(['status' => 'active']);
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers.0.id', $voucher->id)
        ->where('vouchers.0.givenThrough', [])
        ->where('vouchers.0.stage.key', 'ready')
        ->where('vouchers.0.counts.issued', 0));
});

test('a test copy of a Voucher with fixed days that has started is usable to its last day, then not, while the Voucher is still active', function () {
    fakeGeniePos();
    $voucher = makeVoucher(['status' => 'active', 'valid_until' => '2026-11-15']);
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();
    $copy = copyOf($voucher, $this->staff);
    expect([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe(['2026-01-01', '2026-11-15']);

    // 23:59 on its last day, in Kuala Lumpur.
    $this->travelTo('2026-11-15T15:59:00Z');
    appGet("members/{$this->staff->id}/vouchers", ['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190])->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.valid_until', '2026-11-15')
        ->assertJsonPath('data.0.not_applicable_reason', null);

    // Midnight: the next day.
    $this->travelTo('2026-11-15T16:00:00Z');
    appGet("members/{$this->staff->id}/vouchers")->assertOk()->assertJsonCount(0, 'data');
    holdTestCopy($this->staff, $voucher, (string) Str::uuid())->assertStatus(409)->assertJsonPath('code', 'voucher_expired');
    expect(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)))
        ->status->value->toBe('active')
        ->ended_at->toBeNull();
});

test('beside a real issue, a test send counts in none of the Voucher\'s figures: issued, Distribution, Given Through and the copies left are the real one\'s', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher(['status' => 'active', 'cap_total' => 3]);
    signInToTenant($this->tenant, ['marketer']);

    // A test before the Voucher is issued, and another after.
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id, $this->other->id]])->assertSessionHasNoErrors();
    issueVoucher($voucher, $member);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id, $this->other->id]])->assertSessionHasNoErrors();
    expect(testCopies($voucher))->toHaveCount(4);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page
        ->where('voucher.stage.key', 'running')
        ->where('voucher.counts.issued', 1)
        ->where('profile.issued', 1)
        ->where('voucher.givenThrough', ['campaign'])
        ->where('distribution', [['source' => 'campaign', 'name' => 'Everyone', 'id' => null, 'points' => null]]));
    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers.0.id', $voucher->id)
        ->where('vouchers.0.counts.issued', 1)
        ->where('vouchers.0.givenThrough', ['campaign']));
    expect(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)->copiesLeft()))->toBe(2);
});

test('a copy valid to the month end, sent on the last day of a month, is a one-day copy', function (array $attributes) {
    // Saturday 31 October, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-31T04:00:00Z');
    fakeGeniePos();
    $voucher = makeVoucher(['validity' => 'month_end', ...$attributes]);
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();

    $copy = copyOf($voucher, $this->staff);
    expect([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe(['2026-10-31', '2026-10-31']);
    appGet("members/{$this->staff->id}/vouchers")->assertOk()->assertJsonCount(1, 'data');

    // Midnight in Kuala Lumpur. Keycloak's discovery and keys, cached for an hour, are fetched again.
    $this->travelTo('2026-10-31T16:00:00Z');
    $this->keycloak->discovery()->jwks();
    appGet("members/{$this->staff->id}/vouchers")->assertOk()->assertJsonCount(0, 'data');
})->with([
    'started' => [['status' => 'active']],
    'scheduled' => [['status' => 'active', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30']],
]);

test('a test copy is dated by the Malaysian day it is sent on: from 16:00 UTC, the next', function (string $at, array $attributes, array $days) {
    $this->travelTo($at);
    $voucher = makeVoucher(['status' => 'active', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', ...$attributes]);
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();

    $copy = copyOf($voucher, $this->staff);
    expect([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe($days);
})->with([
    // 00:00 on Wednesday 28 October in Kuala Lumpur, still the 27th in UTC.
    'just after midnight, fixed days' => ['2026-10-27T16:00:00Z', [], ['2026-10-28', '2026-11-26']],
    'just after midnight, 7 days from the issue' => ['2026-10-27T16:00:00Z', ['validity' => 'days', 'validity_days' => 7], ['2026-10-28', '2026-11-03']],
    'just after midnight, to the month end' => ['2026-10-27T16:00:00Z', ['validity' => 'month_end'], ['2026-10-28', '2026-10-31']],
    'a second before midnight' => ['2026-10-27T15:59:59Z', [], ['2026-10-27', '2026-11-25']],
]);

test('a promo code Voucher is sent to Test Members too, as v1.1 offers it; the test copies do not fix its Promo Code (ADR-050 §5)', function () {
    $voucher = makeVoucher(['status' => 'active', 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME50', 'promo_who' => 'any']);
    signInToTenant($this->tenant, ['marketer']);

    $this->from("/vouchers/{$voucher->id}")->post("/vouchers/{$voucher->id}/test", ['phones' => [$this->account->id]])->assertSessionHasNoErrors();

    expect(testCopies($voucher))->toBe([$this->staff->id])
        ->and(CurrentTenant::run(3, fn () => $voucher->fresh()->isIssued()))->toBeFalse();
});
