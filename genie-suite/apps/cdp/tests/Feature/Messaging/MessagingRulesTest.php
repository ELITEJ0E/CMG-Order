<?php

use App\Customer\Members\Member;
use App\Customer\Messaging\FailStuckSms;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\ReleaseHeldSms;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Messaging\SmsDeliveryStatus;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/*
| Messaging Rules (slice 10, D10): quiet hours and the Tenant-wide frequency cap, kept at delivery for every
| marketing SMS.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->text = SmsText::of('RM0 Hungry House: 20% off this weekend.');
});

function malaysian(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Asia/Kuala_Lumpur');
}

/**
 * @param  list<string>  $memberIds
 */
function broadcastTo(int $broadcastId, array $memberIds, int $tenantId = 3): void
{
    CurrentTenant::run($tenantId, fn () => app(SmsDeliveries::class)->broadcast($broadcastId, test()->text, $memberIds));
}

function deliveryOf(int $broadcastId, Member $member): SmsDelivery
{
    return CurrentTenant::run($member->tenant_id, fn () => SmsDelivery::query()
        ->whereHas('message', fn ($query) => $query->where('broadcast_id', $broadcastId))
        ->where('member_id', $member->id)->firstOrFail());
}

test('quiet hours that run past midnight hold from their start until their end, in Malaysian time', function () {
    $rules = new MessagingRules('22:00', '09:00', 1, 3);

    expect($rules->isQuietAt(malaysian('2026-10-29 21:59')))->toBeFalse()
        ->and($rules->isQuietAt(malaysian('2026-10-29 22:00')))->toBeTrue()
        ->and($rules->isQuietAt(malaysian('2026-10-30 03:00')))->toBeTrue()
        ->and($rules->isQuietAt(malaysian('2026-10-30 08:59')))->toBeTrue()
        ->and($rules->isQuietAt(malaysian('2026-10-30 09:00')))->toBeFalse()
        // The same moment in UTC.
        ->and($rules->isQuietAt(CarbonImmutable::parse('2026-10-29T15:00:00Z')))->toBeTrue()
        ->and($rules->nextSendableAt(malaysian('2026-10-29 23:30'))->equalTo(malaysian('2026-10-30 09:00')))->toBeTrue()
        ->and($rules->nextSendableAt(malaysian('2026-10-30 01:00'))->equalTo(malaysian('2026-10-30 09:00')))->toBeTrue()
        ->and($rules->nextSendableAt(malaysian('2026-10-30 12:00'))->equalTo(malaysian('2026-10-30 12:00')))->toBeTrue();

    $afternoon = new MessagingRules('14:00', '17:00', 1, 3);

    expect($afternoon->isQuietAt(malaysian('2026-10-29 13:59')))->toBeFalse()
        ->and($afternoon->isQuietAt(malaysian('2026-10-29 16:59')))->toBeTrue()
        ->and($afternoon->nextSendableAt(malaysian('2026-10-29 15:00'))->equalTo(malaysian('2026-10-29 17:00')))->toBeTrue();
});

test('rules out of range are refused', function (string $from, string $until, int $messages, int $days) {
    new MessagingRules($from, $until, $messages, $days);
})->throws(InvalidArgumentException::class)->with([
    'same start and end' => ['22:00', '22:00', 1, 3],
    'not a time' => ['25:00', '09:00', 1, 3],
    'no messages' => ['22:00', '09:00', 0, 3],
    'too many days' => ['22:00', '09:00', 1, 91],
]);

test('a Tenant has the defaults until staff save its own rules, which no other Tenant sees', function () {
    $settings = app(MessagingSettings::class);

    CurrentTenant::run(3, fn () => $settings->save(new MessagingRules('21:00', '08:00', 2, 7), 42));

    expect(CurrentTenant::run(3, fn () => $settings->rules()->toArray()))
        ->toBe(['quiet_from' => '21:00', 'quiet_until' => '08:00', 'cap_messages' => 2, 'cap_days' => 7, 'channel_order' => ['whatsapp', 'sms', 'push']])
        ->and(CurrentTenant::run(4, fn () => $settings->rules()))->toEqual(MessagingRules::defaults());

    CurrentTenant::run(3, fn () => $settings->save(new MessagingRules('22:30', '09:30', 1, 3), 42));

    expect(CurrentTenant::run(3, fn () => $settings->rules()->quietFrom))->toBe('22:30');
});

test('inside the quiet hours a Delivery is held, and goes out once they end', function () {
    $this->travelTo(malaysian('2026-10-29 23:00'));
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();

    broadcastTo(7, [$member->id]);
    $held = deliveryOf(7, $member);

    expect($held->status)->toBe(SmsDeliveryStatus::Queued)
        ->and($held->held_until->equalTo(malaysian('2026-10-30 09:00')))->toBeTrue()
        ->and(app(FakeSmsGateway::class)->all())->toBeEmpty();

    $this->travelTo(malaysian('2026-10-30 08:59'));
    $this->artisan(ReleaseHeldSms::class)->assertSuccessful();

    expect(deliveryOf(7, $member)->status)->toBe(SmsDeliveryStatus::Queued);

    $this->travelTo(malaysian('2026-10-30 09:00'));
    $this->artisan(ReleaseHeldSms::class)->assertSuccessful();

    expect(deliveryOf(7, $member)->status)->toBe(SmsDeliveryStatus::Sent)
        ->and(deliveryOf(7, $member)->held_until)->toBeNull()
        ->and(app(FakeSmsGateway::class)->all())->toHaveCount(1);
});

test('a Member who has had the cap\'s SMS is skipped as capped until the window has passed', function () {
    messagingRules();
    $this->travelTo(malaysian('2026-10-27 12:00'));
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    $refused = Member::factory()->for($this->tenant)->withConsent(['sms' => false])->create();

    broadcastTo(7, [$member->id, $refused->id]);
    $this->travel(2)->days();
    broadcastTo(8, [$member->id, $refused->id]);

    expect(deliveryOf(8, $member))
        ->status->toBe(SmsDeliveryStatus::Skipped)
        ->skip_reason->toBe(SkipReason::Capped)
        ->and(deliveryOf(8, $refused)->skip_reason)->toBe(SkipReason::NoConsent)
        ->and(CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->summaries([8])[8]))
        ->toMatchArray(['sent' => 0, 'skipped' => 1, 'capped' => 1]);

    // Three days after the first, it has left the window.
    $this->travel(1)->days();
    broadcastTo(9, [$member->id]);

    expect(deliveryOf(9, $member)->status)->toBe(SmsDeliveryStatus::Sent);
});

test('the cap counts per Tenant, allows its number of SMS, and never counts tests or failed sends', function () {
    $this->travelTo(malaysian('2026-10-27 12:00'));
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('22:00', '09:00', 2, 7), 42));
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    // The same phone is a Member of another Tenant, with that Tenant's own count.
    $elsewhere = Member::factory()->for($this->other)->withConsent(['sms' => true])->create(['phone' => $member->phone]);
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->test('60100000001', $this->text, 42));
    broadcastTo(70, [$elsewhere->id], tenantId: 4);

    broadcastTo(7, [$member->id]);
    CurrentTenant::run(3, fn () => SmsDelivery::query()->where('member_id', $member->id)->update(['status' => SmsDeliveryStatus::Failed->value]));
    broadcastTo(8, [$member->id]);
    broadcastTo(9, [$member->id]);
    broadcastTo(10, [$member->id]);

    expect([deliveryOf(8, $member)->status, deliveryOf(9, $member)->status, deliveryOf(10, $member)->skip_reason])
        ->toBe([SmsDeliveryStatus::Sent, SmsDeliveryStatus::Sent, SkipReason::Capped])
        ->and(deliveryOf(70, $elsewhere)->status)->toBe(SmsDeliveryStatus::Sent);
});

test('test sends go out inside the quiet hours and over the cap', function () {
    $this->travelTo(malaysian('2026-10-29 23:00'));

    foreach (range(1, 3) as $ignored) {
        CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->test('60100000001', $this->text, 42));
    }

    expect(app(FakeSmsGateway::class)->all())->toHaveCount(3);
});

test('an SMS left sending by a worker that stopped is failed after an hour, and stops counting against the cap', function () {
    $this->travelTo(malaysian('2026-10-27 12:00'));
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    $other = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    // Claimed, then the worker died before the gateway answered.
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('12:00', '13:00', 1, 3), 42));
    broadcastTo(7, [$member->id]);
    broadcastTo(70, [$other->id]);
    CurrentTenant::run(3, fn () => SmsDelivery::query()->update(['status' => SmsDeliveryStatus::Sending->value, 'held_until' => null, 'claimed_at' => now()]));
    messagingRules();

    // Still sending as far as anyone knows: it counts, and the Broadcast is not done.
    broadcastTo(8, [$member->id]);
    expect(deliveryOf(8, $member)->skip_reason)->toBe(SkipReason::Capped);

    $this->travel(30)->minutes();
    CurrentTenant::run(3, fn () => SmsDelivery::query()->whereKey(deliveryOf(70, $other)->id)->update(['claimed_at' => now()]));
    $this->travel(31)->minutes();
    $this->artisan('sms:fail-stuck')->assertSuccessful();

    expect(deliveryOf(7, $member))
        ->status->toBe(SmsDeliveryStatus::Failed)
        ->failure->toBe(FailStuckSms::FAILURE)
        ->and(deliveryOf(70, $other)->status)->toBe(SmsDeliveryStatus::Sending)
        ->and(CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->summaries([7])[7]))->toMatchArray(['queued' => 0, 'failed' => 1]);

    broadcastTo(9, [$member->id]);
    expect(deliveryOf(9, $member)->status)->toBe(SmsDeliveryStatus::Sent);
});
