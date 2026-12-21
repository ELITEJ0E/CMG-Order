<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\Whatsapp\WhatsappTemplates;
use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\Outreach;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\Offer;
use App\Customer\Offers\Offers;
use App\Customer\Whatsapp\WhatsappDeliveries;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\GatewayUnavailable;
use App\Messaging\MessageChannel;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\TemplateSubmission;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Messaging\Whatsapp\WhatsappText;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;

/*
| WhatsApp as a channel (prototype v1.1, K2b): each Member's own values in the approved template, paid for once
| delivered, kept to Meta's daily limit, and handed on to the send's next channel when WhatsApp cannot reach them.
*/

beforeEach(function () {
    fakeGeniePos();
    // Noon in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-11-02T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config([
        'cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8',
        'cdp.whatsapp.gateway' => 'fake', 'cdp.whatsapp.fake.rate' => '38', 'cdp.whatsapp.fake.daily_limit' => 10000,
        'cdp.whatsapp.fake.review_seconds' => 0, 'cdp.whatsapp.fake.report_seconds' => 0,
    ]);
});

/**
 * A Member by their phone: the fake Meta answers by its last digits.
 *
 * @param  array<string, bool>  $consent
 */
function waMember(string $phone, array $consent = ['whatsapp' => true], ?string $firstName = null): Member
{
    return Member::factory()->for(test()->tenant)->withConsent($consent)->create(['phone' => $phone, 'first_name' => $firstName]);
}

function teaTimeContent(): TemplateContent
{
    return new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}, you have {{points_balance}} points. *{{voucher_name}}* is yours until {{voucher_expiry}}.', HeaderType::Text, 'Tea time', footer: 'Hungry House Malaysia');
}

function teaTimeText(?int $offerIssueId = null): WhatsappText
{
    return new WhatsappText(11, 'tea_time', TemplateLanguage::English, teaTimeContent(), [
        'first_name' => new Fill(FillSource::FirstName, 'there'),
        'points_balance' => new Fill(FillSource::PointsBalance, '0'),
        'voucher_name' => new Fill(FillSource::VoucherName, 'your treat'),
        'voucher_expiry' => new Fill(FillSource::VoucherExpiry, 'soon'),
    ], $offerIssueId);
}

/**
 * Sends one Broadcast on its channels, in the order the Tenant's rules give.
 *
 * @param  list<Member>  $members
 * @param  list<MessageChannel>  $channels
 */
function sendWhatsapp(array $members, array $channels = [MessageChannel::Whatsapp], int $broadcastId = 7, ?WhatsappText $text = null): void
{
    $order = CurrentTenant::run(3, fn () => MessageChannel::ordered(app(MessagingSettings::class)->rules()->channelOrder, $channels));

    CurrentTenant::run(3, fn () => app(BroadcastMessages::class)->send(
        $broadcastId,
        array_map(fn (MessageChannel $channel): WhatsappText|SmsText => $channel === MessageChannel::Whatsapp ? ($text ?? teaTimeText()) : SmsText::of('RM0 Hungry House: a treat is waiting.'), $order),
        array_map(fn (Member $member): string => $member->id, $members),
    ));
}

/**
 * @return array<string, array{0: string, 1: string|null, 2: bool}> each Member's WhatsApp status, why it failed or was skipped, and whether it was handed on
 */
function whatsappOutcomes(): array
{
    return CurrentTenant::run(3, fn () => WhatsappDelivery::query()->with('member')->orderBy('id')->get()->mapWithKeys(fn (WhatsappDelivery $delivery): array => [
        $delivery->member->phone => [$delivery->status->value, $delivery->failure_reason?->value ?? $delivery->skip_reason?->value, $delivery->handed_on],
    ])->all());
}

/**
 * @return array<string, mixed>|null
 */
function whatsappSummary(int $broadcastId = 7): ?array
{
    return CurrentTenant::run(3, fn () => app(WhatsappDeliveries::class)->summaries([$broadcastId])[$broadcastId]);
}

test('each consenting Member gets the template with their own values, or the fallbacks, and pays only once delivered', function () {
    $aisyah = waMember('60123456781', firstName: 'Aisyah');
    $nameless = waMember('60123456782');
    CurrentTenant::run(3, fn () => MemberPoints::query()->create(['member_id' => $aisyah->id, 'balance' => 1250]));
    $issue = CurrentTenant::run(3, fn (): int => app(Offers::class)->give(Offer::voucher(makeVoucher(['name' => 'Free teh tarik'])->id), [$aisyah->id], IssueSource::automationRun(1, 'Tea time')));

    sendWhatsapp([$aisyah, $nameless], text: teaTimeText($issue));

    expect(collect(app(FakeWhatsappGateway::class)->all())->sortBy('phone')->map(fn (array $message): array => [$message['phone'], $message['template'], $message['text']])->values()->all())->toBe([
        ['60123456781', 'tea_time', "Tea time\n\nHi Aisyah, you have 1,250 points. *Free teh tarik* is yours until 31 Dec.\n\nHungry House Malaysia"],
        ['60123456782', 'tea_time', "Tea time\n\nHi there, you have 0 points. *your treat* is yours until soon.\n\nHungry House Malaysia"],
    ])
        ->and(whatsappOutcomes())->toBe(['60123456781' => ['delivered', null, false], '60123456782' => ['delivered', null, false]])
        ->and(whatsappSummary())->toMatchArray(['queued' => 0, 'sent' => 0, 'delivered' => 2, 'failed' => 0, 'cost' => '76.00'])
        // The message keeps the version as it was sent, and sending again queues no Member twice.
        ->and(CurrentTenant::run(3, fn () => WhatsappMessage::query()->sole()->templateContent()->toArray()))->toEqual(teaTimeContent()->toArray());

    sendWhatsapp([$aisyah, $nameless], text: teaTimeText($issue));

    expect(app(FakeWhatsappGateway::class)->all())->toHaveCount(2);
});

test('a Member WhatsApp cannot reach is handed to the send\'s next channel; one Meta refuses for another reason is not', function () {
    $noConsent = waMember('60123456781', ['sms' => true]);
    $notOnWhatsapp = waMember('60123456780', ['whatsapp' => true, 'sms' => true]);
    $wrongNumber = waMember('60123456799', ['whatsapp' => true, 'sms' => true]);
    $marketingLimit = waMember('60123456798', ['whatsapp' => true, 'sms' => true]);
    $reached = waMember('60123456783', ['whatsapp' => true, 'sms' => true]);

    sendWhatsapp([$noConsent, $notOnWhatsapp, $wrongNumber, $marketingLimit, $reached], [MessageChannel::Sms, MessageChannel::Whatsapp]);

    expect(whatsappOutcomes())->toBe([
        '60123456781' => ['skipped', 'no_consent', true],
        '60123456780' => ['failed', 'not_on_whatsapp', true],
        '60123456799' => ['failed', 'wrong_number', false],
        '60123456798' => ['failed', 'marketing_limit', false],
        '60123456783' => ['delivered', null, false],
    ])
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->sort()->values()->all())->toBe(['60123456780', '60123456781'])
        ->and(whatsappSummary())->toMatchArray([
            'delivered' => 1, 'failed' => 3, 'skipped' => 1, 'handed_on' => 2, 'cost' => '38.00',
            'failures' => ['marketing_limit' => 1, 'not_on_whatsapp' => 1, 'wrong_number' => 1, 'other' => 0],
        ]);
});

test('past the account\'s daily limit a send waits until the oldest message counted is a day old', function () {
    config(['cdp.whatsapp.fake.daily_limit' => 2]);
    $members = [waMember('60123456781'), waMember('60123456782'), waMember('60123456783')];

    sendWhatsapp($members);

    expect(array_column(whatsappOutcomes(), 0))->toBe(['delivered', 'delivered', 'queued'])
        ->and(whatsappSummary())->toMatchArray(['queued' => 1, 'held' => 1, 'delivered' => 2])
        ->and(CurrentTenant::run(3, fn () => WhatsappDelivery::query()->where('status', 'queued')->sole()->held_until->toIso8601String()))->toBe('2026-11-03T04:00:00+00:00');

    $this->travelTo('2026-11-03T03:59:00Z');
    $this->artisan('whatsapp:release-held')->assertSuccessful();
    expect(array_column(whatsappOutcomes(), 0))->toBe(['delivered', 'delivered', 'queued']);

    $this->travelTo('2026-11-03T04:01:00Z');
    $this->artisan('whatsapp:release-held')->assertSuccessful();
    expect(array_column(whatsappOutcomes(), 0))->toBe(['delivered', 'delivered', 'delivered'])
        ->and(app(FakeWhatsappGateway::class)->all())->toHaveCount(3);
});

test('WhatsApp waits out the quiet hours and counts toward the frequency cap with SMS and push', function () {
    messagingRules();
    $member = waMember('60123456781', ['whatsapp' => true, 'sms' => true]);
    // 11 pm in Malaysia.
    $this->travelTo('2026-11-02T15:00:00Z');

    sendWhatsapp([$member], broadcastId: 6);
    expect(array_column(whatsappOutcomes(), 0))->toBe(['queued']);

    $this->travelTo('2026-11-03T01:01:00Z');
    $this->artisan('whatsapp:release-held')->assertSuccessful();
    sendWhatsapp([$member], [MessageChannel::Sms], 8);

    expect(array_column(whatsappOutcomes(), 0))->toBe(['delivered'])
        ->and(app(FakeSmsGateway::class)->all())->toBe([])
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->sole()->skip_reason?->value))->toBe('capped');
});

test('when the provider cannot be reached the batch goes back to the queue, and a worker that stopped mid-send fails it', function () {
    app()->instance(WhatsappGateway::class, new class implements WhatsappGateway
    {
        public function name(): string
        {
            return 'down';
        }

        public function ratePerMessage(): string
        {
            return '38';
        }

        public function dailyLimit(int $tenantId): int
        {
            return 10000;
        }

        public function submitTemplate(TemplateSubmission $submission): string
        {
            throw new GatewayUnavailable('Connection refused.');
        }

        public function send(int $tenantId, array $messages): array
        {
            throw new GatewayUnavailable('Connection refused.');
        }
    });
    $member = waMember('60123456781');

    sendWhatsapp([$member]);
    expect(whatsappOutcomes())->toBe(['60123456781' => ['queued', null, false]]);

    CurrentTenant::run(3, fn () => WhatsappDelivery::query()->update(['status' => 'sending', 'claimed_at' => now()->subHours(2)]));
    $this->artisan('whatsapp:fail-stuck')->assertSuccessful();

    expect(whatsappOutcomes())->toBe(['60123456781' => ['failed', 'other', false]]);
});

test('a Broadcast sends the approved version pinned at its review, and refuses one with a blank nothing fills', function () {
    $staff = User::factory()->for($this->tenant)->create();
    $template = CurrentTenant::run(3, fn () => app(WhatsappTemplates::class)->create($staff->id, 'Tea time', TemplateLanguage::English, new TemplateContent(
        TemplateCategory::Marketing, 'Hi {{first_name}}, tea time is better with a treat.', HeaderType::None,
    ), submit: true));
    $version = CurrentTenant::run(3, fn () => $template->refresh()->sendable);
    $broadcast = fn (array $fills): Broadcast => (new Broadcast)->forceFill([
        'id' => 21, 'tenant_id' => 3, 'channels' => [MessageChannel::Whatsapp], 'whatsapp_template_id' => $template->id,
        'whatsapp_template_version_id' => $version->id, 'fills' => $fills,
    ]);

    expect(fn () => CurrentTenant::run(3, fn () => Outreach::whatsapp($broadcast([]))))
        ->toThrow(CannotSendBroadcast::class, 'Choose what fills {{first_name}} in the WhatsApp template.');

    $member = waMember('60123456781', firstName: 'Mei Ling');
    CurrentTenant::run(3, fn () => app(Outreach::class)->deliver($broadcast(['first_name' => ['source' => 'first_name', 'fallback' => 'there']]), [$member->id], null));

    expect(collect(app(FakeWhatsappGateway::class)->all())->pluck('text')->all())->toBe(['Hi Mei Ling, tea time is better with a treat.'])
        ->and(CurrentTenant::run(3, fn () => WhatsappMessage::query()->sole()->only(['broadcast_id', 'template_version_id', 'template_name'])))
        ->toBe(['broadcast_id' => 21, 'template_version_id' => $version->id, 'template_name' => 'tea_time']);
});
