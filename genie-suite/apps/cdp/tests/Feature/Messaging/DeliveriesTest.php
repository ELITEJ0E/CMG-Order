<?php

use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Messaging\DeliverSms;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessageFills;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Messaging\SmsDeliveryStatus;
use App\Customer\Messaging\SmsGateway;
use App\Customer\Messaging\SmsGateways;
use App\Customer\Messaging\SmsOtpSender;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpPurpose;
use App\Customer\Push\PushDevices;
use App\Http\Api\ApiProblem;
use App\Messaging\GatewayUnavailable;
use App\Messaging\OptOutLink;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

beforeEach(function () {
    // Noon in Malaysia, outside the default quiet hours (slice 10, D10).
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->text = SmsText::of('RM0 Hungry House: 20% off this weekend.');
});

/**
 * Uses a chain whose only gateway fails every request.
 */
function gatewaysDown(): void
{
    app()->instance(SmsGateways::class, new SmsGateways([new class implements SmsGateway
    {
        public function name(): string
        {
            return 'down';
        }

        public function ratePerPart(): string
        {
            return '8';
        }

        public function send(array $messages): array
        {
            throw new GatewayUnavailable('down');
        }
    }], Cache::store()));
}

/**
 * @return array<string, string> each Delivery's status, by Member ID
 */
function statusesByMember(int $tenantId = 3): array
{
    return CurrentTenant::run($tenantId, fn (): array => SmsDelivery::query()->whereNotNull('member_id')->get()
        ->mapWithKeys(fn (SmsDelivery $delivery): array => [$delivery->member_id => $delivery->status->value])->all());
}

function withdrawSms(Member $member): void
{
    (new MemberConsent)->forceFill([
        'tenant_id' => $member->tenant_id, 'member_id' => $member->id, 'channel' => Channel::Sms, 'granted' => false,
        'source' => ConsentSource::MiniProgram, 'recorded_at' => now(),
    ])->save();
}

test('a Broadcast is sent to its Members who consent to SMS at the send; the rest are skipped', function () {
    $consenting = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    $refused = Member::factory()->for($this->tenant)->withConsent(['sms' => false])->create();
    $silent = Member::factory()->for($this->tenant)->create();
    $withdrew = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['created_at' => now()->subDay()]);
    withdrawSms($withdrew);
    $deleted = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->anonymised()->create();
    // In the warehouse's Segment but not a Member here (the marts lag a hard delete), or another Tenant's: left out.
    $unknown = (string) Str::uuid();
    $theirs = Member::factory()->for($this->other)->withConsent(['sms' => true])->create();

    $queued = CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(7, $this->text, [$consenting->id, $refused->id, $silent->id, $withdrew->id, $deleted->id, $unknown, $theirs->id]));

    expect($queued)->toBe(5)
        ->and(statusesByMember())->toEqual([
            $consenting->id => 'sent', $refused->id => 'skipped', $silent->id => 'skipped', $withdrew->id => 'skipped', $deleted->id => 'skipped',
        ]);

    $sent = CurrentTenant::run(3, fn () => SmsDelivery::query()->where('member_id', $consenting->id)->first());
    expect([$sent->gateway, $sent->parts, $sent->rate, $sent->sent_at?->isToday()])->toBe(['fake', 1, '8.0000', true])
        ->and($sent->provider_message_id)->toStartWith('fake-')
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all())->toBe([$consenting->phone])
        // Staff's text, then the Member's own opt-out link (slice 9d); the message keeps staff's text.
        ->and(app(FakeSmsGateway::class)->all()[0]['text'])->toBe("RM0 Hungry House: 20% off this weekend.\nOpt out: https://gnie.my/o/{$consenting->opt_out_code}")
        ->and(CurrentTenant::run(3, fn () => $sent->message->text))->toBe('RM0 Hungry House: 20% off this weekend.');

    expect(CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->summaries([7, 8])))->toBe([
        7 => ['queued' => 0, 'sent' => 1, 'delivered' => 0, 'failed' => 0, 'skipped' => 4, 'capped' => 0, 'cost' => '8.00'],
        8 => ['queued' => 0, 'sent' => 0, 'delivered' => 0, 'failed' => 0, 'skipped' => 0, 'capped' => 0, 'cost' => '0.00'],
    ]);
});

test('a Broadcast handed over twice, or a job that runs twice, sends nothing twice', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    $deliveries = app(SmsDeliveries::class);

    CurrentTenant::run(3, fn () => $deliveries->broadcast(7, $this->text, [$member->id, $member->id]));
    $again = CurrentTenant::run(3, fn () => $deliveries->broadcast(7, $this->text, [$member->id]));
    $ids = CurrentTenant::run(3, fn () => SmsDelivery::query()->pluck('id')->all());
    (new DeliverSms(3, $ids))->handle(app(SmsGateways::class), app(MessagingSettings::class), app(MessageFills::class), app(PushDevices::class));

    expect($again)->toBe(0)
        ->and($ids)->toHaveCount(1)
        ->and(app(FakeSmsGateway::class)->all())->toHaveCount(1);
});

test('while no gateway takes a batch, it goes back to the queue, and fails on the last try', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    gatewaysDown();
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(7, $this->text, [$member->id]));
    $ids = CurrentTenant::run(3, fn () => SmsDelivery::query()->pluck('id')->all());

    expect(statusesByMember())->toBe([$member->id => 'queued']);

    $job = (new DeliverSms(3, $ids))->withFakeQueueInteractions();
    $job->handle(app(SmsGateways::class), app(MessagingSettings::class), app(MessageFills::class), app(PushDevices::class));
    $job->assertReleased(30);

    $last = (new DeliverSms(3, $ids))->withFakeQueueInteractions();
    $last->job->attempts = 6;
    $last->handle(app(SmsGateways::class), app(MessagingSettings::class), app(MessageFills::class), app(PushDevices::class));

    $delivery = CurrentTenant::run(3, fn () => SmsDelivery::query()->first());
    expect($delivery->status)->toBe(SmsDeliveryStatus::Failed)->and($delivery->failure)->toBe('No SMS gateway took the request.');
});

test('a test goes to the phone now, with its Member\'s opt-out link or a sample, and keeps only its last digits', function () {
    $account = Member::factory()->for($this->tenant)->create(['phone' => '60123456789']);
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->test($account->phone, $this->text, 42, $account->opt_out_code));
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->test('60111111111', $this->text, 42));

    expect(collect(app(FakeSmsGateway::class)->all())->pluck('text', 'phone')->all())->toEqual([
        '60111111111' => 'RM0 Hungry House: 20% off this weekend.'.OptOutLink::sample(),
        '60123456789' => "RM0 Hungry House: 20% off this weekend.\nOpt out: https://gnie.my/o/{$account->opt_out_code}",
    ]);

    $test = CurrentTenant::run(3, fn () => SmsDelivery::query()->with('message')->oldest('id')->first());
    expect([$test->status, $test->sent_to, $test->member_id, $test->message->test_by, $test->message->broadcast_id])
        ->toBe([SmsDeliveryStatus::Sent, '••• 6789', null, 42, null]);
});

test('a test no gateway takes is recorded as failed and reported', function () {
    gatewaysDown();

    expect(fn () => CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->test('60123456789', $this->text, 42)))
        ->toThrow(TestNotSent::class, 'No SMS gateway took the request.')
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->first()->status))->toBe(SmsDeliveryStatus::Failed);
});

test('iSMS delivery reports need the token, mark Deliveries delivered or failed, and never move one back', function () {
    config(['cdp.sms.isms.webhook_token' => 'report-secret']);
    $members = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->count(2)->create();
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(7, $this->text, $members->modelKeys()));
    // As if iSMS had sent them.
    [$first, $second] = CurrentTenant::run(3, fn () => SmsDelivery::query()->orderBy('id')->get()->all());
    CurrentTenant::run(3, function () use ($first, $second) {
        $first->forceFill(['gateway' => 'isms', 'provider_message_id' => 'MT1'])->save();
        $second->forceFill(['gateway' => 'isms', 'provider_message_id' => 'MT2'])->save();
    });

    $this->get('/webhooks/sms/isms/status?trx_id=MT1&dn_status=DELIVERED')->assertNotFound();
    $this->get('/webhooks/sms/isms/status?token=wrong&trx_id=MT1&dn_status=DELIVERED')->assertNotFound();

    $this->get('/webhooks/sms/isms/status?token=report-secret&msisdn=60123456789&trx_id=MT1&dn_status=DELIVERED')->assertOk()->assertSee('OK');
    $this->get('/webhooks/sms/isms/status?token=report-secret&trx_id=MT2&dn_status=UNDELIVERED')->assertOk();
    $this->get('/webhooks/sms/isms/status?token=report-secret&trx_id=MT1&dn_status=UNDELIVERED')->assertOk();
    $this->get('/webhooks/sms/isms/status?token=report-secret&trx_id=MT9&dn_status=DELIVERED')->assertOk();

    expect(statusesByMember())->toEqual([$first->member_id => 'delivered', $second->member_id => 'failed']);
});

test('a one-time code goes through the gateways without RM0, or is refused as unavailable', function () {
    $challenge = new OtpChallenge(['tenant_id' => 3, 'purpose' => OtpPurpose::SignIn]);
    $challenge->id = (string) Str::uuid();

    CurrentTenant::run(3, fn () => app(SmsOtpSender::class)->send('60123456789', '123456', $challenge));

    expect(app(FakeSmsGateway::class)->all()[0]['text'])->toBe('Your verification code is 123456. It expires in 5 minutes. Never share it.');

    gatewaysDown();
    expect(fn () => app(SmsOtpSender::class)->send('60123456789', '123456', $challenge))
        ->toThrow(fn (ApiProblem $problem) => expect([$problem->status, $problem->errorCode])->toBe([503, 'service_unavailable']));
});
