<?php

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\OfferKind;
use App\Customer\Vouchers\CollectPromoCode;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\PromoWho;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCode;
use App\Customer\Vouchers\VoucherCodeBatch;
use App\Customer\Vouchers\VoucherCodes;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\WhoCanUse;
use App\Http\Api\ApiProblem;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\EvaluateSegment;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\SegmentMembership;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Collecting a promo code (voucher builder V12b, ADR-050; CDP prototype v1.1 `voucher-builder.html` How Promo Codes
| Work): the Member types a code in the app's code-entry box, and the CDP puts a copy of its Voucher in their Wallet,
| under the code's batch's issue, to hold and use as any copy. Once per Member; five unknown codes in a row lock code
| entry for 15 minutes.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    enableLoyalty();
    $this->mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456780', 'first_name' => 'Mei', 'created_at' => '2026-09-01T00:00:00Z']);
    $this->ali = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456781', 'first_name' => 'Ali', 'created_at' => '2026-09-01T00:00:00Z']);
});

/**
 * A live promo Voucher, RM5 off through November, with its first batch made as Create makes it: by default the shared
 * code TEATIME50.
 *
 * @param  array<string, mixed>  $attributes
 */
function codeVoucher(array $attributes = []): Voucher
{
    $voucher = makeVoucher([
        'name' => 'Tea Time', 'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30',
        'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME50', 'promo_who' => 'any',
        ...$attributes,
    ]);
    CurrentTenant::run(3, fn () => app(VoucherCodes::class)->firstBatch($voucher, 1));

    return $voucher;
}

/**
 * A unique-code promo Voucher's codes, oldest first.
 *
 * @return list<string>
 */
function codesOf(Voucher $voucher): array
{
    return CurrentTenant::run(3, fn (): array => VoucherCode::query()->where('voucher_id', $voucher->id)->orderBy('id')->pluck('code')->all());
}

function collectCode(Member $member, string $code, ?string $idempotencyKey = null): TestResponse
{
    return appPost("members/{$member->id}/voucher-codes", ['code' => $code], $idempotencyKey);
}

/**
 * The Member's copies of the Voucher, test copies too.
 *
 * @return list<MemberVoucher>
 */
function promoCopies(Voucher $voucher, ?Member $member = null): array
{
    return CurrentTenant::run(3, fn (): array => MemberVoucher::query()->where('voucher_id', $voucher->id)
        ->when($member !== null, fn ($query) => $query->where('member_id', $member->id))->get()->all());
}

test('a shared code, typed loosely, puts a copy of its Voucher in the Wallet under its batch\'s issue', function () {
    $voucher = codeVoucher(['description' => 'Any bill after 3pm.']);
    $batch = CurrentTenant::run(3, fn () => VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->sole());

    $response = collectCode($this->mei, ' tea time-50 ')->assertCreated();
    [$copy] = promoCopies($voucher, $this->mei);
    $issue = CurrentTenant::run(3, fn () => OfferIssue::query()->findOrFail($copy->offer_issue_id));

    expect($response->json())->toMatchArray(['member_voucher_id' => $copy->id, 'collected_at' => '2026-10-27T04:00:00Z'])
        ->and($response->json('voucher'))->toMatchArray([
            'voucher_id' => $voucher->id, 'copies' => 1, 'direct' => false, 'name' => 'Tea Time', 'description' => 'Any bill after 3pm.',
            'amount' => 500, 'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30', 'applicable' => true, 'not_applicable_reason' => null, 'holds' => [],
        ])
        ->and([$issue->source, $issue->issue_key, $issue->source_name, $issue->members, $issue->issued])->toBe(['promo_code', $batch->issueKey(), 'TEATIME50', 1, 1])
        ->and([$copy->valid_from->toDateString(), $copy->expires_on->toDateString(), $copy->test])->toBe(['2026-10-01', '2026-11-30', false])
        // The first copy fixes its terms (D9).
        ->and(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)->first_issued_at?->toIso8601ZuluString()))->toBe('2026-10-27T04:00:00Z')
        // A shared code's row is never one Member's.
        ->and(CurrentTenant::run(3, fn () => VoucherCode::query()->where('code', 'TEATIME50')->value('member_voucher_id')))->toBeNull();

    // The Wallet lists it as any copy.
    appGet("members/{$this->mei->id}/vouchers")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.voucher_id', $voucher->id)->assertJsonPath('data.0.copies', 1);

    // Another Member collects the same code, under the same issue.
    collectCode($this->ali, 'TEATIME50')->assertCreated();
    expect(CurrentTenant::run(3, fn () => OfferIssue::query()->where('voucher_id', $voucher->id)->get(['members', 'issued'])->toArray()))->toBe([['members' => 2, 'issued' => 2]]);
});

test('a unique code is collected once: its row points at the copy, and another Member is refused it', function () {
    $voucher = codeVoucher(['promo_kind' => 'unique', 'promo_code' => null, 'promo_count' => 2, 'promo_prefix' => 'HH']);
    [$code, $other] = codesOf($voucher);

    $copy = collectCode($this->mei, strtolower($code))->assertCreated()->json('member_voucher_id');
    $row = CurrentTenant::run(3, fn () => VoucherCode::query()->where('code', $code)->sole());
    expect([$row->member_voucher_id, $row->collected_at->toIso8601ZuluString()])->toBe([$copy, '2026-10-27T04:00:00Z'])
        ->and(CurrentTenant::run(3, fn () => OfferIssue::query()->where('voucher_id', $voucher->id)->value('source_name')))->toBe('First batch');

    collectCode($this->ali, $code)->assertStatus(409)->assertJson(['code' => 'promo_code_used']);
    // The same Member again, by the same code or the Voucher's other one: once per Member.
    collectCode($this->mei, $code)->assertStatus(409)->assertJson(['code' => 'promo_code_already_collected']);
    collectCode($this->mei, $other)->assertStatus(409)->assertJson(['code' => 'promo_code_already_collected']);
    collectCode($this->ali, $other)->assertCreated();

    expect(promoCopies($voucher))->toHaveCount(2)
        ->and(CurrentTenant::run(3, fn () => VoucherCode::query()->where('voucher_id', $voucher->id)->whereNull('member_voucher_id')->count()))->toBe(0);
});

test('a batch Add Codes made collects under its own issue, named by its place; once per Member counts every batch', function () {
    $voucher = codeVoucher();
    $instagram = CurrentTenant::run(3, fn () => app(VoucherCodes::class)->addBatch($voucher, 'instagram', 2, 'IG', 1));
    $code = collect(codesOf($voucher))->first(fn (string $code): bool => str_starts_with($code, 'IG'));

    collectCode($this->mei, $code)->assertCreated();
    expect(CurrentTenant::run(3, fn () => OfferIssue::query()->where('issue_key', $instagram->issueKey())->value('source_name')))->toBe('IG (Instagram)');
    collectCode($this->mei, 'TEATIME50')->assertStatus(409)->assertJson(['code' => 'promo_code_already_collected']);
});

test('a shared code is collected up to the Voucher\'s total cap', function () {
    $voucher = codeVoucher(['cap_total' => 2]);
    $siti = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456782']);

    collectCode($this->mei, 'TEATIME50')->assertCreated();
    collectCode($this->ali, 'TEATIME50')->assertCreated();
    collectCode($siti, 'TEATIME50')->assertStatus(409)->assertJson(['code' => 'promo_code_limit_reached', 'limit' => 'total']);

    expect(promoCopies($voucher))->toHaveCount(2);
});

test('a stored limit per Member is checked, and named', function () {
    $voucher = codeVoucher(['cap_per_member' => 1]);
    // A copy the Member got another way: nothing gives a promo Voucher out today, so made by hand.
    CurrentTenant::run(3, function () use ($voucher): void {
        $issue = OfferIssue::query()->create([
            'offer' => OfferKind::Voucher, 'voucher_id' => $voucher->id, 'source' => 'segment', 'source_name' => 'Before', 'issue_key' => 'seed:before',
            'members' => 1, 'issued' => 1, 'already_held' => 0, 'issued_at' => now(),
        ]);
        MemberVoucher::query()->create([
            'voucher_id' => $voucher->id, 'member_id' => $this->mei->id, 'offer_issue_id' => $issue->id, 'status' => 'unused',
            'issued_at' => now(), 'valid_from' => '2026-10-01', 'expires_on' => '2026-11-30',
        ]);
    });

    collectCode($this->mei, 'TEATIME50')->assertStatus(409)->assertJson(['code' => 'promo_code_limit_reached', 'limit' => 'per_member']);
});

test('a code whose Voucher is ended, past its last day, paused or not yet started collects nothing, and does not count as wrong', function () {
    codeVoucher(['name' => 'Ended', 'promo_code' => 'ENDED1', 'status' => VoucherStatus::Ended, 'ended_at' => now()]);
    codeVoucher(['name' => 'Past', 'promo_code' => 'PAST1', 'valid_until' => '2026-10-26']);
    codeVoucher(['name' => 'Paused', 'promo_code' => 'PAUSED1', 'status' => VoucherStatus::Paused]);
    codeVoucher(['name' => 'Later', 'promo_code' => 'LATER1', 'valid_from' => '2026-11-01']);

    collectCode($this->mei, 'ENDED1')->assertStatus(409)->assertJson(['code' => 'promo_code_expired']);
    collectCode($this->mei, 'PAST1')->assertStatus(409)->assertJson(['code' => 'promo_code_expired']);
    collectCode($this->mei, 'PAUSED1')->assertStatus(409)->assertJson(['code' => 'promo_code_paused']);
    collectCode($this->mei, 'LATER1')->assertStatus(409)->assertJson(['code' => 'promo_code_not_started', 'starts_on' => '2026-11-01', 'detail' => "The code's Voucher starts on 2026-11-01."]);

    // None was a guess: the first unknown code leaves four tries.
    collectCode($this->mei, 'NOSUCHCODE')->assertNotFound()->assertJson(['code' => 'promo_code_unknown', 'attempts_left' => 4]);
    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(0);

    // From its first day, Malaysian time, the code works.
    $this->travelTo('2026-10-31T16:00:00Z');
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'LATER1')->assertCreated();
});

test('an unknown code, a draft\'s and another Tenant\'s are unknown', function () {
    $draft = codeVoucher(['name' => 'Draft', 'promo_code' => 'DRAFT1']);
    CurrentTenant::run(3, fn () => Voucher::query()->whereKey($draft->id)->update(['status' => VoucherStatus::Draft]));
    Tenant::factory()->create(['id' => 4]);
    CurrentTenant::run(4, fn () => app(VoucherCodes::class)->firstBatch(Voucher::query()->create([
        'name' => 'Elsewhere', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30',
        'created_by' => 1, 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'ELSEWHERE', 'promo_who' => 'any',
    ]), 1));

    collectCode($this->mei, 'DRAFT1')->assertNotFound()->assertJson(['code' => 'promo_code_unknown', 'attempts_left' => 4]);
    collectCode($this->mei, 'ELSEWHERE')->assertNotFound()->assertJson(['code' => 'promo_code_unknown', 'attempts_left' => 3]);
    collectCode($this->mei, '--')->assertNotFound()->assertJson(['code' => 'promo_code_unknown', 'attempts_left' => 2]);
});

test('five unknown codes in a row lock code entry for 15 minutes, a right code too; a collect clears the count', function () {
    codeVoucher();
    codeVoucher(['name' => 'Second', 'promo_code' => 'SECOND1']);

    // Three wrong, then a right one: the count starts again.
    foreach ([4, 3, 2] as $left) {
        collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', $left);
    }
    collectCode($this->mei, 'TEATIME50')->assertCreated();

    foreach ([4, 3, 2, 1] as $left) {
        collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', $left);
    }
    collectCode($this->mei, 'WRONG')->assertStatus(429)->assertJson(['code' => 'promo_code_locked'])->assertHeader('Retry-After', '900');
    collectCode($this->mei, 'SECOND1')->assertStatus(429)->assertJson(['code' => 'promo_code_locked'])->assertHeader('Retry-After', '900');
    // Only that Member is locked.
    collectCode($this->ali, 'SECOND1')->assertCreated();

    $this->travel(14)->minutes();
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'SECOND1')->assertStatus(429)->assertHeader('Retry-After', '60');

    $this->travel(1)->minutes();
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', 4);
    collectCode($this->mei, 'SECOND1')->assertCreated();
});

test('a run of wrong codes is counted for an hour from its first', function () {
    codeVoucher();

    foreach ([4, 3, 2] as $left) {
        collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', $left);
    }
    $this->travel(59)->minutes();
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', 1);

    // An hour after the run's first wrong code, it is over: the next starts a new one.
    $this->travel(1)->minutes();
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', 4);
});

test('attempts at once are counted before their codes are looked up: no more than five are looked up before the lock', function () {
    codeVoucher();
    // Each attempt's lookup starts the next attempt while it is still in flight: six at once.
    $lookups = 0;
    $answers = [];
    DB::listen(function (QueryExecuted $query) use (&$lookups, &$answers): void {
        if (! str_contains($query->sql, 'from "voucher_codes"')) {
            return;
        }
        $lookups++;
        if ($lookups < 6) {
            try {
                app(CollectPromoCode::class)->handle($this->mei, "WRONG{$lookups}");
            } catch (ApiProblem $problem) {
                $answers[] = [$problem->status, $problem->errorCode, $problem->headers['Retry-After'] ?? null];
            }
        }
    });

    collectCode($this->mei, 'WRONG0')->assertNotFound()->assertJsonPath('attempts_left', 4);

    // The sixth was refused before its lookup; the fifth wrong code locked code entry.
    expect($lookups)->toBe(5)->and($answers)->toBe([
        [429, 'promo_code_locked', '900'],
        [429, 'promo_code_locked', '900'],
        [404, 'promo_code_unknown', null],
        [404, 'promo_code_unknown', null],
        [404, 'promo_code_unknown', null],
    ]);
    collectCode($this->mei, 'TEATIME50')->assertStatus(429)->assertJson(['code' => 'promo_code_locked']);

    // A refused attempt was given back: after the lock, a new run of five.
    $this->travel(15)->minutes();
    $this->keycloak->discovery()->jwks();
    collectCode($this->mei, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', 4);
});

test('who can collect: new Members joined after the code went live, existing ones before; a later batch goes live when made', function () {
    $new = codeVoucher(['name' => 'New', 'promo_code' => 'NEWBIE', 'promo_who' => PromoWho::New]);
    $existing = codeVoucher(['name' => 'Existing', 'promo_code' => 'LOYAL', 'promo_who' => PromoWho::Existing]);
    // Joined after the codes were made (today, 12:00), the Vouchers' first day long past.
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    $siti = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456782']);

    collectCode($this->mei, 'NEWBIE')->assertStatus(409)->assertJson(['code' => 'promo_code_not_eligible', 'reason' => 'new_members_only']);
    collectCode($siti, 'NEWBIE')->assertCreated();
    collectCode($siti, 'LOYAL')->assertStatus(409)->assertJson(['code' => 'promo_code_not_eligible', 'reason' => 'existing_members_only']);
    collectCode($this->mei, 'LOYAL')->assertCreated();

    // A batch for Instagram, made a day after Siti joined: she is an existing Member to its codes.
    $this->travelTo('2026-10-29T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    CurrentTenant::run(3, fn () => app(VoucherCodes::class)->addBatch($existing, 'instagram', 1, 'IG', 1));
    [, $instagram] = codesOf($existing);
    collectCode($siti, $instagram)->assertCreated();

    // A Voucher whose first day comes after its codes were made: they go live at 00:00 that day, Malaysian time.
    $later = codeVoucher(['name' => 'Later', 'promo_code' => 'NOVNEW', 'promo_who' => PromoWho::New, 'valid_from' => '2026-11-01']);
    $before = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456783', 'created_at' => '2026-10-31T15:59:59Z']);
    $after = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456784', 'created_at' => '2026-10-31T16:00:00Z']);
    $this->travelTo('2026-11-01T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    collectCode($before, 'NOVNEW')->assertStatus(409)->assertJson(['reason' => 'new_members_only']);
    collectCode($after, 'NOVNEW')->assertCreated();
    expect(promoCopies($later))->toHaveCount(1)->and(promoCopies($new))->toHaveCount(1);
});

test('who can use it: a code for some tiers\' Members is refused to the others', function () {
    codeVoucher(['who_can_use' => WhoCanUse::Tiers, 'tier_codes' => ['GOLD']]);

    collectCode($this->mei, 'TEATIME50')->assertStatus(409)->assertJson(['code' => 'promo_code_not_eligible', 'reason' => 'member_not_eligible']);
});

test('who can use it: a code for a Segment\'s Members is collected by those in it now', function () {
    // Its run is made here: none from the warehouse's facts, which another test may have left.
    Bus::fake([EvaluateSegment::class]);
    $user = User::factory()->for($this->tenant)->create();
    $segment = CurrentTenant::run(3, function () use ($user) {
        $segment = app(SaveSegment::class)->create('Lapsing', null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]]), $user);
        SegmentRun::query()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'as_of_date' => '2026-10-26',
            'members' => 2, 'entered' => 2, 'exited' => 0, 'ran_at' => now(),
        ]);
        foreach ([$this->mei, $this->ali] as $member) {
            SegmentMembership::query()->create(['segment_id' => $segment->id, 'member_id' => $member->id, 'entered_on' => '2026-10-26', 'entered_version_id' => $segment->latestVersion->id]);
        }

        return $segment;
    });
    $voucher = codeVoucher(['who_can_use' => WhoCanUse::Segments, 'segment_ids' => [$segment->id]]);
    // Mei left the Segment at its last run.
    CurrentTenant::run(3, fn () => SegmentMembership::query()->where('member_id', $this->mei->id)->update(['exited_on' => '2026-10-27']));

    collectCode($this->mei, 'TEATIME50')->assertStatus(409)->assertJson(['code' => 'promo_code_not_eligible', 'reason' => 'member_not_eligible']);
    collectCode($this->ali, 'TEATIME50')->assertCreated()->assertJsonPath('voucher.voucher_id', $voucher->id);
});

test('an Idempotency-Key retry answers the first collect again and makes one copy; a retried wrong code counts once', function () {
    $voucher = codeVoucher();

    $first = collectCode($this->mei, 'TEATIME50', 'collect-1')->assertCreated();
    collectCode($this->mei, 'TEATIME50', 'collect-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('member_voucher_id', $first->json('member_voucher_id'));
    expect(promoCopies($voucher))->toHaveCount(1);

    collectCode($this->ali, 'WRONG', 'wrong-1')->assertNotFound()->assertJsonPath('attempts_left', 4);
    collectCode($this->ali, 'WRONG', 'wrong-1')->assertNotFound()->assertHeader('Idempotent-Replayed', 'true');
    collectCode($this->ali, 'WRONG')->assertNotFound()->assertJsonPath('attempts_left', 3);
});

test('collects of one Voucher run one at a time: it is locked before its code is read again and its copies counted', function () {
    $voucher = codeVoucher(['promo_kind' => 'unique', 'promo_code' => null, 'promo_count' => 1, 'cap_total' => 5]);
    [$code] = codesOf($voucher);
    $sql = [];
    DB::listen(function (QueryExecuted $query) use (&$sql): void {
        $sql[] = $query->sql;
    });

    collectCode($this->mei, $code)->assertCreated();

    $lock = collect($sql)->search(fn (string $query): bool => str_contains($query, 'from "vouchers"') && str_contains($query, 'for update'));
    $reread = collect($sql)->keys()->filter(fn (int $i): bool => str_contains($sql[$i], 'from "voucher_codes"'))->last();
    $count = collect($sql)->search(fn (string $query): bool => str_contains($query, 'count(*)') && str_contains($query, 'from "member_vouchers"'));
    expect($lock)->toBeInt()->and($reread)->toBeGreaterThan($lock)->and($count)->toBeGreaterThan($lock);
});

test('a unique code taken between the check and the take is refused, and the copy rolled back', function () {
    $voucher = codeVoucher(['promo_kind' => 'unique', 'promo_code' => null, 'promo_count' => 1]);
    [$code] = codesOf($voucher);
    // Ali's copy of another Voucher stands in for a copy another collect gave in the meantime.
    $elsewhere = makeVoucher(['name' => 'Elsewhere']);
    issueVoucher($elsewhere, $this->ali);
    $theirs = copyOf($elsewhere, $this->ali)->id;
    MemberVoucher::created(function (MemberVoucher $copy) use ($voucher, $code, $theirs): void {
        if ($copy->voucher_id === $voucher->id) {
            VoucherCode::query()->where('code', $code)->update(['member_voucher_id' => $theirs, 'collected_at' => now()]);
        }
    });

    collectCode($this->mei, $code)->assertStatus(409)->assertJson(['code' => 'promo_code_used']);

    expect(promoCopies($voucher))->toBe([])
        ->and(CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id)->first_issued_at))->toBeNull();
});

test('the collected copy is held and used as any copy, and the Codes tab counts the use, a new Member\'s', function () {
    $voucher = codeVoucher(['promo_kind' => 'unique', 'promo_code' => null, 'promo_count' => 2, 'promo_prefix' => 'HH']);
    [$code] = codesOf($voucher);
    $copy = collectCode($this->mei, $code)->assertCreated()->json('member_voucher_id');
    $order = (string) Str::uuid();

    $hold = appPost('vouchers/reservations', [
        'member_id' => $this->mei->id, 'voucher_id' => $voucher->id, 'order_id' => $order, 'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190,
    ])->assertCreated()->assertJsonPath('member_voucher_id', $copy)->assertJsonPath('discount', 500)->json('reservation_id');
    deliver(paid($this->mei, 1690, [
        'pos_order_id' => $order, 'channel' => 'app', 'order_type' => 'pickup', 'outlet_id' => 'OUT-12',
        'business_date' => '2026-10-27', 'completed_at' => '2026-10-27T04:30:00Z', 'reservations' => [$hold],
    ]));

    expect(CurrentTenant::run(3, fn () => MemberVoucher::query()->findOrFail($copy)->status->value))->toBe('used');
    appGet("members/{$this->mei->id}/vouchers")->assertJsonCount(0, 'data');

    signInToTenant($this->tenant, ['marketer']);
    $this->get("/vouchers/{$voucher->id}?tab=codes")->assertInertia(fn ($page) => $page
        ->has('codes', 1)
        ->where('codes.0.codes', 2)
        ->where('codes.0.used', 1)
        ->where('codes.0.newMembers', 1)
        ->where('profile.newMembers', 1));

    $batch = CurrentTenant::run(3, fn () => VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->sole());
    $csv = $this->get("/vouchers/{$voucher->id}/codes/{$batch->id}/download")->assertOk()->streamedContent();
    expect($csv)->toContain("{$code},Yes,2026-10-27");
});

test('Edit Terms no longer changes the Promo Code once a code is collected', function () {
    $voucher = codeVoucher(['cap_total' => 1000]);
    collectCode($this->mei, 'TEATIME50')->assertCreated();

    signInToTenant($this->tenant, ['marketer']);
    $this->put("/vouchers/{$voucher->id}", [
        'name' => 'Tea Time', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'validity' => 'fixed',
        'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30', 'cap_total' => 1000,
        'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME99', 'promo_who' => 'new',
    ])->assertSessionHasNoErrors();

    $saved = CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id));
    expect([$saved->promo_code, $saved->promo_who])->toBe(['TEATIME50', PromoWho::Any])->and(codesOf($voucher))->toBe(['TEATIME50']);
});

test('a first collect landing while staff save Edit Terms fixes them: the save keeps the terms and the collected code', function () {
    $voucher = codeVoucher(['promo_kind' => 'unique', 'promo_code' => null, 'promo_count' => 1, 'cap_total' => 1000]);
    [$code] = codesOf($voucher);
    signInToTenant($this->tenant, ['marketer']);
    // Ali collects the code once the save has read the Voucher, not yet issued, and checked the form against it.
    $collected = false;
    Voucher::retrieved(function () use (&$collected, $code): void {
        if (! $collected) {
            $collected = true;
            app(CollectPromoCode::class)->handle($this->ali, $code);
        }
    });

    $this->put("/vouchers/{$voucher->id}", [
        'name' => 'Tea Time Two', 'discount_type' => 'amount', 'amount' => 800, 'min_spend' => 0, 'validity' => 'fixed',
        'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30', 'cap_total' => 1000, 'order_types' => ['dine_in', 'pickup', 'delivery'],
        'distribution' => 'promo_code', 'promo_kind' => 'unique', 'promo_count' => 2, 'promo_who' => 'new',
    ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Voucher saved. A Member got it while you edited, so its terms stay as they were.');

    $saved = CurrentTenant::run(3, fn () => Voucher::query()->findOrFail($voucher->id));
    expect($collected)->toBeTrue()
        ->and([$saved->name, $saved->amount, $saved->promo_count, $saved->promo_who])->toBe(['Tea Time Two', 500, 1, PromoWho::Any])
        ->and(codesOf($voucher))->toBe([$code])
        ->and(CurrentTenant::run(3, fn () => VoucherCode::query()->where('code', $code)->value('member_voucher_id')))->toBe(promoCopies($voucher, $this->ali)[0]->id);
});

test('a code whose first batch Edit Terms made again while it was being collected is unknown, and not a wrong code', function () {
    $voucher = codeVoucher();
    // Staff save a new Promo Code once the collect has found the old one, before it locks the Voucher.
    $remade = false;
    VoucherCode::retrieved(function () use (&$remade, $voucher): void {
        if (! $remade) {
            $remade = true;
            CustomerDatabase::transaction(function () use ($voucher): void {
                $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
                $locked->update(['promo_code' => 'TEATIME99']);
                app(VoucherCodes::class)->remakeFirstBatch($locked, 1);
            });
        }
    });

    collectCode($this->mei, 'TEATIME50')->assertNotFound()->assertJson(['code' => 'promo_code_unknown', 'attempts_left' => 5]);

    expect($remade)->toBeTrue()->and(codesOf($voucher))->toBe(['TEATIME99'])->and(promoCopies($voucher))->toBe([]);
    collectCode($this->mei, 'TEATIME99')->assertCreated();
});

test('the endpoint is the app\'s only, for a Member of the Tenant, with a code', function () {
    codeVoucher();

    consumerPost("members/{$this->mei->id}/voucher-codes", ['code' => 'TEATIME50'])->assertForbidden()->assertJson(['code' => 'vouchers_app_only']);
    collectCode(Member::factory()->make(['id' => (string) Str::uuid()]), 'TEATIME50')->assertNotFound()->assertJson(['code' => 'member_not_found']);
    appPost("members/{$this->mei->id}/voucher-codes", [])->assertStatus(400)->assertJson(['code' => 'invalid_request']);
    appPost("members/{$this->mei->id}/voucher-codes", ['code' => str_repeat('A', 41)])->assertStatus(400)->assertJson(['code' => 'invalid_request']);
});
