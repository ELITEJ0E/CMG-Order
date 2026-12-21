<?php

use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Reservations\Reservation;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Customer\Vouchers\WhoCanUse;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\SegmentMembership;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Direct to Wallet (voucher builder V11, ADR-049; CDP prototype v1.1's "Member offer"): an active Voucher in the Wallet
| of every Member it is for (Who Can Use It), from its first day until its last or until paused, with nothing to claim.
| Holding it on an order makes the Member's copy then; nothing else gives it out.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    enableLoyalty();
    $this->mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    $this->ali = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456780', 'first_name' => 'Ali']);
    // Mei is Gold; Ali has no tier recorded yet, so is on the first, Bronze.
    CurrentTenant::run(3, fn () => MemberPoints::query()->updateOrCreate(['member_id' => $this->mei->id], ['tier' => 'GOLD']));
});

/**
 * An active Direct to Wallet Voucher: RM5 off any bill, for every Member, through 2026 unless said otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function directVoucher(array $attributes = []): Voucher
{
    return makeVoucher(['name' => 'Member offer', 'distribution' => 'wallet', 'status' => VoucherStatus::Active, ...$attributes]);
}

function directWallet(Member $member): TestResponse
{
    return appGet("members/{$member->id}/vouchers", ['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 5000]);
}

function directHold(Member $member, Voucher $voucher, ?string $orderId = null): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => $member->id, 'voucher_id' => $voucher->id, 'order_id' => $orderId ?? (string) Str::uuid(),
        'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 5000,
    ]);
}

/**
 * The app's order held with the reservation, reported completed by Genie POS (D10) now.
 */
function directCompleted(Member $member, TestResponse $hold): void
{
    deliver(paid($member, 4500, [
        'pos_order_id' => $hold->json('order_id'), 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$hold->json('reservation_id')],
        'business_date' => now('Asia/Kuala_Lumpur')->toDateString(), 'completed_at' => now()->toIso8601ZuluString(),
    ]));
}

/**
 * @return list<MemberVoucher> the Voucher's copies, oldest first
 */
function directCopies(Voucher $voucher): array
{
    return CurrentTenant::run(3, fn (): array => MemberVoucher::query()->where('voucher_id', $voucher->id)->orderBy('issued_at')->orderBy('id')->get()->all());
}

/**
 * A Voucher as staff save it in the builder.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function directSaved(array $overrides = []): array
{
    return ['name' => 'Member offer', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'valid_from' => '2026-11-01', 'validity' => 'until_paused', 'distribution' => 'wallet', 'order_types' => ['dine_in', 'pickup', 'delivery'], ...$overrides];
}

test('it is in the Wallet of each Member it is for, with no copy, and not of the others', function () {
    $everyone = directVoucher();
    $gold = directVoucher(['name' => 'Gold offer', 'who_can_use' => WhoCanUse::Tiers, 'tier_codes' => ['GOLD']]);
    // A draft, a catalogue Voucher no one holds and one whose first day is to come are in no Wallet.
    directVoucher(['name' => 'Draft', 'status' => VoucherStatus::Draft]);
    makeVoucher(['name' => 'Catalogue']);
    directVoucher(['name' => 'Later', 'valid_from' => '2026-11-01']);

    directWallet($this->mei)->assertOk()
        ->assertJsonPath('data.*.voucher_id', [$gold->id, $everyone->id])
        ->assertJsonPath('data.0.copies', 0)
        ->assertJsonPath('data.0.direct', true)
        ->assertJsonPath('data.0.applicable', true)
        ->assertJsonPath('data.0.discount', 500);
    directWallet($this->ali)->assertJsonPath('data.*.voucher_id', [$everyone->id]);
    directHold($this->ali, $gold)->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'member_not_eligible']);
    expect(directCopies($gold))->toBe([]);
});

test('the first hold makes the Member\'s copy under its one running issue; a release keeps it for the next, and the order that uses it leaves room for another', function () {
    $voucher = directVoucher();

    $first = directHold($this->mei, $voucher)->assertCreated()->assertJson(['discount' => 500]);
    [$copy] = directCopies($voucher);
    $issue = CurrentTenant::run(3, fn () => OfferIssue::query()->where('voucher_id', $voucher->id)->sole());

    expect($first->json('member_voucher_id'))->toBe($copy->id)
        ->and([$issue->issue_key, $issue->source, $issue->members, $issue->issued])->toBe(["wallet:{$voucher->id}", 'wallet', 1, 1])
        ->and($copy->offer_issue_id)->toBe($issue->id)
        ->and([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe(['2026-01-01', '2026-12-31'])
        ->and(CurrentTenant::run(3, fn () => $voucher->fresh()->first_issued_at?->toIso8601ZuluString()))->toBe('2026-10-27T04:00:00Z');
    directWallet($this->mei)->assertJsonPath('data.0.copies', 1)->assertJsonPath('data.0.holds.0.reservation_id', $first->json('reservation_id'));

    // Let go, the copy is free: the next order holds it.
    appDelete("vouchers/reservations/{$first->json('reservation_id')}")->assertOk();
    $again = directHold($this->mei, $voucher)->assertCreated()->assertJson(['member_voucher_id' => $copy->id]);
    // Held once per order.
    directHold($this->mei, $voucher, $again->json('order_id'))->assertCreated()->assertJson(['member_voucher_id' => $copy->id]);
    expect(directCopies($voucher))->toHaveCount(1);

    directCompleted($this->mei, $again);
    expect(copyOf($voucher, $this->mei)->status)->toBe(MemberVoucherStatus::Used);

    $next = directHold($this->mei, $voucher)->assertCreated();
    expect(directCopies($voucher))->toHaveCount(2)
        ->and($next->json('member_voucher_id'))->toBe(directCopies($voucher)[1]->id)
        ->and(CurrentTenant::run(3, fn () => OfferIssue::query()->where('voucher_id', $voucher->id)->sole()->issued))->toBe(2);
});

test('a copy held on another order stays there: a second order gets a copy of its own', function () {
    $voucher = directVoucher();

    $one = directHold($this->mei, $voucher)->assertCreated();
    $two = directHold($this->mei, $voucher)->assertCreated();

    expect($two->json('member_voucher_id'))->not->toBe($one->json('member_voucher_id'))
        ->and(directCopies($voucher))->toHaveCount(2);
    // One Member reached, given two copies.
    $issue = CurrentTenant::run(3, fn () => OfferIssue::query()->where('voucher_id', $voucher->id)->sole());
    expect([$issue->members, $issue->issued])->toBe([1, 2]);
});

test('with a limit of uses per Member, a second cart takes the copy held on the first, as for any Voucher', function () {
    $voucher = directVoucher(['uses_per_member' => 1, 'uses_period' => 'day']);

    $one = directHold($this->mei, $voucher)->assertCreated();
    $two = directHold($this->mei, $voucher)->assertCreated();

    expect($two->json('member_voucher_id'))->toBe($one->json('member_voucher_id'))
        ->and(directCopies($voucher))->toHaveCount(1)
        ->and(CurrentTenant::run(3, fn () => Reservation::query()->findOrFail($one->json('reservation_id'))->status->value))->toBe('released');
});

test('before its first day it is in no Wallet, and a hold is refused with no copy made', function () {
    $voucher = directVoucher(['valid_from' => '2026-11-01']);

    directWallet($this->mei)->assertJsonCount(0, 'data');
    directHold($this->mei, $voucher)->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'not_yet_valid']);
    expect(directCopies($voucher))->toBe([]);
});

test('one for a Segment is in the Wallets of the Members in it now, and leaves a Member who left it', function () {
    $user = User::factory()->for($this->tenant)->create();
    $segment = CurrentTenant::run(3, function () use ($user) {
        $segment = app(SaveSegment::class)->create('Lapsing', null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]]), $user);
        SegmentRun::query()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'as_of_date' => '2026-10-26',
            'members' => 1, 'entered' => 1, 'exited' => 0, 'ran_at' => now(),
        ]);
        SegmentMembership::query()->create(['segment_id' => $segment->id, 'member_id' => $this->ali->id, 'entered_on' => '2026-10-26', 'entered_version_id' => $segment->latestVersion->id]);

        return $segment;
    });
    $voucher = directVoucher(['who_can_use' => WhoCanUse::Segments, 'segment_ids' => [$segment->id]]);

    directWallet($this->ali)->assertJsonPath('data.*.voucher_id', [$voucher->id]);
    directWallet($this->mei)->assertJsonCount(0, 'data');
    directHold($this->mei, $voucher)->assertStatus(422)->assertJson(['reason' => 'member_not_eligible']);
    directHold($this->ali, $voucher)->assertCreated();

    // Ali left the Segment at its next run: out of his Wallet, though he holds a copy.
    CurrentTenant::run(3, fn () => SegmentMembership::query()->where('member_id', $this->ali->id)->update(['exited_on' => '2026-10-27']));
    directWallet($this->ali)->assertJsonPath('data.0.applicable', false)->assertJsonPath('data.0.not_applicable_reason', 'member_not_eligible');
    directHold($this->ali, $voucher)->assertStatus(422)->assertJson(['reason' => 'member_not_eligible']);
});

test('its uses per Member hold for a direct Voucher: once a day is used up for the day; once in total leaves the Wallet', function () {
    $daily = directVoucher(['name' => 'Daily', 'uses_per_member' => 1, 'uses_period' => 'day']);
    $once = directVoucher(['name' => 'Once', 'uses_per_member' => 1, 'uses_period' => 'total']);

    directCompleted($this->mei, directHold($this->mei, $daily)->assertCreated());
    directCompleted($this->mei, directHold($this->mei, $once)->assertCreated());

    directWallet($this->mei)->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.voucher_id', $daily->id)
        ->assertJsonPath('data.0.not_applicable_reason', 'use_limit_reached');
    directHold($this->mei, $daily)->assertStatus(409)->assertJson(['code' => 'voucher_use_limit_reached']);
    directHold($this->mei, $once)->assertStatus(409)->assertJson(['code' => 'voucher_use_limit_reached']);

    // The next day.
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    directWallet($this->mei)->assertJsonPath('data.*.voucher_id', [$daily->id])->assertJsonPath('data.0.applicable', true);
    directHold($this->mei, $daily)->assertCreated();
});

test('at its total cap no copy is made: a Member without one is refused, and it leaves their Wallet', function () {
    $voucher = directVoucher(['cap_total' => 1]);

    $held = directHold($this->mei, $voucher)->assertCreated();
    directHold($this->ali, $voucher)->assertStatus(409)->assertJson(['code' => 'voucher_sold_out']);

    directWallet($this->ali)->assertJsonCount(0, 'data');
    // Mei's copy is still hers.
    directWallet($this->mei)->assertJsonPath('data.0.copies', 1);
    directHold($this->mei, $voucher, $held->json('order_id'))->assertCreated();
});

test('at its total cap a Member\'s second cart takes their copy from the first, which lets it go', function () {
    $voucher = directVoucher(['cap_total' => 1]);

    $one = directHold($this->mei, $voucher)->assertCreated();
    $two = directHold($this->mei, $voucher)->assertCreated();

    expect($two->json('member_voucher_id'))->toBe($one->json('member_voucher_id'))
        ->and(directCopies($voucher))->toHaveCount(1)
        ->and(CurrentTenant::run(3, fn () => Reservation::query()->findOrFail($one->json('reservation_id'))->status->value))->toBe('released');
});

test('paused, it is out of Wallets and cannot be held, but a hold made before still completes; ended, it is refused', function () {
    $voucher = directVoucher();
    $held = directHold($this->mei, $voucher)->assertCreated();
    CurrentTenant::run(3, fn () => $voucher->forceFill(['status' => VoucherStatus::Paused])->save());

    directWallet($this->mei)->assertJsonCount(0, 'data');
    directWallet($this->ali)->assertJsonCount(0, 'data');
    directHold($this->ali, $voucher)->assertStatus(409)->assertJson(['code' => 'voucher_paused']);
    directHold($this->mei, $voucher)->assertStatus(409)->assertJson(['code' => 'voucher_paused']);
    // Staff see Mei's copy as hers still, paused, not expired: it is back once resumed.
    signInToTenant($this->tenant, ['support']);
    $this->get("/members/{$this->mei->id}")->assertInertia(fn ($page) => $page->where('wallet.latest.0.status', 'paused')->where('wallet.latest.0.source', 'wallet'));

    directCompleted($this->mei, $held);
    expect(copyOf($voucher, $this->mei)->status)->toBe(MemberVoucherStatus::Used);

    // Resumed, it is back.
    CurrentTenant::run(3, fn () => $voucher->forceFill(['status' => VoucherStatus::Active])->save());
    directWallet($this->ali)->assertJsonPath('data.*.voucher_id', [$voucher->id]);

    CurrentTenant::run(3, fn () => $voucher->forceFill(['status' => VoucherStatus::Ended, 'ended_at' => now()])->save());
    directWallet($this->ali)->assertJsonCount(0, 'data');
    directHold($this->ali, $voucher)->assertStatus(409)->assertJson(['code' => 'voucher_ended']);
});

test('one that lasts until paused has no last day: it is listed and held, and its copy never expires', function () {
    $voucher = directVoucher(['validity' => 'until_paused', 'valid_until' => null]);

    directWallet($this->mei)->assertJsonPath('data.0.valid_until', null)->assertJsonPath('data.0.applicable', true);
    directHold($this->mei, $voucher)->assertCreated();
    expect(copyOf($voucher, $this->mei)->expires_on)->toBeNull();

    // Months on: the app's Keycloak keys are fetched again.
    $this->travelTo('2027-06-01T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    directWallet($this->mei)->assertJsonPath('data.0.voucher_id', $voucher->id)->assertJsonPath('data.0.applicable', true);
});

test('nothing else gives it out: an issue, a referral\'s or a tier\'s copy and a Reward are refused, and the pickers leave it out', function () {
    $voucher = directVoucher();
    $wallets = fn (): VoucherWallets => app(VoucherWallets::class);

    expect(fn () => issueVoucher($voucher, $this->mei))->toThrow(CannotIssueVoucher::class)
        ->and(fn () => CurrentTenant::run(3, fn () => $wallets()->addCopy($voucher, $this->mei->id, IssueSource::referral('referrer', $voucher->id))))->toThrow(CannotIssueVoucher::class)
        ->and(CurrentTenant::run(3, fn () => collect($wallets()->issuable())->pluck('id')->all()))->not->toContain($voucher->id)
        // A Campaign or an Automation is told why (Offers::check).
        ->and(CurrentTenant::run(3, fn () => $wallets()->problem($voucher->id)))->toBe('That Voucher goes straight to Wallets: nothing gives it out.')
        ->and(CurrentTenant::run(3, fn () => $voucher->isIssuable()))->toBeFalse();

    signInToTenant($this->tenant, ['marketer']);
    $this->post('/rewards', ['voucher_id' => $voucher->id, 'points' => 150, 'active' => true])->assertSessionHasErrors('voucher_id');
});

test('the builder saves it until paused or on fixed dates, with no copies per Member, and a draft something gives cannot become one', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', directSaved())->assertSessionHasNoErrors();
    $made = CurrentTenant::run(3, fn () => Voucher::query()->where('name', 'Member offer')->sole());
    expect([$made->distribution->value, $made->validity->value, $made->valid_until, $made->status])->toBe(['wallet', 'until_paused', null, VoucherStatus::Active]);
    $this->post('/vouchers', directSaved(['name' => 'November', 'validity' => 'fixed', 'valid_until' => '2026-11-30']))->assertSessionHasNoErrors();

    $this->post('/vouchers', directSaved(['validity' => 'days', 'validity_days' => 30]))->assertSessionHasErrors(['validity' => 'Direct to Wallet lasts until paused or between fixed dates.']);
    $this->post('/vouchers', directSaved(['distribution' => 'catalogue']))->assertSessionHasErrors('validity');
    $this->post('/vouchers', directSaved(['cap_per_member' => 2]))->assertSessionHasErrors('cap_per_member');

    // A Reward names this draft: it stays given out.
    $draft = makeVoucher(['name' => 'Draft', 'status' => VoucherStatus::Draft]);
    CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $draft->id, 'name' => 'Treat', 'points' => 1, 'active' => false, 'created_by' => 1]));
    $this->put("/vouchers/{$draft->id}", directSaved(['name' => 'Draft']))
        ->assertSessionHasErrors(['distribution' => 'A campaign, automation or reward gives this voucher out, so it cannot go Direct to Wallet.']);

    // A created Voucher keeps how Members get it.
    $catalogue = makeVoucher(['name' => 'Catalogue', 'valid_from' => '2026-11-01']);
    $this->put("/vouchers/{$catalogue->id}", directSaved(['name' => 'Catalogue', 'validity' => 'fixed', 'valid_until' => '2026-11-30']))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => $catalogue->fresh()->distribution->value))->toBe('catalogue');
});

test('its terms are fixed once it is in Wallets, whether or not a copy was made; a Scheduled one still changes', function () {
    signInToTenant($this->tenant, ['marketer']);
    $started = directVoucher(['name' => 'Started', 'validity' => 'until_paused', 'valid_from' => '2026-10-01', 'valid_until' => null]);
    $scheduled = directVoucher(['name' => 'Scheduled', 'validity' => 'until_paused', 'valid_from' => '2026-11-01', 'valid_until' => null]);

    $this->get("/vouchers/{$started->id}/edit")->assertInertia(fn ($page) => $page->where('voucher.termsFixed', true));
    $this->get("/vouchers/{$scheduled->id}/edit")->assertInertia(fn ($page) => $page->where('voucher.termsFixed', false));

    $this->put("/vouchers/{$started->id}", directSaved(['name' => 'Started', 'amount' => 900, 'valid_from' => '2026-10-01', 'cap_total' => 50]))->assertSessionHasNoErrors();
    $this->put("/vouchers/{$scheduled->id}", directSaved(['name' => 'Scheduled', 'amount' => 900]))->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => [$started->fresh()->amount, $started->fresh()->cap_total]))->toBe([500, 50])
        ->and(CurrentTenant::run(3, fn () => $scheduled->fresh()->amount))->toBe(900);
});

test('a banner may open it: the app gets the banner while it is in Wallets, and the editor lists it with no problem', function () {
    $voucher = directVoucher(['name' => 'Member offer', 'valid_from' => '2026-11-01']);
    makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App], 'message' => 'For members', 'button' => ContentButton::Voucher, 'voucherId' => $voucher->id]);

    // Not in Wallets before its first day.
    appGet('content')->assertJsonPath('data.banners', []);

    $this->travelTo('2026-11-01T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    appGet('content')->assertJsonPath('data.banners.0.voucher', ['id' => $voucher->id, 'name' => 'Member offer']);

    signInToTenant($this->tenant, ['marketer']);
    $this->get('/content/create?type=banner')->assertInertia(fn ($page) => $page->where('vouchers', [['id' => $voucher->id, 'name' => 'Member offer', 'problem' => null]]));
    $this->get('/content')->assertInertia(fn ($page) => $page->where('items.0.voucher', ['id' => $voucher->id, 'name' => 'Member offer', 'problem' => null]));

    // Paused, it is out of Wallets.
    CurrentTenant::run(3, fn () => $voucher->forceFill(['status' => VoucherStatus::Paused])->save());
    appGet('content')->assertJsonPath('data.banners', []);
});

test('another use of a stackable line-level one makes another copy under its total cap, then is sold out', function () {
    $voucher = directVoucher(['name' => 'Milo B1F1', 'kind' => 'buy_1_free_1', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['MILO'], 'stackable' => true, 'cap_total' => 2]);
    $order = (string) Str::uuid();
    $hold = fn (bool $another): TestResponse => appPost('vouchers/reservations', [
        'member_id' => $this->mei->id, 'voucher_id' => $voucher->id, 'order_id' => $order, 'outlet_id' => 'OUT-12', 'order_type' => 'pickup',
        'amount_due' => 7200, 'lines' => [['line_id' => 'L1', 'item_id' => 'MILO', 'qty' => 6, 'unit_price' => 1200, 'net' => 7200]], 'another_use' => $another,
    ]);

    $one = $hold(false)->assertCreated()->assertJson(['discount' => 1200]);
    $two = $hold(true)->assertCreated()->assertJson(['discount' => 1200]);
    expect($two->json('member_voucher_id'))->not->toBe($one->json('member_voucher_id'))
        ->and(directCopies($voucher))->toHaveCount(2);

    // The cap is reached and both copies are held here: a third use is sold out, and makes no copy.
    $hold(true)->assertStatus(409)->assertJson(['code' => 'voucher_sold_out']);
    expect(directCopies($voucher))->toHaveCount(2);
    // Held again without another use, it is held once, on a copy it has.
    $hold(false)->assertCreated();
    expect(directCopies($voucher))->toHaveCount(2);
});
