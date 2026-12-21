<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Members\Member;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\OutgoingPush;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushDevices;
use App\Customer\Push\PushLink;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| One message per Member, on the first channel of the send, in the Tenant's channel order, that reaches them
| (ADR-046): each channel hands the Members it cannot reach to the next, and the cap holds a Member back on all.
*/

beforeEach(function () {
    fakeGeniePos();
    // Noon in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-11-02T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8', 'cdp.push.gateways' => ['fake']]);
});

/**
 * @param  array<string, bool>  $consent
 */
function reachable(array $consent, bool $phone = false): Member
{
    $member = Member::factory()->for(test()->tenant)->withConsent($consent)->create();

    if ($phone) {
        CurrentTenant::run(3, fn () => app(PushDevices::class)->register($member, 'phone-'.$member->id, DevicePlatform::Android, DeviceProvider::Fcm, 'token-'.$member->id, null));
    }

    return $member;
}

/**
 * Sends one Broadcast on SMS and push, in the order the Tenant's rules give.
 *
 * @param  list<Member>  $members
 */
function sendOnBoth(array $members, int $broadcastId = 7): void
{
    $sms = SmsText::of('RM0 Hungry House: a treat is waiting.');
    $push = new OutgoingPush(new PushText('A treat from Hungry House', 'Show it at the counter.'), PushLink::to(null));
    $order = CurrentTenant::run(3, fn () => MessageChannel::ordered(app(MessagingSettings::class)->rules()->channelOrder, [MessageChannel::Push, MessageChannel::Sms]));

    CurrentTenant::run(3, fn () => app(BroadcastMessages::class)->send(
        $broadcastId,
        array_map(fn (MessageChannel $channel): SmsText|OutgoingPush => $channel === MessageChannel::Sms ? $sms : $push, $order),
        array_map(fn (Member $member): string => $member->id, $members),
    ));
}

/**
 * @return array{sms: list<string>, push: list<string>} who each channel sent to
 */
function sentTo(): array
{
    return [
        'sms' => collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all(),
        'push' => collect(app(FakePushGateway::class)->all())->pluck('token')->all(),
    ];
}

test('by the default reach order, SMS goes first and push takes the Members SMS cannot reach; a Member neither reaches gets nothing', function () {
    $both = reachable(['sms' => true, 'push' => true], phone: true);
    $pushOnly = reachable(['push' => true], phone: true);
    $neither = reachable(['push' => true]);

    sendOnBoth([$both, $pushOnly, $neither]);

    expect(sentTo())->toBe(['sms' => [$both->phone], 'push' => ['token-'.$pushOnly->id]])
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->orderBy('id')->get()->map(fn (SmsDelivery $delivery): array => [$delivery->member_id, $delivery->status->value, $delivery->skip_reason?->value])->all()))
        ->toBe([[$both->id, 'sent', null], [$pushOnly->id, 'skipped', 'no_consent'], [$neither->id, 'skipped', 'no_consent']])
        // The last channel hands no one on.
        ->and(CurrentTenant::run(3, fn () => PushDelivery::query()->orderBy('id')->get()->map(fn (PushDelivery $delivery): array => [$delivery->member_id, $delivery->status->value, $delivery->skip_reason?->value, $delivery->fallback_sms])->all()))
        ->toBe([[$pushOnly->id, 'sent', null, false], [$neither->id, 'skipped', 'no_device', false]]);
});

test('by the cost order, push goes first and SMS takes the rest; sending again queues no Member twice', function () {
    channelOrder(MessageChannel::COST);
    $both = reachable(['sms' => true, 'push' => true], phone: true);
    $smsOnly = reachable(['sms' => true]);

    sendOnBoth([$both, $smsOnly]);
    sendOnBoth([$both, $smsOnly]);

    expect(sentTo())->toBe(['sms' => [$smsOnly->phone], 'push' => ['token-'.$both->id]])
        ->and(CurrentTenant::run(3, fn () => [PushDelivery::query()->count(), SmsDelivery::query()->count()]))->toBe([2, 1]);
});

test('a Member over the frequency cap is held back on every channel, not handed on', function () {
    messagingRules();
    $capped = reachable(['sms' => true, 'push' => true], phone: true);
    sendOnBoth([$capped], 6);
    expect(sentTo()['sms'])->toBe([$capped->phone]);

    sendOnBoth([$capped], 8);

    expect(sentTo())->toBe(['sms' => [$capped->phone], 'push' => []])
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->latest('id')->first()->skip_reason?->value))->toBe('capped')
        ->and(CurrentTenant::run(3, fn () => PushDelivery::query()->count()))->toBe(0);
});

test('the channel order names every channel once, and a change to it is in the Change Log', function () {
    expect(fn () => new MessagingRules('22:00', '09:00', 1, 3, [MessageChannel::Sms, MessageChannel::Push]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new MessagingRules('22:00', '09:00', 1, 3, [MessageChannel::Sms, MessageChannel::Sms, MessageChannel::Push]))->toThrow(InvalidArgumentException::class)
        ->and(MessagingRules::defaults()->channelOrder)->toBe(MessageChannel::REACH);

    channelOrder(MessageChannel::COST);

    expect(CurrentTenant::run(3, fn () => app(MessagingSettings::class)->rules()->channelOrder))->toBe(MessageChannel::COST)
        ->and(CurrentTenant::run(4, fn () => app(MessagingSettings::class)->rules()->channelOrder))->toBe(MessageChannel::REACH)
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->sole()->details))
        ->toEqual([['field' => 'channel_order', 'before' => ['whatsapp', 'sms', 'push'], 'after' => ['push', 'whatsapp', 'sms']]]);
});
