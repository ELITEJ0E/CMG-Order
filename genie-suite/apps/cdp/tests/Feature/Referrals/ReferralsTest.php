<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Push\ApnsEnvironment;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\PushDevices;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralCheck;
use App\Customer\Referrals\ReferralInvite;
use App\Customer\Referrals\ReferralReward;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Referrals (CDP hi-fi v1.0 `referral-rules.html`, group D5), a Mobile App product: a Member shares their code; a friend
| who signs up in the app with it joins as their referral, under the rules then; the friend's first order that qualifies
| rewards both, once, as a Voucher's copy or points. A void, or a refund below the minimum, takes both back. Checks block
| a referral from the referrer's own phone or a number that was a Member's; a referrer gets nothing past the yearly cap.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 26 Nov 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->otp = fakeOtpSender();
    enableLoyalty();
    $this->voucher = makeVoucher(['name' => 'Free drink']);
    $this->referrer = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina']);
});

/**
 * Save Hungry House's referral rules: by default on, RM 20 within 30 days, the referrer 500 points and the friend the
 * Free drink, 10 a year, checked by phone and device.
 *
 * @param  array<string, mixed>  $rules  ReferralTerms' arguments by name
 */
function saveReferralRules(array $rules = []): void
{
    $terms = new ReferralTerms(...[
        'enabled' => true,
        'minTier' => null,
        'minOrder' => 2000,
        'withinDays' => 30,
        'referrerReward' => ReferralReward::points(500),
        'memberReward' => ReferralReward::voucher(test()->voucher->id),
        'yearlyCap' => 10,
        'checks' => [ReferralCheck::Phone, ReferralCheck::Device],
        ...$rules,
    ]);

    CurrentTenant::run(3, fn () => app(Referrals::class)->save($terms, 1));
}

function referralCodeOf(Member $member): string
{
    return CurrentTenant::run(3, fn (): string => app(Referrals::class)->codeFor($member));
}

/**
 * A phone signs in through the mobile app with a referral code, on a device.
 */
function signUpWithCode(string $phone, ?string $code, string $device = 'friend-phone'): TestResponse
{
    $headers = fn (): array => mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => $device]);
    $challenge = test()->postJson('/api/v1/consumer/members/otp', ['phone' => $phone], $headers())->assertCreated()->json('challenge_id');

    return test()->postJson('/api/v1/consumer/members/verify', [
        'challenge_id' => $challenge,
        'code' => test()->otp->last(),
        'outlet_id' => 'OUT-12',
        'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true],
        'referral_code' => $code,
    ], $headers());
}

function referredFriend(string $phone = '60198765432'): Member
{
    return CurrentTenant::run(3, fn (): Member => Member::query()->where('phone', $phone)->sole());
}

function referralOf(Member $friend): Referral
{
    return CurrentTenant::run(3, fn (): Referral => Referral::query()->where('member_id', $friend->id)->sole());
}

/**
 * The friend's order on 26 Nov, collecting the amount in sen.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function friendPaid(Member $friend, int $collected, string $orderId = 'ORD-7', string $day = '2026-11-26', array $data = []): array
{
    return paid($friend, $collected, ['pos_order_id' => $orderId, 'business_date' => $day, 'completed_at' => "{$day}T05:00:00Z", ...$data]);
}

/**
 * The Member's copies of the Voucher, with their last day.
 *
 * @return list<string>
 */
function referralCopies(Voucher $voucher, Member $member): array
{
    return CurrentTenant::run(3, fn (): array => MemberVoucher::query()->where('voucher_id', $voucher->id)->where('member_id', $member->id)->get()
        ->map(fn (MemberVoucher $copy): string => $copy->expires_on->toDateString())->all());
}

function referralPoints(Member $member): array
{
    return array_values(array_filter(ledger($member), fn (array $entry): bool => $entry[0] === 'referral'));
}

test('a friend who signs up in the app with a code joins as a referral, under the rules then', function () {
    saveReferralRules();
    $code = referralCodeOf($this->referrer);

    // Codes are typed in any case, with spaces or dashes.
    signUpWithCode('+60198765432', strtolower(substr($code, 0, 4)).'-'.substr($code, 4))->assertCreated()
        ->assertJsonPath('referral', ['status' => 'pending', 'blocked_reason' => null, 'min_order' => 2000, 'expires_on' => '2026-12-26']);

    $referral = referralOf(referredFriend());
    expect([$referral->referrer_id, $referral->code, $referral->status->value, $referral->joined_on->toDateString()])
        ->toBe([$this->referrer->id, $code, 'pending', '2026-11-26'])
        ->and($referral->rules)->toEqual([
            'min_order' => 2000,
            'within_days' => 30,
            'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500],
            'member_reward' => ['kind' => 'voucher', 'voucher_id' => $this->voucher->id, 'points' => null],
            'yearly_cap' => 10,
        ])
        // A Member's code is made once and kept.
        ->and(referralCodeOf($this->referrer))->toBe($code)
        ->and($code)->toMatch('/^[2-9A-HJKMNP-Z]{8}$/');
});

test('the friend\'s first order that qualifies rewards both, once', function () {
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();

    // Below the minimum: nothing yet.
    deliver(friendPaid($friend, 1500, 'ORD-6'));
    expect(referralOf($friend)->status->value)->toBe('pending');

    deliver(friendPaid($friend, 2500, 'ORD-7'));
    deliver(friendPaid($friend, 9000, 'ORD-8', '2026-11-27'));

    $referral = referralOf($friend);
    expect([$referral->status->value, $referral->pos_order_id, $referral->first_order_amount, $referral->qualified_on->toDateString()])
        ->toBe(['rewarded', 'ORD-7', 2500, '2026-11-26'])
        ->and([$referral->referrer_outcome->value, $referral->referrer_points, $referral->member_outcome->value])->toBe(['given', 500, 'given'])
        ->and(referralPoints($this->referrer))->toBe([['referral', 500, 500, null]])
        ->and(referralCopies($this->voucher, $friend))->toBe(['2026-12-31']);

    // The daily run gives nothing twice.
    $this->artisan('referrals:rewards')->assertSuccessful();
    expect(referralPoints($this->referrer))->toHaveCount(1)->and(referralCopies($this->voucher, $friend))->toHaveCount(1);
});

test('a void, or a refund below the minimum, takes both rewards back; a smaller refund does not', function () {
    saveReferralRules(['referrerReward' => ReferralReward::voucher($this->voucher->id), 'memberReward' => ReferralReward::points(200)]);
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();
    deliver(friendPaid($friend, 3000));

    // RM 30 less RM 5 is still RM 25.
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-7', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 500]], 'refund_total' => 500]));
    expect(referralOf($friend)->status->value)->toBe('rewarded');

    // Less another RM 15 is RM 10.
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-7', 'order_version' => 3, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1500]], 'refund_total' => 1500]));

    $referral = referralOf($friend);
    expect($referral->status->value)->toBe('taken_back')
        ->and($referral->taken_back_at)->not->toBeNull()
        // The unused copy leaves the Wallet: its last day is yesterday.
        ->and(referralCopies($this->voucher, $this->referrer))->toBe(['2026-11-25'])
        // The friend's own 30 points for the order stay, less the refunds'.
        ->and(referralPoints($friend))->toBe([['referral', 200, 230, null], ['referral', -200, 10, null]]);

    // Taken back is final: a later order rewards nothing.
    deliver(friendPaid($friend, 5000, 'ORD-9'));
    expect(referralOf($friend)->status->value)->toBe('taken_back');
});

test('only an order from the day they joined and within the days allowed qualifies; one after leaves it expired', function () {
    saveReferralRules(['withinDays' => 7]);
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();

    deliver(friendPaid($friend, 5000, 'ORD-1', '2026-11-25'));
    deliver(friendPaid($friend, 5000, 'ORD-2', '2026-12-04'));

    $this->travelTo('2026-12-04T04:00:00Z');
    $this->artisan('referrals:rewards')->assertSuccessful();

    $referral = referralOf($friend);
    expect($referral->status->value)->toBe('pending')
        ->and($referral->state(now()->toImmutable()))->toBe('expired')
        ->and(referralPoints($this->referrer))->toBe([]);
});

test('a referrer gets nothing past the yearly cap, and their friends are rewarded all the same', function () {
    saveReferralRules(['yearlyCap' => 1]);
    $code = referralCodeOf($this->referrer);
    signUpWithCode('60198765432', $code, 'phone-a')->assertCreated();
    signUpWithCode('60198765433', $code, 'phone-b')->assertCreated();
    $first = referredFriend('60198765432');
    $second = referredFriend('60198765433');

    deliver(friendPaid($first, 2500, 'ORD-1'));
    deliver(friendPaid($second, 2500, 'ORD-2'));

    expect([referralOf($first)->referrer_outcome->value, referralOf($second)->referrer_outcome->value])->toBe(['given', 'capped'])
        ->and(referralOf($second)->member_outcome->value)->toBe('given')
        ->and(referralPoints($this->referrer))->toHaveCount(1);
});

test('a referrer\'s referrals settled at once are counted against the yearly cap one at a time', function () {
    saveReferralRules(['yearlyCap' => 1]);
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();
    $sql = [];
    DB::listen(function (QueryExecuted $query) use (&$sql): void {
        $sql[] = $query->sql.' '.json_encode($query->bindings);
    });

    deliver(friendPaid($friend, 2500));

    // The referrer's lock comes before the cap's count and before any Voucher is locked.
    $lock = collect($sql)->search(fn (string $query): bool => str_contains($query, 'pg_advisory_xact_lock') && str_contains($query, "referrals:cap:3:{$this->referrer->id}"));
    $count = collect($sql)->search(fn (string $query): bool => str_contains($query, 'count(*)') && str_contains($query, '"referrer_outcome"'));
    $voucher = collect($sql)->search(fn (string $query): bool => str_contains($query, 'from "vouchers"') && str_contains($query, 'for update'));
    expect($lock)->toBeInt()->and($lock)->toBeLessThan($count)->and($lock)->toBeLessThan($voucher)
        ->and(referralOf($friend)->referrer_outcome->value)->toBe('given');
});

test('settling locks both Members\' points before any Voucher, as holding a Voucher for an order does', function () {
    // The friend is given a Voucher and the referrer points: the Voucher must not be locked before the referrer's
    // points, or a hold the referrer makes on a copy of it (points, copies, Voucher) waits on this settle and it on them.
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();
    $sql = [];
    DB::listen(function (QueryExecuted $query) use (&$sql): void {
        $sql[] = $query->sql.' '.json_encode($query->bindings);
    });

    deliver(friendPaid($friend, 2500));

    $pointsOf = fn (Member $member): int|false => collect($sql)->search(fn (string $query): bool => str_contains($query, 'from "member_points"') && str_contains($query, 'for update') && str_contains($query, $member->id));
    $voucher = collect($sql)->search(fn (string $query): bool => str_contains($query, 'from "vouchers"') && str_contains($query, 'for update'));
    expect($pointsOf($this->referrer))->toBeInt()->toBeLessThan($voucher)
        ->and($pointsOf($friend))->toBeInt()->toBeLessThan($voucher)
        ->and(referralOf($friend)->referrer_outcome->value)->toBe('given')
        ->and(referralOf($friend)->member_outcome->value)->toBe('given');
});

test('a friend on the referrer\'s phone, or on a phone another referral joined on, is blocked and never rewarded', function () {
    saveReferralRules();
    $code = referralCodeOf($this->referrer);
    CurrentTenant::run(3, fn () => app(PushDevices::class)->register($this->referrer, 'aina-phone', DevicePlatform::Ios, DeviceProvider::Apns, 'token-aina', ApnsEnvironment::Production));

    signUpWithCode('60198765432', $code, 'aina-phone')->assertCreated()
        ->assertJsonPath('referral.status', 'blocked')->assertJsonPath('referral.blocked_reason', 'same_device');
    signUpWithCode('60198765433', $code, 'phone-b')->assertCreated()->assertJsonPath('referral.status', 'pending');
    signUpWithCode('60198765434', $code, 'phone-b')->assertCreated()->assertJsonPath('referral.blocked_reason', 'same_device');

    $blocked = referredFriend('60198765432');
    deliver(friendPaid($blocked, 5000));
    expect(referralOf($blocked)->status->value)->toBe('blocked')->and(referralCopies($this->voucher, $blocked))->toBe([]);
});

test('a number that was an anonymised Member\'s is blocked, unless staff turned that check off', function () {
    $former = Member::factory()->create(['tenant_id' => 3, 'phone' => '60198765432']);
    anonymise($former);
    saveReferralRules();

    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated()->assertJsonPath('referral.blocked_reason', 'same_phone');

    $other = Member::factory()->create(['tenant_id' => 3, 'phone' => '60198765433']);
    anonymise($other);
    saveReferralRules(['checks' => [ReferralCheck::Device]]);
    signUpWithCode('60198765433', referralCodeOf($this->referrer), 'phone-c')->assertCreated()->assertJsonPath('referral.status', 'pending');
});

test('a referral that can\'t be recorded never fails the sign-up: the friend joins as no one\'s referral', function () {
    // The device check off, two friends sign up on one phone: a phone brings in one referral all the same.
    saveReferralRules(['checks' => [ReferralCheck::Phone]]);
    $code = referralCodeOf($this->referrer);
    signUpWithCode('60198765432', $code, 'shared-phone')->assertCreated();

    signUpWithCode('60198765433', $code, 'shared-phone')->assertCreated()->assertJsonPath('referral', null);

    expect(CurrentTenant::run(3, fn (): int => Referral::query()->where('member_id', referredFriend('60198765433')->id)->count()))->toBe(0)
        ->and(referralOf(referredFriend())->status->value)->toBe('pending');
});

test('an existing Member who brings a code signs in as before, and joins as no one\'s referral', function () {
    saveReferralRules();
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60198765432']);

    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertOk()->assertJsonPath('referral', null);
    expect(CurrentTenant::run(3, fn () => Referral::query()->count()))->toBe(0);
});

test('a code no one has, or one that can\'t be used now, is 422 before the sign-in code is checked', function () {
    saveReferralRules(['minTier' => 'GOLD']);

    signUpWithCode('60198765432', 'NOSUCH22')->assertStatus(422)->assertJsonPath('code', 'referral_code_unknown');
    // The referrer is below Gold.
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertStatus(422)->assertJsonPath('code', 'referral_code_closed');

    saveReferralRules(['enabled' => false]);
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertStatus(422)->assertJsonPath('code', 'referral_code_closed');

    // No one was signed up, and the sign-in code is still good: it signs up without the referral code.
    expect(CurrentTenant::run(3, fn () => Member::query()->where('phone', '60198765432')->exists()))->toBeFalse();
    $this->postJson('/api/v1/consumer/members/verify', [
        'challenge_id' => $this->otp->sent[array_key_last($this->otp->sent)][2],
        'code' => $this->otp->last(),
        'outlet_id' => 'OUT-12',
        'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true],
    ], mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => 'friend-phone']))->assertCreated()->assertJsonPath('referral', null);
});

test('the mini program can\'t bring a referral code', function () {
    saveReferralRules();
    $challenge = signInCode('60198765432')->json('challenge_id');

    verifySignIn($challenge, $this->otp->last(), ['outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true], 'referral_code' => referralCodeOf($this->referrer)])
        ->assertBadRequest()->assertJson(['errors' => ['referral_code' => ['Only the mobile app takes referral codes.']]]);
});

test('turned off, referrals take no new friends, and those who joined still qualify on their rules', function () {
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    saveReferralRules(['enabled' => false]);

    deliver(friendPaid(referredFriend(), 2500));

    expect(referralOf(referredFriend())->status->value)->toBe('rewarded')->and(referralPoints($this->referrer))->toHaveCount(1);
});

test('a reward that can\'t be given is tried again each day for a week, then recorded as not given', function () {
    saveReferralRules();
    $code = referralCodeOf($this->referrer);
    signUpWithCode('60198765432', $code, 'phone-a')->assertCreated();
    signUpWithCode('60198765433', $code, 'phone-b')->assertCreated();
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => 'paused'])->save());

    deliver(friendPaid(referredFriend('60198765432'), 2500, 'ORD-1'));
    deliver(friendPaid(referredFriend('60198765433'), 2500, 'ORD-2'));
    expect(referralOf(referredFriend('60198765432'))->member_outcome)->toBeNull()
        ->and(referralOf(referredFriend('60198765432'))->referrer_outcome->value)->toBe('given');

    // Resumed: the next run gives it.
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => 'active'])->save());
    $this->artisan('referrals:rewards')->assertSuccessful();
    expect(referralOf(referredFriend('60198765432'))->member_outcome->value)->toBe('given');

    // Paused again for the other, past the week: not given, with why.
    $other = referredFriend('60198765433');
    CurrentTenant::run(3, fn () => Referral::query()->where('member_id', $other->id)->update(['member_outcome' => null, 'member_member_voucher_id' => null]));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $other->id)->delete());
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => 'paused'])->save());
    $this->travelTo('2026-12-03T17:00:00Z');
    $this->artisan('referrals:rewards')->assertSuccessful();

    $referral = referralOf($other);
    expect($referral->member_outcome->value)->toBe('not_given')->and($referral->member_note)->not->toBeEmpty();
});

test('while loyalty is off a points reward is not credited: tried again each day for a week, then recorded as not given', function () {
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();
    enableLoyalty(['enabled' => false], '2026-11-26T03:00:00Z');

    deliver(friendPaid($friend, 2500));

    // The friend's Voucher is given; the referrer's points wait, uncredited.
    $referral = referralOf($friend);
    expect($referral->member_outcome->value)->toBe('given')
        ->and($referral->referrer_outcome)->toBeNull()
        ->and(referralPoints($this->referrer))->toBe([]);

    // Loyalty is on again within the week: the next run credits them.
    enableLoyalty([], '2026-11-27T03:00:00Z');
    $this->travelTo('2026-11-27T04:00:00Z');
    $this->artisan('referrals:rewards')->assertSuccessful();
    expect(referralOf($friend)->referrer_outcome->value)->toBe('given')
        ->and(referralPoints($this->referrer))->toHaveCount(1);
});

test('loyalty off for the whole week: the points are recorded as not given, with why', function () {
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    $friend = referredFriend();
    enableLoyalty(['enabled' => false], '2026-11-26T03:00:00Z');
    deliver(friendPaid($friend, 2500));

    $this->travelTo('2026-12-03T17:00:00Z');
    $this->artisan('referrals:rewards')->assertSuccessful();

    $referral = referralOf($friend);
    expect($referral->referrer_outcome->value)->toBe('not_given')
        ->and($referral->referrer_note)->toBe('Loyalty is off.')
        ->and(referralPoints($this->referrer))->toBe([]);
});

test('without the Mobile App nothing is given', function () {
    saveReferralRules();
    signUpWithCode('60198765432', referralCodeOf($this->referrer))->assertCreated();
    fakeGeniePos([organization(3, 'Hungry House', ['cdp'])]);
    // The directory is read again, not from its cache.
    Cache::forget('cdp:tenant-directory:3');

    deliver(friendPaid(referredFriend(), 2500));

    expect(referralOf(referredFriend())->status->value)->toBe('pending')->and(referralPoints($this->referrer))->toBe([]);
});

/*
| Refer a Friend in the app
*/

test('the app reads the Member\'s code, the rules a friend joins under and their friends so far', function () {
    saveReferralRules(['minTier' => null]);
    signUpWithCode('60198765432', referralCodeOf($this->referrer), 'phone-a')->assertCreated();
    signUpWithCode('60198765433', referralCodeOf($this->referrer), 'phone-b')->assertCreated();
    deliver(friendPaid(referredFriend('60198765432'), 2500));

    appGet("members/{$this->referrer->id}/referral")->assertOk()->assertExactJson(['data' => [
        'code' => referralCodeOf($this->referrer),
        'can_refer' => true,
        'rules' => [
            'min_order' => 2000,
            'within_days' => 30,
            'yearly_cap' => 10,
            'referrer_reward' => ['kind' => 'points', 'points' => 500, 'voucher' => null],
            'member_reward' => ['kind' => 'voucher', 'points' => null, 'voucher' => ['id' => $this->voucher->id, 'name' => 'Free drink']],
        ],
        'friends' => ['joined' => 2, 'waiting' => 1, 'rewarded' => 1, 'rewarded_this_year' => 1],
    ]]);

    saveReferralRules(['enabled' => false]);
    appGet("members/{$this->referrer->id}/referral")->assertOk()->assertJsonPath('data.code', null)->assertJsonPath('data.can_refer', false);
});

test('the app counts the invites a Member sends, and nothing about the friend', function () {
    saveReferralRules();

    appPost("members/{$this->referrer->id}/referral-invites", ['channel' => 'whatsapp'])->assertNoContent();
    appPost("members/{$this->referrer->id}/referral-invites")->assertNoContent();
    appPost("members/{$this->referrer->id}/referral-invites", ['channel' => 'pigeon'])->assertBadRequest();

    expect(CurrentTenant::run(3, fn () => ReferralInvite::query()->orderBy('id')->pluck('channel')->all()))->toBe(['whatsapp', null]);

    saveReferralRules(['enabled' => false]);
    appPost("members/{$this->referrer->id}/referral-invites")->assertStatus(409)->assertJsonPath('code', 'referrals_closed');
});

test('Refer a Friend is the mobile app\'s only', function () {
    saveReferralRules();

    $this->getJson("/api/v1/consumer/members/{$this->referrer->id}/referral", miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'referrals_app_only');
    $this->postJson("/api/v1/consumer/members/{$this->referrer->id}/referral-invites", [], miniProgramHeaders(headers: ['Idempotency-Key' => (string) Str::uuid()]))
        ->assertForbidden()->assertJsonPath('code', 'referrals_app_only');
});

/*
| Staff pages: Referral Performance, All Referrals and the member's Referrals tab
*/

test('Referral Performance counts invites, sign-ups, successful referrals and referred Members\' sales, and ranks the referrers', function () {
    saveReferralRules();
    $mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123450000', 'first_name' => 'Mei']);
    appPost("members/{$this->referrer->id}/referral-invites", ['channel' => 'whatsapp'])->assertNoContent();
    appPost("members/{$this->referrer->id}/referral-invites")->assertNoContent();
    signUpWithCode('60198765432', referralCodeOf($this->referrer), 'phone-a')->assertCreated();
    signUpWithCode('60198765433', referralCodeOf($this->referrer), 'phone-b')->assertCreated();
    signUpWithCode('60198765434', referralCodeOf($mei), 'phone-c')->assertCreated();
    deliver(friendPaid(referredFriend('60198765432'), 2500, 'ORD-1'));
    deliver(friendPaid(referredFriend('60198765432'), 1000, 'ORD-2'));
    deliver(friendPaid(referredFriend('60198765434'), 4000, 'ORD-3'));

    signInToTenant($this->tenant, ['admin']);
    $this->get('/referrals?period=30')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Referrals/Performance')
        ->where('hasReferrals', true)
        ->where('performance.now', ['invites' => 2, 'signedUp' => 3, 'successful' => 2, 'vouchersUsed' => 0, 'sales' => 7500])
        // One successful referral each: Mei's friend spent more.
        ->where('performance.top.0', ['key' => $mei->id, 'name' => $mei->name, 'successful' => 1, 'sales' => 4000, 'href' => "/members/{$mei->id}"])
        ->where('performance.top.1.key', $this->referrer->id));

    // Without personal data, a referrer is their member code, and opens nothing.
    signInToTenant($this->tenant, ['analyst']);
    $this->get('/referrals?period=30')->assertInertia(fn ($page) => $page
        ->where('performance.top.0.name', CurrentTenant::run(3, fn () => $mei->fresh()->code))
        ->where('performance.top.0.href', null));
});

test('each Referral Performance figure opens its page: its trend, the figure set beside it and its breakdown (D5)', function () {
    saveReferralRules();
    // An order in April, so the 30 days have a period before them.
    CurrentTenant::run(3, fn () => PosOrder::factory()->create(['tenant_id' => 3, 'business_date' => '2026-04-01', 'completed_at' => '2026-04-01T04:00:00Z']));
    $mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123450000', 'first_name' => 'Mei']);
    appPost("members/{$this->referrer->id}/referral-invites", ['channel' => 'whatsapp'])->assertNoContent();
    appPost("members/{$this->referrer->id}/referral-invites")->assertNoContent();
    signUpWithCode('60198765432', referralCodeOf($this->referrer), 'phone-a')->assertCreated();
    signUpWithCode('60198765433', referralCodeOf($this->referrer), 'phone-b')->assertCreated();
    signUpWithCode('60198765434', referralCodeOf($mei), 'phone-c')->assertCreated();
    $friend = referredFriend('60198765432');
    deliver(friendPaid($friend, 2500, 'ORD-1', data: ['outlet_id' => 'OUT-1', 'channel' => 'app']));
    deliver(friendPaid(referredFriend('60198765434'), 4000, 'ORD-3', data: ['outlet_id' => 'OUT-2']));
    // The friend uses the Free drink their referral gave them, on an app order at OUT-1, for RM 5 off.
    $copy = copyOf($this->voucher, $friend);
    $order = orderOn($friend, '2026-11-26', ['outlet_id' => 'OUT-1', 'channel' => 'app'], $copy);
    CurrentTenant::run(3, fn () => $copy->forceFill(['status' => 'used', 'used_at' => now(), 'reservation_id' => Reservation::query()->where('pos_order_id', $order->pos_order_id)->value('id')])->save());
    // The referrer's tier is the one they hold now; Mei has none yet.
    CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $this->referrer->id)->update(['tier' => 'GOLD']));
    signInToTenant($this->tenant, ['admin']);

    $tiers = fn (int $gold, int $none): array => [
        ['key' => 'BRONZE', 'now' => 0, 'before' => 0], ['key' => 'SILVER', 'now' => 0, 'before' => 0], ['key' => 'GOLD', 'now' => $gold, 'before' => 0],
        ['key' => 'PLATINUM', 'now' => 0, 'before' => 0], ...($none === 0 ? [] : [['key' => '', 'now' => $none, 'before' => 0]]),
    ];

    $this->get('/referrals/performance/invites-sent?period=30')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Referrals/Measure')
        ->where('measure', 'invites')
        ->where('performance.now', ['invites' => 2, 'signedUp' => 3, 'successful' => 2, 'vouchersUsed' => 1, 'sales' => 9500, 'issued' => 2, 'discount' => 500])
        ->where('performance.before', ['invites' => 0, 'signedUp' => 0, 'successful' => 0, 'vouchersUsed' => 0, 'sales' => 0, 'issued' => 0, 'discount' => 0])
        ->where('performance.series.invites', fn ($invites) => $invites->sum() === 2)
        // Every tier of the programme's, in its order, then referrers with no tier yet when there are some.
        ->where('performance.breakdown', ['tier' => $tiers(2, 0)])
        ->where('performance.tiers.2', ['code' => 'GOLD', 'name' => 'Gold']));

    $this->get('/referrals/performance/signed-up?period=30')->assertInertia(fn ($page) => $page
        ->where('measure', 'signedUp')
        ->where('performance.breakdown', ['tier' => $tiers(2, 1)]));

    $this->get('/referrals/performance/successful-referrals?period=30')->assertInertia(fn ($page) => $page
        ->where('measure', 'successful')
        // The outlet of the friend's first order that qualified.
        ->where('performance.breakdown.outlet', fn ($outlets) => collect($outlets)->sortBy('key')->values()->all() === [
            ['key' => 'OUT-1', 'now' => 1, 'before' => 0], ['key' => 'OUT-2', 'now' => 1, 'before' => 0],
        ])
        ->has('outletNames'));

    $this->get('/referrals/performance/referral-vouchers-used?period=30')->assertInertia(fn ($page) => $page
        ->where('measure', 'vouchersUsed')
        ->where('givesVouchers', true)
        ->where('performance.breakdown', ['channel' => [['key' => 'app', 'now' => 1, 'before' => 0]]]));

    $this->get('/referrals/performance/referred-sales?period=30')->assertInertia(fn ($page) => $page
        ->where('measure', 'sales')
        ->where('performance.breakdown', [
            'channel' => [['key' => 'app', 'now' => 5500, 'before' => 0], ['key' => 'pos', 'now' => 4000, 'before' => 0]],
            'outlet' => [['key' => 'OUT-1', 'now' => 5500, 'before' => 0], ['key' => 'OUT-2', 'now' => 4000, 'before' => 0]],
        ]));

    // Rules that reward only in points issue no Vouchers to set beside.
    saveReferralRules(['memberReward' => ReferralReward::points(100)]);
    $this->get('/referrals/performance/referral-vouchers-used')->assertInertia(fn ($page) => $page->where('givesVouchers', false));
});

test('the figure pages are the Mobile App\'s, and only these five', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->get('/referrals/performance/signed-up')->assertOk()->assertInertia(fn ($page) => $page->where('hasReferrals', false));
    $this->get('/referrals/performance/top-referrers')->assertNotFound();

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/referrals/performance/signed-up')->assertForbidden();
});

test('before any invite or referral, Referral Performance offers the rules', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/referrals')->assertOk()->assertInertia(fn ($page) => $page->where('hasReferrals', false)->where('rulesSaved', false)->where('canEdit', true));
});

test('All Referrals lists every friend who joined with a code in the period, by Status tab, search, and sorted on any column (LR-23, LR-24)', function () {
    saveReferralRules();
    // The Tenant's first POS Order, which the period may reach back to.
    deliver(paid($this->referrer, 1000, ['pos_order_id' => 'ORD-0', 'business_date' => '2026-09-01', 'completed_at' => '2026-09-01T05:00:00Z']));
    $code = referralCodeOf($this->referrer);
    CurrentTenant::run(3, fn () => app(PushDevices::class)->register($this->referrer, 'aina-phone', DevicePlatform::Ios, DeviceProvider::Apns, 'token-aina', ApnsEnvironment::Production));
    signUpWithCode('60198765432', $code, 'phone-a')->assertCreated();
    signUpWithCode('60198765433', $code, 'phone-b')->assertCreated();
    signUpWithCode('60198765434', $code, 'aina-phone')->assertCreated();
    [$rewarded, $waiting, $blocked] = array_map(fn (string $phone): int => referralOf(referredFriend($phone))->id, ['60198765432', '60198765433', '60198765434']);
    // The first joined the day before.
    CurrentTenant::run(3, fn () => Referral::query()->whereKey($rewarded)->update(['joined_on' => '2026-11-25', 'expires_on' => '2026-12-25']));
    deliver(friendPaid(referredFriend('60198765432'), 2500, 'ORD-1'));

    signInToTenant($this->tenant, ['admin']);
    $ids = fn (string $url): array => array_column($this->get($url)->viewData('page')['props']['list']['rows'], 'id');

    // Highest first order first, those with none after, newest first.
    $this->get('/referrals/all')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Referrals/Index')
        ->where('period.days', 28)
        ->where('firstOrderOn', '2026-09-01')
        ->where('query.sort', 'firstOrderAmount')
        ->where('query.dir', 'desc')
        ->where('tabs', [['key' => 'all', 'count' => 3], ['key' => 'rewarded', 'count' => 1], ['key' => 'progress', 'count' => 1], ['key' => 'closed', 'count' => 1]])
        ->where('list.rows.0.id', $rewarded)
        ->where('list.rows.1.state', 'blocked')
        ->where('list.rows.1.blockedReason', 'same_device')
        ->where('list.rows.1.referrer', ['id' => $this->referrer->id, 'code' => CurrentTenant::run(3, fn () => $this->referrer->fresh()->code), 'name' => $this->referrer->name, 'anonymised' => false])
        ->where('any', true));

    expect($ids('/referrals/all'))->toBe([$rewarded, $blocked, $waiting])
        ->and($ids('/referrals/all?tab=rewarded'))->toBe([$rewarded])
        ->and($ids('/referrals/all?tab=progress'))->toBe([$waiting])
        ->and($ids('/referrals/all?tab=closed'))->toBe([$blocked])
        ->and($ids('/referrals/all?q=0198765433'))->toBe([$waiting])
        ->and($ids('/referrals/all?q='.$code))->toHaveCount(3)
        ->and($ids('/referrals/all?sort=firstOrderAmount&dir=asc'))->toBe([$rewarded, $blocked, $waiting])
        ->and($ids('/referrals/all?sort=firstOrderOn'))->toBe([$rewarded, $blocked, $waiting])
        ->and($ids('/referrals/all?sort=joined&dir=asc'))->toBe([$rewarded, $blocked, $waiting])
        ->and($ids('/referrals/all?sort=status'))->toBe([$rewarded, $waiting, $blocked])
        ->and($ids('/referrals/all?sort=status&dir=desc'))->toBe([$blocked, $waiting, $rewarded])
        ->and($ids('/referrals/all?sort=referrer'))->toHaveCount(3)
        ->and($ids('/referrals/all?sort=member&dir=desc'))->toHaveCount(3)
        ->and($ids('/referrals/all?sort=nonsense'))->toBe([$rewarded, $blocked, $waiting]);

    $row = collect($this->get('/referrals/all?tab=rewarded')->viewData('page')['props']['list']['rows'])->sole();
    expect([$row['firstOrderOn'], $row['firstOrderAmount'], $row['referrerReward']['outcome'], $row['memberReward']['outcome']])->toBe(['2026-11-26', 2500, 'given', 'given']);

    // A friend who joined before the last 28 days is in a longer period only.
    CurrentTenant::run(3, fn () => Referral::query()->whereKey($blocked)->update(['joined_on' => '2026-10-01']));
    expect($ids('/referrals/all'))->toBe([$rewarded, $waiting])
        ->and($ids('/referrals/all?period=91'))->toBe([$rewarded, $waiting, $blocked]);
    $this->get('/referrals/all')->assertInertia(fn ($page) => $page->where('tabs.0.count', 2));
});

test('All Referrals names Members, so it needs their personal data and the Mobile App', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->get('/referrals/all')->assertForbidden();
    $this->get('/')->assertInertia(fn ($page) => $page->where('nav.allReferrals', false)->where('nav.referrals', true));

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/referrals/all')->assertForbidden();
    $this->get('/referrals')->assertForbidden();
});

test('the member page shows the code, the invites, who referred them and the friends they referred', function () {
    saveReferralRules();
    $code = referralCodeOf($this->referrer);
    appPost("members/{$this->referrer->id}/referral-invites")->assertNoContent();
    signUpWithCode('60198765432', $code)->assertCreated();
    $friend = referredFriend();
    deliver(friendPaid($friend, 2500));

    signInToTenant($this->tenant, ['admin']);
    $this->get("/members/{$this->referrer->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('referrals.code', $code)
        ->where('referrals.invites', 1)
        ->where('referrals.referredBy', null)
        ->where('referrals.total', 1)
        // Successful: the friends whose referral paid out, the links row's "1 successful".
        ->where('referrals.successful', 1)
        ->where('referrals.friends.0.member.id', $friend->id)
        ->where('referrals.friends.0.state', 'rewarded')
        ->where('referrals.voucherNames', [(string) $this->voucher->id => 'Free drink'])
        ->where('referrals.pointsName', ['one' => 'point', 'many' => 'points']));

    $this->get("/members/{$friend->id}")->assertInertia(fn ($page) => $page
        ->where('referrals.referredBy.referrer.id', $this->referrer->id)
        ->where('referrals.friends', [])
        ->where('referrals.successful', 0));

    // Without the Mobile App, there is no Referrals tab.
    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get("/members/{$this->referrer->id}")->assertInertia(fn ($page) => $page->where('referrals', null));
});
