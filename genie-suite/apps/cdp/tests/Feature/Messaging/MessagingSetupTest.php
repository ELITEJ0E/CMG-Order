<?php

use App\Customer\Messaging\MessagingSpend;
use App\Customer\Messaging\TestMessage;
use App\Customer\Messaging\TestSends;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\WhatsappText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Messaging Setup (CDP prototype v1.1, K4): Messaging Rules, Message Credits as this month's spend, and Test Phones,
| each a tab of its own.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4]);
    config([
        'cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8', 'cdp.push.gateways' => ['fake'],
        'cdp.whatsapp.gateway' => 'fake', 'cdp.whatsapp.fake.rate' => '38', 'cdp.whatsapp.fake.report_seconds' => 0,
    ]);
});

/**
 * A test on SMS and WhatsApp to a phone no Member has: tests are billed, as any message.
 */
function billedTest(string $phone, int $tenantId = 3): void
{
    $fills = ['first_name' => new Fill(FillSource::FirstName, 'there')];
    $message = new TestMessage(
        SmsText::of('RM0 Hungry House: Hi, 20% off.'),
        whatsapp: new WhatsappText(11, 'tea_time', TemplateLanguage::English, new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}, tea time!'), $fills),
        fills: $fills,
    );

    CurrentTenant::run($tenantId, fn () => app(TestSends::class)->send($message, [], [$phone], 42));
}

test('Message Credits shows this month\'s spend by channel, as each is billed, with the month\'s pace', function () {
    // The 15th, at noon in Malaysia: just under half of November gone.
    $this->travelTo('2026-11-15T04:00:00Z');
    billedTest('012-345 6789');
    billedTest('013-222 3333');
    billedTest('014-555 6666', tenantId: 4);

    $spend = CurrentTenant::run(3, fn () => app(MessagingSpend::class)->thisMonth());

    expect([$spend['from'], $spend['until']])->toBe(['2026-11-01', '2026-11-30'])
        ->and(array_map(fn (array $row): array => [$row['channel'], $row['messages'], $row['parts'], $row['sen']], $spend['channels']))->toBe([
            ['whatsapp', 2, null, 76.0],
            ['sms', 2, 2, 16.0],
            ['push', 0, null, 0.0],
        ])
        // 76 sen in 14.5 of 30 days.
        ->and($spend['channels'][0]['pace'])->toBe(round(76 / (14.5 / 30), 2));

    // In December nothing has been spent yet.
    $this->travelTo('2026-12-01T00:00:00Z');
    expect(array_column(CurrentTenant::run(3, fn () => app(MessagingSpend::class)->thisMonth())['channels'], 'sen'))->toBe([0.0, 0.0, 0.0]);
});

test('Messaging Setup opens on its first tab; each tab is its own page for staff who manage Campaigns', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/messaging')->assertRedirect('/messaging/templates');
    $this->get('/messaging/credits')->assertInertia(fn ($page) => $page->component('Messaging/Credits')->has('spend.channels', 3));
    $this->get('/messaging/test-phones')->assertInertia(fn ($page) => $page->component('Messaging/TestPhones')->where('testPhones', [])->where('maxTestPhones', 10));

    // Saving the limits keeps the order, and saving the order the limits: each dialog sends every rule.
    $this->put('/messaging/rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 4, 'channel_order' => 'reach'])->assertSessionHasNoErrors();
    $this->put('/messaging/rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 4, 'channel_order' => 'cost'])->assertSessionHasNoErrors();
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.cap_messages', 4)->where('rules.channel_order', ['push', 'whatsapp', 'sms']));

    signInToTenant($this->tenant, ['analyst']);
    $this->get('/messaging/credits')->assertForbidden();
});

test('a Tenant\'s cap over other days reads as it is, and saving the limits makes it weekly', function () {
    messagingRules('22:00', '09:00', 1, 3);
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.cap_days', 3));
    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'channel_order' => 'reach'])->assertSessionHasNoErrors();
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.cap_messages', 2)->where('rules.cap_days', 7));
});

test('Message Credits gives each paid channel\'s rate, and without the Mobile App has no push row; Rules says if there is push (W12)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/messaging/credits')->assertInertia(fn ($page) => $page->where('rates', ['whatsapp' => 38, 'sms' => 8])
        ->where('spend.channels.2.channel', 'push'));
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('mobileApp', true));

    signInToTenant($this->tenant, ['marketer'], ['cdp']);
    $this->get('/messaging/credits')->assertInertia(fn ($page) => $page->has('spend.channels', 2)
        ->where('spend.channels.0.channel', 'whatsapp')->where('spend.channels.1.channel', 'sms'));
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('mobileApp', false));
});

test('saving the rules toasts nothing from the server: the page toasts it, with an Undo that saves the rules as they were', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '08:00', 'cap_messages' => 5, 'channel_order' => 'cost'])
        ->assertRedirect('/messaging/rules')->assertSessionMissing('toast');
    // Undo puts back what the page showed before.
    $this->put('/messaging/rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => '3', 'channel_order' => 'reach'])->assertSessionHasNoErrors();
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 3, 'cap_days' => 7, 'channel_order' => ['whatsapp', 'sms', 'push']]));
});

test('Undo of a save over an older cap puts back exactly what was there, its own number of days too; a save is weekly (W12)', function () {
    messagingRules('22:00', '09:00', 2, 3);
    signInToTenant($this->tenant, ['marketer']);
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.cap_messages', 2)->where('rules.cap_days', 3));

    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => 4, 'channel_order' => 'reach'])->assertSessionHasNoErrors();
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules.cap_messages', 4)->where('rules.cap_days', 7));

    // The page's Undo sends the rules as it showed them, with the cap's days.
    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => '2', 'cap_days' => '3', 'channel_order' => 'reach'])->assertSessionHasNoErrors();
    $this->get('/messaging/rules')->assertInertia(fn ($page) => $page->where('rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'cap_days' => 3, 'channel_order' => ['whatsapp', 'sms', 'push']]));

    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'cap_days' => 91, 'channel_order' => 'reach'])->assertSessionHasErrors('cap_days');
    $this->put('/messaging/rules', ['quiet_from' => '22:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'cap_days' => 0, 'channel_order' => 'reach'])->assertSessionHasErrors('cap_days');
});
