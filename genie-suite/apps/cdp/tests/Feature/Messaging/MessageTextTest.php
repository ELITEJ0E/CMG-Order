<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastPush;
use App\Broadcasting\BroadcastText;
use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\Outreach;
use App\Customer\Members\Member;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\OutgoingPush;
use App\Customer\Push\PushDevices;
use App\Customer\Push\PushLink;
use App\Messaging\BroadcastSms;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\OptOutLink;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| The text rules of CDP prototype v1.1 (K2c): an SMS and a push fill each Member's blanks as a WhatsApp does, an SMS
| for Members without the Mobile App has its own text, and an SMS runs to more than one part, each billed.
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
function textMember(string $phone, ?string $firstName, array $consent = ['sms' => true], bool $app = false): Member
{
    $member = Member::factory()->for(test()->tenant)->withConsent($consent)->create(['phone' => $phone, 'first_name' => $firstName]);

    if ($app) {
        CurrentTenant::run(3, fn () => app(PushDevices::class)->register($member, 'phone-'.$phone, DevicePlatform::Android, DeviceProvider::Fcm, 'token-'.$phone, null));
    }

    return $member;
}

function firstNameFill(): Fill
{
    return new Fill(FillSource::FirstName, 'there');
}

test('an SMS fills each Member\'s blanks, in English only, and Members without the Mobile App get their own text', function () {
    $aina = textMember('60123450001', 'Aina', app: true);
    $wei = textMember('60123450002', '伟');
    $siti = textMember('60123450003', null);
    $sms = new BroadcastSms(
        SmsText::of('RM0 Hungry House: Hi {{first_name}}, {{voucher_name}} is in your Wallet.'),
        SmsText::of('RM0 Hungry House: Hi {{first_name}}, come by this week.'),
        ['first_name' => firstNameFill(), 'voucher_name' => new Fill(FillSource::Text, 'a treat', 'Free Fries')],
    );

    CurrentTenant::run(3, fn () => app(BroadcastMessages::class)->send(7, [$sms], [$aina->id, $wei->id, $siti->id]));

    $sent = collect(app(FakeSmsGateway::class)->all())->pluck('text', 'phone');

    // A name an SMS cannot hold gets the fallback, as a Member with none does.
    expect($sent->all())->toEqual([
        '60123450001' => 'RM0 Hungry House: Hi Aina, Free Fries is in your Wallet.'.OptOutLink::line($aina->opt_out_code),
        '60123450002' => 'RM0 Hungry House: Hi there, come by this week.'.OptOutLink::line($wei->opt_out_code),
        '60123450003' => 'RM0 Hungry House: Hi there, come by this week.'.OptOutLink::line($siti->opt_out_code),
    ]);
});

test('an SMS longer than one part is sent whole and billed by its parts', function () {
    $member = textMember('60123450001', 'Aina');
    $text = SmsText::of('RM0 Hungry House: '.str_repeat('Twenty percent off this weekend. ', 4));

    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(7, $text, [$member->id]));

    $delivery = CurrentTenant::run(3, fn () => SmsDelivery::query()->sole());

    expect($delivery->parts)->toBe(2)
        ->and(CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->summaries([7])[7]['cost']))->toBe('16.00');
});

test('a push fills each Member\'s blanks, one request for each distinct push', function () {
    $aina = textMember('60123450001', 'Aina', ['push' => true], app: true);
    $none = textMember('60123450002', null, ['push' => true], app: true);
    $push = new OutgoingPush(new PushText('Hi {{first_name}}', 'Your treat is waiting.'), PushLink::to(null), ['first_name' => firstNameFill()]);

    CurrentTenant::run(3, fn () => app(BroadcastMessages::class)->send(7, [$push], [$aina->id, $none->id]));

    expect(collect(app(FakePushGateway::class)->all())->pluck('title', 'token')->all())
        ->toEqual(['token-60123450001' => 'Hi Aina', 'token-60123450002' => 'Hi there']);
});

test('a Broadcast\'s SMS and push are refused while a blank they hold has no fill', function () {
    $broadcast = new Broadcast([
        'channels' => [MessageChannel::Sms, MessageChannel::Push],
        'text' => 'RM0 Hungry House: Hi {{first_name}}.',
        'no_app_text' => 'RM0 Hungry House: Hi {{first_name}}, see you at {{last_outlet}}.',
        'push_title' => 'Hi {{first_name}}',
        'push_body' => 'Your {{voucher_name}} is waiting.',
        'fills' => ['first_name' => firstNameFill()->toArray()],
    ]);

    expect(fn () => CurrentTenant::run(3, fn () => Outreach::sms($broadcast)))->toThrow(CannotSendBroadcast::class, 'Choose what fills {{last_outlet}} in the SMS.')
        ->and(fn () => CurrentTenant::run(3, fn () => Outreach::push($broadcast, null)))->toThrow(CannotSendBroadcast::class, 'Choose what fills {{voucher_name}} in the push.');

    $broadcast->fills = [...$broadcast->fills, 'last_outlet' => (new Fill(FillSource::LastOutlet, 'our outlets'))->toArray()];
    $sms = CurrentTenant::run(3, fn () => Outreach::sms($broadcast));

    // Only the fills the texts use go with them.
    expect(array_keys($sms->fills))->toBe(['first_name', 'last_outlet'])
        ->and($sms->noApp?->text)->toBe('RM0 Hungry House: Hi {{first_name}}, see you at {{last_outlet}}.');
});

test('staff\'s SMS and push may hold the blanks the Broadcast fills, and no others', function () {
    CurrentTenant::run(3, function () {
        expect(BroadcastText::problem('Hi {{first_name}}, 20% off.', ['first_name']))->toBeNull()
            ->and(BroadcastText::problem('Hi {{first_name}}, 20% off.'))->toBe('Only {brand} can be filled in. Remove {{first_name}}.')
            ->and(BroadcastPush::problems('Hi {{ first_name }}', 'Come by.', ['first_name']))->toBe([])
            ->and(BroadcastPush::problems('Hi {{tier}}', 'Come by.', ['first_name']))->toBe(['push_title' => 'Only {brand} can be filled in. Remove {{tier}}.']);
    });
});
