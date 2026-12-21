<?php

use App\Customer\Members\Member;
use App\Customer\Messaging\CannotAddTestPhone;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\TestMessage;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Messaging\TestSends;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\PushDevices;
use App\Customer\Push\PushLink;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\OptOutLink;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\WhatsappText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Test Phones (CDP prototype v1.1, K2e): the phones staff list for tests, a Member's or not. A test goes to those
| ticked (by default the preselected ones) and any typed for that test only, on each channel the message has, with the
| Member's own values where a Member has the phone and the fallbacks where not.
*/

beforeEach(function () {
    fakeGeniePos();
    // Late at night in Malaysia: tests are never held.
    $this->travelTo('2026-11-02T16:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config([
        'cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8', 'cdp.push.gateways' => ['fake'],
        'cdp.whatsapp.gateway' => 'fake', 'cdp.whatsapp.fake.rate' => '38', 'cdp.whatsapp.fake.report_seconds' => 0,
    ]);
    $this->aina = Member::factory()->for($this->tenant)->create(['phone' => '60123456789', 'first_name' => 'Aina']);
    CurrentTenant::run(3, fn () => app(PushDevices::class)->register($this->aina, 'pixel', DevicePlatform::Android, DeviceProvider::Fcm, 'token-pixel', null));
});

function testMessage(): TestMessage
{
    $fills = ['first_name' => new Fill(FillSource::FirstName, 'there')];

    return new TestMessage(
        SmsText::of('RM0 Hungry House: Hi {{first_name}}, 20% off.'),
        new PushText('Hi {{first_name}}', '20% off this weekend.'),
        PushLink::to(null),
        new WhatsappText(11, 'tea_time', TemplateLanguage::English, new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}, tea time!'), $fills),
        $fills,
    );
}

test('a test goes to the preselected phones on every channel, with the Member\'s values or the fallbacks, and push only to a Member with the app', function () {
    testPhone('60123456789', name: 'Aina');
    testPhone('60111111111', name: 'Spare');
    testPhone('60122222222', preselected: false);

    $results = CurrentTenant::run(3, fn () => app(TestSends::class)->send(testMessage(), null, [], 42));

    expect(array_map(fn (array $result): array => [$result['phone'], $result['channel'], $result['sent']], $results))->toBe([
        ['Aina', 'whatsapp', true], ['Aina', 'sms', true], ['Aina', 'push', true],
        ['Spare', 'whatsapp', true], ['Spare', 'sms', true], ['Spare', 'push', false],
    ])
        ->and($results[5]['reason'])->toBe('No Member has this phone, so it has no app to push to.')
        ->and(collect(app(FakeWhatsappGateway::class)->all())->pluck('text', 'phone')->all())
        ->toEqual(['60123456789' => 'Hi Aina, tea time!', '60111111111' => 'Hi there, tea time!'])
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('text', 'phone')->all())->toEqual([
            '60123456789' => 'RM0 Hungry House: Hi Aina, 20% off.'.OptOutLink::line($this->aina->opt_out_code),
            '60111111111' => 'RM0 Hungry House: Hi there, 20% off.'.OptOutLink::sample(),
        ])
        ->and(app(FakePushGateway::class)->all()[0]['title'])->toBe('Hi Aina');

    // A WhatsApp test is kept as an SMS test is: who sent it and the last digits, no Member, and in no Broadcast.
    $kept = CurrentTenant::run(3, fn () => WhatsappDelivery::query()->with('message')->orderBy('id')->get());
    expect($kept->map(fn (WhatsappDelivery $delivery): array => [$delivery->sent_to, $delivery->member_id, $delivery->message->test_by, $delivery->message->broadcast_id])->all())
        ->toBe([['••• 6789', null, 42, null], ['••• 1111', null, 42, null]]);
});

test('staff may tick other phones and type one for this test only; with none ticked, or none listed, nothing goes', function () {
    $spare = testPhone('60111111111', preselected: false);
    $sms = new TestMessage(SmsText::of('RM0 Hungry House: 20% off.'));

    CurrentTenant::run(3, fn () => app(TestSends::class)->send($sms, [$spare->id], ['013-999 8888'], 42));

    expect(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->sort()->values()->all())->toBe(['60111111111', '60139998888'])
        ->and(fn () => CurrentTenant::run(3, fn () => app(TestSends::class)->send($sms, null, [], 42)))->toThrow(TestNotSent::class, 'Tick at least one phone.')
        ->and(fn () => CurrentTenant::run(3, fn () => app(TestSends::class)->send($sms, [], ['03-1234 5678'], 42)))->toThrow(TestNotSent::class, 'Enter a Malaysian mobile number, for example 12-345 6789.');

    CurrentTenant::run(3, fn () => $spare->delete());
    expect(fn () => CurrentTenant::run(3, fn () => app(TestSends::class)->send($sms, null, [], 42)))->toThrow(TestNotSent::class, 'Add a test phone in Messaging Setup first.');
});

test('a Tenant lists at most ten Test Phones', function () {
    foreach (range(1, TestSends::MAX_PHONES) as $n) {
        testPhone('6011'.str_pad((string) $n, 8, '0', STR_PAD_LEFT));
    }

    expect(fn () => CurrentTenant::run(3, fn () => app(TestSends::class)->add('012-345 6789', null, 1)))
        ->toThrow(CannotAddTestPhone::class, 'You have 10 test phones. Remove one first.');
});

test('adding and removing a Test Phone toast on the page; Remove\'s Undo puts the same phone back in its place, as it was (W12, CP-46)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $rows = fn (): array => array_map(fn (array $row): array => [$row['id'], $row['name'], $row['phone'], $row['preselected']], CurrentTenant::run(3, fn () => app(TestSends::class)->phones()));

    $this->post('/messaging/test-phones', ['phone' => '+60 12-345 6789', 'name' => 'Ivy'])->assertSessionHasNoErrors()->assertSessionMissing('toast');
    $this->post('/messaging/test-phones', ['phone' => '+60 13-345 6789', 'name' => 'Raj'])->assertSessionHasNoErrors();
    $this->post('/messaging/test-phones', ['phone' => '+60 14-345 6789'])->assertSessionHasNoErrors();
    [$first, $middle, $last] = $rows();
    $this->patch("/messaging/test-phones/{$middle[0]}", ['preselected' => false]);
    $before = $rows();

    $this->delete("/messaging/test-phones/{$middle[0]}")->assertSessionMissing('toast');
    expect(array_column($rows(), 0))->toBe([$first[0], $last[0]]);

    // Undo: the same phone, back between the other two, with its name, number and Preselected.
    $this->post("/messaging/test-phones/{$middle[0]}/restore")->assertSessionHasNoErrors();
    expect($rows())->toBe($before);
    // Again, or for a phone listed already: nothing changes.
    $this->post("/messaging/test-phones/{$middle[0]}/restore")->assertSessionHasNoErrors();
    expect($rows())->toBe($before);

    // A removed number can be added again; the old phone's Undo then says it is on the list.
    $this->delete("/messaging/test-phones/{$middle[0]}");
    $this->post('/messaging/test-phones', ['phone' => '+60 13-345 6789'])->assertSessionHasNoErrors();
    $this->post("/messaging/test-phones/{$middle[0]}/restore")->assertSessionHasErrors(['phone' => 'That number is already on the list.']);
    expect($rows())->toHaveCount(3);
});

test('another Tenant\'s removed Test Phone cannot be put back (CP-46)', function () {
    Tenant::factory()->create(['id' => 4]);
    $theirs = CurrentTenant::run(4, fn () => app(TestSends::class)->add('012-345 6789', 'Kopi', 1));
    CurrentTenant::run(4, fn () => app(TestSends::class)->remove($theirs->id, 1));
    signInToTenant($this->tenant, ['marketer']);

    $this->post("/messaging/test-phones/{$theirs->id}/restore")->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => app(TestSends::class)->phones()))->toBe([])
        ->and(CurrentTenant::run(4, fn () => app(TestSends::class)->phones()))->toBe([]);
});
