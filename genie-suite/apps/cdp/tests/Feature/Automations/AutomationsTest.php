<?php

use App\Automations\Automation;
use App\Automations\AutomationFiring;
use App\Automations\AutomationRun;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Automations\CheckRhythms;
use App\Broadcasting\Broadcast;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\MemberTiers;
use App\Customer\Loyalty\PointLot;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Members\SelfService;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Moments\MemberMoment;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\RecordMoments;
use App\Customer\Moments\Rhythms;
use App\Customer\Offers\OfferIssue;
use App\Customer\Orders\PosOrder;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\PushDevices;
use App\Customer\Vouchers\MemberVoucher;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Tests\Support\WarehouseMarts;

/*
| Automations (CDP prototype v1.1, K8a; slice 10, C6, D12, D14): an offer and/or a message to each Member a trigger
| names, when its timing falls due, as often as the trigger's once rule allows.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours (9pm to 9am).
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

function texted(): Member
{
    return Member::factory()->for(test()->tenant)->withConsent(['sms' => true])->create();
}

/**
 * An order of the Member's today, collecting RM `$ringgit`: as many qualifying points.
 */
function spends(Member $member, int $ringgit, string $orderId): void
{
    deliver(paid($member, $ringgit * 100, ['pos_order_id' => $orderId, 'completed_at' => now()->toIso8601String(), 'business_date' => now()->setTimezone('Asia/Kuala_Lumpur')->toDateString()]));
}

/**
 * @return list<string> the phones the fake gateway sent to, oldest first
 */
function phonesSent(): array
{
    return array_reverse(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all());
}

/**
 * @return list<array{0: string, 1: string|null, 2: string|null}> each firing's Member, occasion and why it was skipped
 */
function firings(): array
{
    return CurrentTenant::run(3, fn () => AutomationFiring::query()->orderBy('id')->get()
        ->map(fn (AutomationFiring $firing): array => [$firing->member_id, $firing->occasion, $firing->skipped?->value])->all());
}

/**
 * @return array<string, int> the last run's counts
 */
function lastRun(): array
{
    return CurrentTenant::run(3, fn () => AutomationRun::query()->latest('id')->firstOrFail()->only(['moments', 'members', 'stale', 'capped', 'changed', 'other_outlet']));
}

test('Welcome right away gives the Voucher first, then the SMS, and fires once per Moment', function () {
    $voucher = makeVoucher(['name' => 'Welcome RM5']);
    $welcome = automation('welcome', ['voucher_id' => $voucher->id, ...smsMessage('Welcome to {brand}!')]);

    $member = signUpAtTill('+60123456789');
    runAutomations();
    runAutomations();

    CurrentTenant::run(3, function () use ($welcome, $member, $voucher) {
        $run = AutomationRun::query()->sole();
        expect([$run->moments, $run->members, $run->stale, $run->capped, $run->voucher_id, $run->failure])->toBe([1, 1, 0, 0, $voucher->id, null])
            ->and($run->message['text'])->toBe('RM0 Hungry House: Welcome to Hungry House!')
            ->and($run->delivered_at)->not->toBeNull()
            ->and(AutomationFiring::query()->pluck('member_id')->all())->toBe([$member->id])
            ->and(OfferIssue::query()->sole()->only(['source', 'source_name', 'issue_key']))->toBe(['source' => 'automation', 'source_name' => 'Welcome', 'issue_key' => "automation-run:{$run->id}"])
            ->and(MemberVoucher::query()->pluck('member_id')->all())->toBe([$member->id])
            ->and(Broadcast::query()->sole()->only(['automation_run_id', 'campaign_id', 'segment_id', 'scheduled_by', 'text', 'offer_issue_id']))
            ->toBe(['automation_run_id' => $run->id, 'campaign_id' => null, 'segment_id' => null, 'scheduled_by' => null, 'text' => 'RM0 Hungry House: Welcome to Hungry House!', 'offer_issue_id' => $run->offer_issue_id])
            ->and($welcome->fresh()->first_fired_at)->not->toBeNull();
    });
    expect(phonesSent())->toBe(['60123456789']);

    $this->get('/automations')->assertInertia(fn ($page) => $page->component('Automations/Index')
        ->where('automations.0.timing', 'right_away')
        ->where('automations.0.channels', ['sms'])
        ->where('automations.0.voucher', 'Welcome RM5'));
    $this->get("/automations/{$welcome->id}")->assertInertia(fn ($page) => $page->component('Automations/Show')
        ->where('plan.sms_body', 'Welcome to {brand}!')
        ->where('recent.0.members', 1)
        ->where('recent.0.counts.sent', 1));
    // Slice 9's link to its Broadcast leads to the Automation (slice 10b, D13).
    $this->get('/broadcasts/'.CurrentTenant::run(3, fn () => Broadcast::query()->sole()->id))->assertRedirect("/automations/{$welcome->id}");

    // A firing never changes.
    expect(fn () => CurrentTenant::run(3, fn () => AutomationFiring::query()->update(['member_id' => $member->id])))->toThrow(QueryException::class);
});

test('its message goes out on the first of its channels in the Tenant\'s channel order that reaches each Member (ADR-046)', function () {
    channelOrder(MessageChannel::COST);
    automation('welcome', [
        ...smsMessage('{brand}: welcome! Show this SMS for a free drink.'), 'channels' => ['sms', 'push'],
        'push_title' => 'Welcome to {brand}', 'push_body' => 'A free drink is waiting.',
    ]);
    $withApp = signUpAtTill('012-345 6789');
    CurrentTenant::run(3, function () use ($withApp) {
        (new MemberConsent)->forceFill(['member_id' => $withApp->id, 'channel' => Channel::Push, 'granted' => true, 'source' => ConsentSource::App, 'recorded_at' => now()])->save();
        app(PushDevices::class)->register($withApp, 'pixel', DevicePlatform::Android, DeviceProvider::Fcm, 'token-pixel', null);
    });
    $withoutApp = signUpAtTill('019-876 5432', 'ORD-2');
    runAutomations();

    // Push first: the one with the app gets the push, the other the SMS.
    expect(collect(app(FakePushGateway::class)->all())->map(fn (array $push): array => [$push['token'], $push['title']])->all())->toBe([['token-pixel', 'Welcome to Hungry House']])
        ->and(phonesSent())->toBe([$withoutApp->phone]);

    // Reach first: SMS before push, so a Member with both gets the SMS.
    channelOrder(MessageChannel::REACH);
    $both = signUpAtTill('017-222 3333', 'ORD-3');
    CurrentTenant::run(3, function () use ($both) {
        (new MemberConsent)->forceFill(['member_id' => $both->id, 'channel' => Channel::Push, 'granted' => true, 'source' => ConsentSource::App, 'recorded_at' => now()])->save();
        app(PushDevices::class)->register($both, 'iphone', DevicePlatform::Ios, DeviceProvider::Fcm, 'token-iphone', null);
    });
    runAutomations();

    expect(phonesSent())->toBe([$withoutApp->phone, $both->phone])
        ->and(app(FakePushGateway::class)->all())->toHaveCount(1);
});

test('a message that cannot be sent is recorded on the run before any Broadcast is', function () {
    automation('welcome', ['channels' => ['whatsapp']]);

    signUpAtTill('+60123456789');
    runAutomations();

    expect(CurrentTenant::run(3, fn () => AutomationRun::query()->sole()->failure))->toBe('Choose a WhatsApp template Meta has approved.')
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->count()))->toBe(0);
});

test('it acts only on what falls due after it is switched on; what falls due while it is off is never sent', function () {
    signUpAtTill('+60120000001', 'ORD-1');
    $this->travel(1)->minute();
    $welcome = automation('welcome', smsMessage('Welcome to {brand}!'));
    runAutomations();

    expect(phonesSent())->toBe([]);

    $this->post("/automations/{$welcome->id}/pause")->assertSessionHas('toast.message', 'Welcome is off. Queued messages were cancelled.');
    signUpAtTill('+60120000002', 'ORD-2');
    runAutomations();
    $this->travel(1)->minute();
    $this->post("/automations/{$welcome->id}/resume")->assertSessionHas('toast.message', 'Welcome turned on. Eligible members will receive it on their next trigger.');
    runAutomations();

    expect(phonesSent())->toBe([]);

    signUpAtTill('+60120000003', 'ORD-3');
    runAutomations();

    expect(phonesSent())->toBe(['60120000003']);
});

test('days after the Moment: at the time it happened, or at the Send At time on that day', function () {
    automation('welcome', ['timing' => 'days_after', 'timing_value' => 3, ...smsMessage('Welcome to {brand}!')]);
    automation('first_order', ['timing' => 'days_after', 'timing_value' => 1, 'send_at' => '11:30', ...smsMessage('Come back to {brand}!')]);
    $member = signUpAtTill('+60123456789');
    runAutomations();

    // The first order's day after, at 11:30 in Malaysia.
    $this->travelTo('2026-10-30T03:29:00Z');
    runAutomations();
    expect(firings())->toBe([]);

    $this->travelTo('2026-10-30T03:30:00Z');
    runAutomations();
    expect(firings())->toBe([[$member->id, null, null]]);

    // Joined at 10:00 on the 29th: 3 days on, at 10:00.
    $this->travelTo('2026-11-01T01:59:00Z');
    runAutomations();
    expect(firings())->toHaveCount(1);

    $this->travelTo('2026-11-01T02:00:00Z');
    runAutomations();
    expect(firings())->toHaveCount(2)
        ->and(phonesSent())->toBe([$member->phone, $member->phone]);
});

test('days before the birthday at the Send At time, or on the 1st of the birthday month when quiet hours end', function () {
    $birthday = automation('birthday', ['timing' => 'days_before', 'timing_value' => 7, 'send_at' => '10:30', 'active_since' => '2026-10-20T00:00:00Z', ...smsMessage('Happy birthday from {brand}!')]);
    $soon = texted();
    $later = texted();
    CurrentTenant::run(3, function () use ($soon, $later) {
        $soon->forceFill(['birthday' => '1990-11-05'])->save();
        $later->forceFill(['birthday' => '1991-11-20'])->save();
    });
    $this->artisan(RecordMoments::class)->assertSuccessful();

    runAutomations();
    expect(firings())->toBe([]);

    $this->travelTo('2026-10-29T02:30:00Z');
    runAutomations();
    expect(firings())->toBe([[$soon->id, '2026', null]])
        ->and(phonesSent())->toBe([$soon->phone]);

    // On the 1st of their birthday month instead: 09:00, when the quiet hours end. A Moment is looked at once, so the
    // birthday reached already is not looked at again.
    CurrentTenant::run(3, fn () => $birthday->forceFill(['timing' => AutomationTiming::MonthStart, 'timing_value' => null, 'send_at' => null])->save());
    $this->travelTo('2026-11-01T00:59:00Z');
    runAutomations();
    expect(firings())->toHaveCount(1);

    $this->travelTo('2026-11-01T01:00:00Z');
    runAutomations();
    expect(firings())->toBe([[$soon->id, '2026', null], [$later->id, '2026', null]])
        ->and(phonesSent())->toBe([$soon->phone, $later->phone]);
});

test('a month-end Voucher from a birthday Automation lasts to the end of the birthday month, even when given days before (B2)', function () {
    $voucher = makeVoucher(['name' => 'Birthday RM5', 'validity' => 'month_end']);
    automation('birthday', ['timing' => 'days_before', 'timing_value' => 7, 'send_at' => '10:30', 'active_since' => '2026-10-20T00:00:00Z', 'voucher_id' => $voucher->id, ...smsMessage('Happy birthday from {brand}!')]);
    $november = texted();
    CurrentTenant::run(3, fn () => $november->forceFill(['birthday' => '1990-11-05'])->save());
    $this->artisan(RecordMoments::class)->assertSuccessful();

    // 7 days before 5 Nov is 29 Oct: the copy lasts to the end of November, not October.
    $this->travelTo('2026-10-29T02:30:00Z');
    runAutomations();

    CurrentTenant::run(3, function () use ($november) {
        $copy = MemberVoucher::query()->where('member_id', $november->id)->sole();
        expect($copy->valid_from->toDateString())->toBe('2026-10-29')
            ->and($copy->expires_on->toDateString())->toBe('2026-11-30');
    });
});

test('a month-end Voucher from a birthday Automation on the day lasts to the end of that month (B2)', function () {
    $voucher = makeVoucher(['name' => 'Birthday RM5', 'validity' => 'month_end']);
    automation('birthday', ['timing' => 'on_the_day', 'active_since' => '2026-10-20T00:00:00Z', 'voucher_id' => $voucher->id, ...smsMessage('Happy birthday from {brand}!')]);
    $member = texted();
    CurrentTenant::run(3, fn () => $member->forceFill(['birthday' => '1990-10-29'])->save());
    $this->artisan(RecordMoments::class)->assertSuccessful();

    $this->travelTo('2026-10-29T02:30:00Z');
    runAutomations();

    CurrentTenant::run(3, function () use ($member) {
        $copy = MemberVoucher::query()->where('member_id', $member->id)->sole();
        expect($copy->valid_from->toDateString())->toBe('2026-10-29')
            ->and($copy->expires_on->toDateString())->toBe('2026-10-31');
    });
});

test('one birthday run gives each Member the end of their own birthday month, across the year end (B2)', function () {
    $this->travelTo('2026-12-20T02:00:00Z');
    $voucher = makeVoucher(['name' => 'Birthday RM5', 'validity' => 'month_end', 'valid_until' => '2027-12-31']);
    automation('birthday', ['timing' => 'days_before', 'timing_value' => 1, 'send_at' => '10:30', 'active_since' => '2026-12-20T00:00:00Z', 'voucher_id' => $voucher->id, ...smsMessage('Happy birthday from {brand}!')]);
    $december = texted();
    $january = texted();
    CurrentTenant::run(3, function () use ($december, $january) {
        $december->forceFill(['birthday' => '1990-12-31'])->save();
        $january->forceFill(['birthday' => '1991-01-01'])->save();
    });
    $this->artisan(RecordMoments::class)->assertSuccessful();

    // Both have fallen due by 31 Dec, 10:30: one run, each copy to the end of its Member's birthday month.
    $this->travelTo('2026-12-31T02:30:00Z');
    runAutomations();

    CurrentTenant::run(3, function () use ($december, $january) {
        $copies = MemberVoucher::query()->get()->mapWithKeys(fn (MemberVoucher $copy) => [$copy->member_id => [$copy->valid_from->toDateString(), $copy->expires_on->toDateString()]]);

        expect(AutomationRun::query()->count())->toBe(1)
            ->and($copies->all())->toEqual([$december->id => ['2026-12-31', '2026-12-31'], $january->id => ['2026-12-31', '2027-01-31']]);
    });
});

test('a month-end Voucher from any other Automation lasts to the end of the month issued (B2)', function () {
    $voucher = makeVoucher(['name' => 'Welcome RM5', 'validity' => 'month_end']);
    automation('welcome', ['voucher_id' => $voucher->id, ...smsMessage('Welcome to {brand}!')]);

    $member = signUpAtTill('+60123456789');
    runAutomations();

    CurrentTenant::run(3, function () use ($member) {
        $copy = MemberVoucher::query()->where('member_id', $member->id)->sole();
        expect([$copy->valid_from->toDateString(), $copy->expires_on->toDateString()])->toBe(['2026-10-29', '2026-10-31']);
    });
});

test('Moments due more than 2 days ago are skipped as stale, and those that no longer hold as changed', function () {
    automation('birthday', ['timing' => 'on_the_day', 'active_since' => '2026-10-20T00:00:00Z', ...smsMessage('Happy birthday from {brand}!')]);
    $today = texted();
    $late = texted();
    $moved = texted();
    CurrentTenant::run(3, function () use ($today, $late, $moved) {
        $today->forceFill(['birthday' => '1990-10-29'])->save();
        $late->forceFill(['birthday' => '1990-10-26'])->save();
        $moved->forceFill(['birthday' => '1990-10-29'])->save();
    });

    // A worker stopped for days: the 26th's birthday is sent too late to send. One birthday moved since it was written.
    $this->artisan(RecordMoments::class, ['--date' => '2026-10-26'])->assertSuccessful();
    CurrentTenant::run(3, fn () => $moved->forceFill(['birthday' => '1990-12-01'])->save());
    runAutomations();

    expect(lastRun())->toBe(['moments' => 3, 'members' => 1, 'stale' => 1, 'capped' => 0, 'changed' => 1, 'other_outlet' => 0])
        ->and(phonesSent())->toBe([$today->phone]);
    runAutomations();
    expect(firings())->toHaveCount(3);

    // Their birthday is corrected to tomorrow: a second birthday this year, so not sent again.
    CurrentTenant::run(3, fn () => $today->forceFill(['birthday' => '1990-10-30'])->save());
    $this->travelTo('2026-10-30T02:00:00Z');
    $this->artisan(RecordMoments::class)->assertSuccessful();
    runAutomations();

    expect(lastRun())->toMatchArray(['members' => 0, 'capped' => 1])
        ->and(phonesSent())->toHaveCount(1);
});

test('points expiring days before they expire, unless they were spent first', function () {
    enableLoyalty();
    automation('points_expiring', ['timing' => 'days_before', 'timing_value' => 3, 'active_since' => '2026-10-28T00:00:00Z', ...smsMessage('Your {brand} points expire soon.')]);
    $keeps = texted();
    $spent = texted();
    pointsExpiringOn($keeps, 100, '2026-11-01');
    pointsExpiringOn($keeps, 50, '2026-11-01');
    pointsExpiringOn($keeps, 50, '2026-11-15');
    pointsExpiringOn($spent, 100, '2026-11-01');
    $this->artisan(RecordMoments::class)->assertSuccessful();
    CurrentTenant::run(3, fn () => PointLot::query()->where('member_id', $spent->id)->update(['remaining' => 0]));

    runAutomations();

    expect(firings())->toBe([[$keeps->id, null, null], [$spent->id, null, 'changed']])
        ->and(phonesSent())->toBe([$keeps->phone]);

    // The next batch, a fortnight on, is its own.
    $this->travelTo('2026-11-12T02:00:00Z');
    $this->artisan(RecordMoments::class)->assertSuccessful();
    runAutomations();

    expect(phonesSent())->toBe([$keeps->phone, $keeps->phone]);
});

test('reached a new tier: right away, once per tier reached, by an order or by staff', function () {
    enableLoyalty();
    automation('tier_up', smsMessage('Welcome to your new {brand} tier!'));
    $member = texted();
    $change = fn (string $code) => CurrentTenant::run(3, fn () => CustomerDatabase::transaction(
        fn () => app(MemberTiers::class)->set(MemberPoints::lockFor($member->id), ProgrammeVersion::current()->tier($code), $this->user, 'Test'),
    ));

    // RM10 is Bronze, no step up; RM500 more reaches Silver.
    spends($member, 10, 'ORD-1');
    runAutomations();
    spends($member, 500, 'ORD-2');
    runAutomations();

    expect(firings())->toBe([[$member->id, 'SILVER', null]]);

    // Down by staff, then back up the next day: Silver was reached once already. Gold is new.
    $change('BRONZE');
    $this->travelTo('2026-10-30T02:00:00Z');
    $change('SILVER');
    runAutomations();
    $change('GOLD');
    runAutomations();

    expect(firings())->toBe([[$member->id, 'SILVER', null], [$member->id, 'SILVER', 'capped'], [$member->id, 'GOLD', null]])
        ->and(CurrentTenant::run(3, fn () => MemberMoment::query()->where('kind', MomentKind::TierUp)->orderBy('id')->pluck('detail')->all()))->toBe(['SILVER', 'SILVER', 'GOLD'])
        ->and(phonesSent())->toHaveCount(2);
});

test('profile completed: right away, once, when their own edit completes it', function () {
    automation('profile_completed', smsMessage('Thanks for completing your {brand} profile!'));
    $member = texted();
    $edit = fn (array $profile) => CurrentTenant::run(3, fn () => app(SelfService::class)->updateProfile($member->fresh(), $profile, ConsentSource::App));

    $edit(['first_name' => 'Aina', 'last_name' => 'Rahman']);
    runAutomations();
    expect(phonesSent())->toBe([]);

    $edit(['email' => 'aina@example.com', 'birthday' => '1990-05-01', 'gender' => 'female']);
    $edit(['first_name' => 'Aina Sofea']);
    runAutomations();

    expect(phonesSent())->toBe([$member->phone])
        ->and(CurrentTenant::run(3, fn () => MemberMoment::query()->where('kind', MomentKind::ProfileCompleted)->count()))->toBe(1);
});

test('almost at the next tier: within its % of the points the next tier needs, once per tier, at most once every 30 days', function () {
    enableLoyalty();
    automation('near_tier', ['timing_value' => 10, ...smsMessage('You are close to the next {brand} tier!')]);
    $near = texted();
    $far = texted();

    // Gold is from 1,500 points: 1,350 is within 10% of it, 1,340 is not.
    spends($near, 1350, 'ORD-1');
    spends($far, 1340, 'ORD-2');
    runAutomations();

    expect(firings())->toBe([[$near->id, 'GOLD', null]]);

    // Read at most hourly, and the tier is reached once.
    runAutomations();
    $this->travel(2)->hours();
    runAutomations();
    expect(firings())->toHaveCount(1);

    // Platinum is from 3,500: on Gold, and within 10% of Platinum, but only 30 days after the last. Keycloak's
    // discovery and keys are fetched again once the cached ones are an hour old.
    $this->keycloak->discovery()->jwks();
    spends($near, 1800, 'ORD-3');
    $this->travel(2)->hours();
    runAutomations();
    expect(firings())->toHaveCount(1);

    $this->travel(31)->days();
    runAutomations();
    expect(firings())->toBe([[$near->id, 'GOLD', null], [$near->id, 'PLATINUM', null]])
        ->and(phonesSent())->toBe([$near->phone, $near->phone]);
});

test('lapsed: once per lapse, at most once every 90 days', function () {
    // Visits as the POS records them, without its events: their rhythm follows each.
    $visit = fn (Member $member, string $order, string $day) => CurrentTenant::run(3, function () use ($member, $order, $day) {
        orderOn($member, $day, ['pos_order_id' => $order]);
        app(Rhythms::class)->follow($member->id);
    });
    $lapse = function (string $day) {
        $this->travelTo("{$day}T02:00:00Z");
        $this->artisan(RecordMoments::class)->assertSuccessful();
        runAutomations();
    };
    $member = texted();
    automation('lapsed', ['active_since' => '2026-09-01T00:00:00Z', ...smsMessage('We miss you at {brand}!')]);

    // A usual gap of 7 days: Lapsing from the 23rd.
    $visit($member, 'ORD-1', '2026-10-01');
    $visit($member, 'ORD-2', '2026-10-08');
    $lapse('2026-10-23');
    // Back, then Lapsing again within 90 days.
    $visit($member, 'ORD-3', '2026-11-01');
    $visit($member, 'ORD-4', '2026-11-08');
    $lapse('2026-11-23');
    // Back, then Lapsing more than 90 days after the first.
    $visit($member, 'ORD-5', '2027-01-20');
    $visit($member, 'ORD-6', '2027-01-27');
    $lapse('2027-02-11');

    expect(firings())->toBe([[$member->id, null, null], [$member->id, null, 'capped'], [$member->id, null, null]])
        ->and(phonesSent())->toHaveCount(2);
});

test('end to end: two Visits 7 days apart, then 15 days away, and a win-back goes out; a third Visit on day 14 means none', function () {
    $winBack = automation('lapsed', smsMessage('We miss you at {brand}!'));
    $away = texted();
    $back = texted();
    $visit = fn (Member $member, string $order, string $day) => deliver(orderCompleted([
        'pos_order_id' => $order, 'business_date' => $day, 'completed_at' => $day.'T01:00:00Z', 'member' => ['member_id' => $member->id],
    ]));

    foreach ([$away, $back] as $member) {
        $visit($member, "ORD-{$member->id}-1", '2026-10-29');
        $visit($member, "ORD-{$member->id}-2", '2026-11-05');
    }

    // Day 14 after the second Visit: the one who comes back moves their lapse on.
    $this->travelTo('2026-11-19T02:00:00Z');
    // Keycloak's discovery and keys are fetched again once the cached ones are stale.
    $this->keycloak->discovery()->jwks();
    $visit($back, "ORD-{$back->id}-3", '2026-11-19');

    // Quiet for more than 14 days (2 × the usual gap of 7): the 20th.
    foreach (['2026-11-19', '2026-11-20', '2026-11-21'] as $day) {
        $this->travelTo("{$day}T16:30:00Z");
        $this->artisan(RecordMoments::class)->assertSuccessful();
    }

    $this->travelTo('2026-11-22T02:00:00Z');
    signInWithRoles($this->user, ['marketer']);
    runAutomations();

    $firing = CurrentTenant::run(3, fn () => AutomationFiring::query()->sole());

    expect(phonesSent())->toBe([$away->phone])
        ->and([$firing->member_id, $firing->occurred_on->toDateString(), $firing->skipped])->toBe([$away->id, '2026-11-20', null])
        ->and($winBack->fresh()->isActive())->toBeTrue();
});

test('a Preferred Outlet reaches only Members whose favourite outlet is one of them', function () {
    WarehouseMarts::fresh();
    automation('welcome', ['outlets' => ['OUT-1'], ...smsMessage('Welcome to {brand}!')]);
    $there = signUpAtTill('+60120000001', 'ORD-1');
    $elsewhere = signUpAtTill('+60120000002', 'ORD-2');
    $unseen = signUpAtTill('+60120000003', 'ORD-3');
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $there->id, 'favourite_outlet_id' => 'OUT-1']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $elsewhere->id, 'favourite_outlet_id' => 'OUT-2']);

    runAutomations();

    expect(lastRun())->toMatchArray(['moments' => 3, 'members' => 1, 'other_outlet' => 2])
        ->and(firings())->toEqualCanonicalizing([[$there->id, null, null], [$elsewhere->id, null, 'outlet'], [$unseen->id, null, 'outlet']])
        ->and(phonesSent())->toBe([$there->phone]);
});

test('a Tenant has one Automation per trigger', function () {
    automation('welcome');

    // In a savepoint, so the test's transaction goes on.
    expect(fn () => (new Automation)->getConnection()->transaction(fn () => automation('welcome')))->toThrow(UniqueConstraintViolationException::class);

    CurrentTenant::run(4, fn () => Automation::query()->create([
        'name' => 'Theirs', 'trigger' => AutomationTrigger::Welcome, 'timing' => AutomationTiming::RightAway, 'created_by' => $this->user->id,
    ]));
    expect(Automation::query()->withoutGlobalScope('tenant')->count())->toBe(2);
});

test('each trigger takes the prototype\'s timings, days from 1 to 60 and a share from 5 to 50%', function (string $trigger, string $timing, ?int $value, bool $allowed) {
    expect(AutomationTrigger::from($trigger)->allows(AutomationTiming::from($timing), $value))->toBe($allowed);
})->with([
    ['welcome', 'right_away', null, true],
    ['welcome', 'days_after', 60, true],
    ['welcome', 'days_after', 61, false],
    ['first_order', 'right_away', null, false],
    ['first_order', 'days_after', 0, false],
    ['birthday', 'month_start', null, true],
    ['birthday', 'days_before', 7, true],
    ['birthday', 'days_after', 7, false],
    ['points_expiring', 'days_before', 14, true],
    ['near_tier', 'within', 5, true],
    ['near_tier', 'within', 51, false],
    ['profile_completed', 'days_after', 1, false],
    ['lapsed', 'right_away', 3, false],
]);

test('a delivery refused by an ended Voucher is recorded on the run, and the Automation goes on', function () {
    $voucher = makeVoucher();
    $welcome = automation('welcome', ['voucher_id' => $voucher->id]);
    CurrentTenant::run(3, fn () => $voucher->forceFill(['ended_at' => now()])->save());

    signUpAtTill('+60123456789');
    runAutomations();

    expect(CurrentTenant::run(3, fn () => AutomationRun::query()->sole()->only(['members', 'failure'])))->toBe(['members' => 1, 'failure' => 'That Voucher has ended.'])
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(0);
    $this->get("/automations/{$welcome->id}")->assertInertia(fn ($page) => $page->where('recent.0.failure', 'That Voucher has ended.'));
    expect($welcome->fresh()->isActive())->toBeTrue();
});

test('Automations and Messaging settings are the Tenant\'s own', function () {
    $theirs = CurrentTenant::run(4, fn () => Automation::query()->create([
        'name' => 'Theirs', 'trigger' => AutomationTrigger::Welcome, 'timing' => AutomationTiming::RightAway,
        'created_by' => User::factory()->for($this->other)->create()->id, 'active_since' => now(),
    ]));
    // Theirs is not run on this Tenant's Moments.
    signUpAtTill('+60123456789');
    runAutomations();

    expect(AutomationRun::query()->withoutGlobalScope('tenant')->count())->toBe(0);
    $this->get("/automations/{$theirs->id}")->assertNotFound();
    $this->post("/automations/{$theirs->id}/pause")->assertNotFound();
    $this->get('/automations')->assertInertia(fn ($page) => $page->where('automations', []));

    // A Tenant that has saved none has the prototype's: 3 a week, quiet from 9pm to 9am, reach first.
    $this->get('/messaging')->assertRedirect('/messaging/templates');
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->component('Messaging/Rules')
        ->where('rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 3, 'cap_days' => 7, 'channel_order' => ['whatsapp', 'sms', 'push']])
        ->where('orders.cost', ['push', 'whatsapp', 'sms']));
    $this->put('/messaging/rules', ['quiet_from' => '21:30', 'quiet_until' => '08:00', 'cap_messages' => 2, 'channel_order' => 'cost'])
        ->assertRedirect('/messaging/rules')->assertSessionMissing('toast');
    $this->put('/messaging/rules', ['quiet_from' => '21:30', 'quiet_until' => '21:30', 'cap_messages' => 0, 'channel_order' => 'fastest'])
        ->assertSessionHasErrors(['quiet_until' => 'Quiet hours need a different start and end time.', 'cap_messages' => 'Enter a weekly limit of 1 or more messages.', 'channel_order']);

    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules', ['quiet_from' => '21:30', 'quiet_until' => '08:00', 'cap_messages' => 2, 'cap_days' => 7, 'channel_order' => ['push', 'whatsapp', 'sms']]));
    signInToTenant($this->other, ['marketer']);
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.quiet_from', '21:00'));
});

test('the rhythm check logs Members whose rhythm differs from the warehouse\'s, once per as-of date', function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    $visits = function (Member $member, string ...$days) {
        foreach ($days as $i => $day) {
            deliver(orderCompleted(['pos_order_id' => "ORD-{$member->id}-{$i}", 'business_date' => $day, 'completed_at' => $day.'T01:00:00Z', 'member' => ['member_id' => $member->id]]));
        }
    };
    $refund = fn (Member $member) => deliver(posEvent('OrderRefunded', ['pos_order_id' => "ORD-{$member->id}-0", 'order_version' => 2, 'lines' => [], 'refund_total' => 1000]));
    [$agrees, $differs, $spends, $since, $netted, $refundedSince] = Member::factory()->for($this->tenant)->count(6)->create()->all();

    // What the warehouse has seen: orders recorded on the as-of date or before, by when they were last written.
    $visits($agrees, '2026-10-01', '2026-10-11');
    $visits($differs, '2026-10-01', '2026-10-08');
    $visits($spends, '2026-10-01', '2026-10-11');
    $visits($since, '2026-10-01');
    $visits($netted, '2026-10-01', '2026-10-11');
    $refund($netted);
    $visits($refundedSince, '2026-10-01', '2026-10-11');
    CurrentTenant::run(3, fn () => PosOrder::query()->update(['updated_at' => '2026-10-28T02:00:00Z']));

    // After the as-of date: a Visit today, and a refund of an older order, which the warehouse has not seen.
    $visits($since, '2026-10-01', '2026-10-29');
    $refund($refundedSince);

    // Each order collects RM31.80; 17 days quiet on the as-of date is Active against a 10-day gap (slice 15, D5).
    $agreed = ['tenant_id' => 3, 'last_visit_on' => '2026-10-11', 'usual_gap_days' => 10, 'visits_total' => 2, 'collected_total' => 6360, 'lifecycle_stage' => 'active'];
    WarehouseMarts::profile([...$agreed, 'member_id' => $agrees->id]);
    // The Usual Gap differs (7 days here), and so the stage: 20 days quiet is Lapsing against 7.
    WarehouseMarts::profile([...$agreed, 'member_id' => $differs->id, 'last_visit_on' => '2026-10-08', 'usual_gap_days' => 9.5, 'lifecycle_stage' => 'lapsing']);
    // Only what they spent differs.
    WarehouseMarts::profile([...$agreed, 'member_id' => $spends->id, 'collected_total' => 3180]);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $since->id, 'last_visit_on' => '2026-10-01']);
    // What they spent is net of the refund, in both.
    WarehouseMarts::profile([...$agreed, 'member_id' => $netted->id, 'collected_total' => 6360 - 1000]);
    WarehouseMarts::profile([...$agreed, 'member_id' => $refundedSince->id]);
    Log::spy();

    $this->artisan(CheckRhythms::class)->expectsOutputToContain('2 Members differ as of 2026-10-28.')->assertSuccessful();
    $this->artisan(CheckRhythms::class)->expectsOutputToContain('Nothing new to check.')->assertSuccessful();
    $this->artisan(CheckRhythms::class, ['--force' => true])->expectsOutputToContain('2 Members differ')->assertSuccessful();

    $expected = collect([$differs->id, $spends->id])->sort()->values()->all();
    Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context): bool => $context['tenant_id'] === 3 && collect($context['sample'])->sort()->values()->all() === $expected);
});

test('a capped Voucher: once its copies run out, the Automation skips the next Members, voucher and message both (ADR-041)', function () {
    $voucher = makeVoucher(['name' => 'Welcome RM5', 'cap_total' => 1]);
    automation('welcome', ['voucher_id' => $voucher->id, ...smsMessage('Welcome to {brand}!')]);

    $first = signUpAtTill('+60123456789', 'ORD-1');
    runAutomations();
    signUpAtTill('+60123456780', 'ORD-2');
    runAutomations();

    CurrentTenant::run(3, function () use ($first) {
        expect(MemberVoucher::query()->pluck('member_id')->all())->toBe([$first->id])
            ->and(OfferIssue::query()->orderBy('id')->pluck('capped')->all())->toBe([0, 1])
            ->and(AutomationRun::query()->whereNotNull('failure')->count())->toBe(0);
    });
    expect(phonesSent())->toBe(['60123456789']);
});
