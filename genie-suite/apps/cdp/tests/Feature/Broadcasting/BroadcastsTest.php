<?php

use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\SmsTemplate;
use App\Campaigns\Campaign;
use App\Campaigns\SendBroadcast;
use App\Customer\Members\Member;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\OutgoingSms;
use App\Messaging\MessageChannel;
use App\Messaging\OptOutLink;
use App\Messaging\SmsEncoding;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Messaging\Whatsapp\OutgoingWhatsapp;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

test('the text starts with RM0 and the brand, runs to 3 SMS with the opt-out link, holds no link or phone number, and is English only (K2c)', function () {
    $english = BroadcastText::compose("20% off\r\nthis weekend!  ", 'Hungry House');

    expect($english->text)->toBe("RM0 Hungry House: 20% off\nthis weekend!")
        ->and($english->encoding)->toBe(SmsEncoding::Ascii)
        ->and(BroadcastText::refusal($english))->toBeNull()
        // A text written with RM0 or the brand first, as the midfi's were, keeps neither: neither is sent twice.
        ->and(BroadcastText::compose('{brand}: 20% off', 'Hungry House')->text)->toBe('RM0 Hungry House: 20% off')
        ->and(BroadcastText::compose('RM0 Hungry House: 20% off', 'Hungry House')->text)->toBe('RM0 Hungry House: 20% off')
        ->and(BroadcastText::compose('rm0.00 hungry house:20% off at {brand}', 'Hungry House')->text)->toBe('RM0 Hungry House: 20% off at Hungry House')
        ->and(BroadcastText::nonEnglish("Caf\u{e9} \u{201c}deal\u{201d} \u{1F35C} \u{5468}\u{672b}\u{5468}\r\nok"))->toBe(["\u{e9}", "\u{201c}", "\u{201d}", "\u{1F35C}", "\u{5468}", "\u{672b}"])
        ->and(BroadcastText::refusal(BroadcastText::compose('周末八折', 'Hungry House')))->toBe('Only English SMS can be sent for now. Edit the message, then send.')
        ->and(BroadcastText::unknownPlaceholders('Hi {name}, {brand} {brand} {outlet} {{first_name}} {{ points }}', ['first_name']))->toBe(['{name}', '{outlet}', '{{points}}'])
        // The link is the Customer API's to add, each Member's own (slice 9d), and is counted in the parts.
        ->and(OptOutLink::length())->toBe(38)
        ->and(BroadcastText::parts(SmsText::of(str_repeat('a', 115))))->toBe(1)
        ->and(BroadcastText::parts(SmsText::of(str_repeat('a', 116))))->toBe(2)
        ->and(BroadcastText::refusal(SmsText::of(str_repeat('a', 421))))->toBeNull()
        ->and(BroadcastText::refusal(SmsText::of(str_repeat('a', 422))))->toBe('The message is now longer than 3 SMS. Shorten it, then send.')
        // Malaysian networks block SMS with links or phone numbers (prototype v1.1).
        ->and(BroadcastText::hasLink('See hungryhouse.com.my today'))->toBeTrue()
        ->and(BroadcastText::hasLink('Go to www.example'))->toBeTrue()
        ->and(BroadcastText::hasLink('20% off. Come by.'))->toBeFalse()
        ->and(BroadcastText::hasPhoneNumber('Call 012-345 6789'))->toBeTrue()
        ->and(BroadcastText::hasPhoneNumber('Earn 1,240 points by 30 Nov 2026'))->toBeFalse()
        ->and(BroadcastText::preview(SmsText::of('RM0 Hi')))->toBe("RM0 Hi\nOpt out: https://gnie.my/o/Ab3xK9mQ2p");
});

test('the Fake phone shows the Tenant\'s messages by phone, and takes no replies', function () {
    WarehouseMarts::refresh('2026-10-26');
    $member = lapsingMember($this->tenant);
    $segment = lapsingSegment();
    $user = signInToTenant($this->tenant, ['marketer']);
    $broadcast = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'created_by' => $user->id])->broadcasts()->create([
        'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
        'body' => '20% off this weekend!', 'text' => 'RM0 Hungry House: 20% off this weekend!', 'encoding' => 'ascii',
        'send_at' => now(), 'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $user->id,
    ]));
    SendBroadcast::start($broadcast);

    $this->get('/dev/fake-phone')->assertInertia(fn ($page) => $page->component('Dev/FakePhone')
        ->where('sms.0.phone', $member->phone)
        ->where('sms.0.messages.0.text', 'RM0 Hungry House: 20% off this weekend!'.OptOutLink::line($member->opt_out_code)));

    // STOP is not handled (slice 9b): there is nowhere to reply to.
    $this->post('/dev/fake-phone/reply', ['phone' => $member->phone, 'text' => 'STOP'])->assertNotFound();
});

test('the Fake phone has a tab per fake channel, each newest first: the latest phone on top, its latest message first', function () {
    config(['cdp.whatsapp.gateway' => 'fake', 'cdp.push.gateways' => ['fcm']]);
    $whatsapp = fn (string $phone, string $body) => new OutgoingWhatsapp($phone, 'hello', TemplateLanguage::English, new TemplateContent(TemplateCategory::Marketing, $body), []);
    CurrentTenant::run(3, function () use ($whatsapp): void {
        foreach ([['60123456781', 'first', '09:00'], ['60123456782', 'second', '09:01'], ['60123456781', 'third', '09:02']] as [$phone, $text, $at]) {
            $this->travelTo("2026-11-30 {$at}:00");
            app(FakeSmsGateway::class)->send([new OutgoingSms($phone, SmsText::of($text))]);
            app(FakeWhatsappGateway::class)->send(3, [$whatsapp($phone, $text)]);
        }
    });
    // Another Tenant's messages stay off this Tenant's phone.
    CurrentTenant::run(4, fn () => app(FakeSmsGateway::class)->send([new OutgoingSms('60123456783', SmsText::of('theirs'))]));
    signInToTenant($this->tenant, ['admin']);

    $newestFirst = [
        ['phone' => '60123456781', 'texts' => ['third', 'first']],
        ['phone' => '60123456782', 'texts' => ['second']],
    ];
    $this->get('/dev/fake-phone')->assertInertia(fn ($page) => $page->component('Dev/FakePhone')
        ->where('devices', null)
        ->where('sms', fn ($sms) => collect($sms)->map(fn ($c) => ['phone' => $c['phone'], 'texts' => collect($c['messages'])->pluck('text')->all()])->all() === $newestFirst)
        ->where('whatsapp', fn ($wa) => collect($wa)->map(fn ($c) => ['phone' => $c['phone'], 'texts' => collect($c['messages'])->pluck('text')->all()])->all() === $newestFirst));
});

test('the Fake phone is a 404 when real gateways are configured, and in production', function () {
    signInToTenant($this->tenant, ['admin']);

    config(['cdp.sms.gateways' => ['isms'], 'cdp.push.gateways' => ['fcm', 'apns'], 'cdp.whatsapp.gateway' => 'meta']);
    $this->get('/dev/fake-phone')->assertNotFound();
    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.fakePhone', false));

    config(['cdp.sms.gateways' => ['fake']]);
    app()->detectEnvironment(fn () => 'production');
    $this->get('/dev/fake-phone')->assertNotFound();
});

test('the migration lists the templates that no longer fit with the opt-out link, and changes none (slice 9d, D10)', function () {
    $template = fn (string $body, string $name, int $tenantId = 3): SmsTemplate => CurrentTenant::run($tenantId, fn () => SmsTemplate::query()->create(['name' => $name, 'body' => $body]));
    $template('{brand}: 20% off this weekend!', 'Weekend deal');
    $long = $template(str_repeat('a', 112), 'Long');
    $theirs = $template(str_repeat('b', 120), 'Theirs', 4);

    ob_start();
    (require database_path('migrations/2026_11_09_000000_list_sms_too_long_for_the_opt_out_link.php'))->up();
    $output = (string) ob_get_clean();

    expect($output)->toContain("With the 38-character opt-out link, these no longer fit one SMS: scheduled Broadcasts none; SMS templates {$long->id} (Tenant 3), {$theirs->id} (Tenant 4).")
        ->and(CurrentTenant::run(3, fn () => SmsTemplate::query()->find($long->id)->body))->toBe(str_repeat('a', 112));
});
