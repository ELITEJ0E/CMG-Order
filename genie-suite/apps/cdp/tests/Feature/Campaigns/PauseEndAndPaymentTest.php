<?php

use App\Billing\PaymentCheck;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CampaignStatus;
use App\Campaigns\SendBroadcast;
use App\Campaigns\SendCost;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDelivery;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\WarehouseMarts;

/*
| Pause, End and the payment check (CDP prototype v1.1, K2e). A Campaign paused mid-send holds what its sends still
| have queued, on every channel, until staff resume it; ended, the rest is skipped. Each send asks one payment check,
| with what it costs at most, before anything is given or sent.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->user = User::factory()->for($this->tenant)->create();
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8', 'cdp.whatsapp.gateway' => 'fake', 'cdp.whatsapp.fake.rate' => '38']);
    // 22:00 in Malaysia: inside the quiet hours, so the send's SMS wait in the queue until 08:00.
    $this->travelTo('2026-10-27T14:00:00Z');
    $this->segment = lapsingSegment();
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('21:00', '08:00', 20, 7), $this->user->id));
});

/**
 * A win-back Campaign's SMS to the lapsing Segment, started now.
 */
function startLapsingSend(): Broadcast
{
    $segment = test()->segment;

    $broadcast = CurrentTenant::run(3, function () use ($segment): Broadcast {
        $campaign = Campaign::query()->create(['name' => 'Come back', 'goal' => CampaignGoal::WinBack, 'created_by' => test()->user->id]);

        return $campaign->broadcasts()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
            'body' => 'Come back for 20% off.', 'text' => 'RM0 Hungry House: Come back for 20% off.', 'encoding' => 'ascii',
            'send_at' => now(), 'status' => BroadcastStatus::Scheduled, 'scheduled_by' => test()->user->id,
        ]);
    });
    SendBroadcast::start($broadcast);

    return CurrentTenant::run(3, fn () => $broadcast->refresh());
}

/**
 * @return array<string, int> Deliveries by status
 */
function smsStatuses(): array
{
    return CurrentTenant::run(3, fn () => SmsDelivery::query()->get()->countBy(fn (SmsDelivery $delivery): string => $delivery->status->value)->all());
}

test('a paused Campaign\'s queued messages wait, even past the quiet hours, and go out once it resumes', function () {
    [$aina, $ben] = [lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $campaign = CurrentTenant::run(3, fn () => startLapsingSend()->campaign()->sole());
    expect(smsStatuses())->toBe(['queued' => 2]);

    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->pause($this->user->id, $campaign));

    // Morning: the quiet hours end, but the Campaign is still paused.
    $this->travelTo('2026-10-28T01:00:00Z');
    Artisan::call('sms:release-held');
    expect(smsStatuses())->toBe(['queued' => 2])->and(app(FakeSmsGateway::class)->all())->toBe([]);

    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->resume($this->user->id, $campaign));

    expect(smsStatuses())->toBe(['sent' => 2])
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->sort()->values()->all())->toBe(collect([$aina->phone, $ben->phone])->sort()->values()->all());
});

test('a Campaign resumed inside the quiet hours sends nothing until they end', function () {
    lapsingMember($this->tenant);
    $campaign = CurrentTenant::run(3, fn () => startLapsingSend()->campaign()->sole());

    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->pause($this->user->id, $campaign));
    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->resume($this->user->id, $campaign));

    expect(smsStatuses())->toBe(['queued' => 1]);

    $this->travelTo('2026-10-28T01:00:00Z');
    Artisan::call('sms:release-held');
    expect(smsStatuses())->toBe(['sent' => 1]);
});

test('Pause and Resume toast the Campaign\'s name and how many messages wait, each with Undo (v1.1 pauseC)', function () {
    lapsingMember($this->tenant);
    lapsingMember($this->tenant);
    $campaign = CurrentTenant::run(3, fn () => startLapsingSend()->campaign()->sole());
    signInToTenant($this->tenant, ['marketer']);

    $this->post("/campaigns/{$campaign->id}/pause")->assertRedirect("/campaigns/{$campaign->id}")
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Come back paused. 2 queued messages are held until you resume.'
            && $toast['undo'] === "/campaigns/{$campaign->id}/resume?undo=1");

    $this->post("/campaigns/{$campaign->id}/resume")->assertRedirect("/campaigns/{$campaign->id}")
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Come back resumed. The 2 held messages are going out.'
            && $toast['undo'] === "/campaigns/{$campaign->id}/pause?undo=1");

    // Undo is silent, as v1.1's: it makes the move back with no toast of its own.
    $this->post("/campaigns/{$campaign->id}/pause?undo=1")->assertRedirect("/campaigns/{$campaign->id}")->assertSessionMissing('toast');
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused);
    $this->post("/campaigns/{$campaign->id}/resume?undo=1")->assertRedirect("/campaigns/{$campaign->id}")->assertSessionMissing('toast');
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Running);
});

test('an ended Campaign\'s queued messages are skipped as cancelled, and stay so past the quiet hours', function () {
    lapsingMember($this->tenant);
    lapsingMember($this->tenant);
    $campaign = CurrentTenant::run(3, fn () => startLapsingSend()->campaign()->sole());

    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->pause($this->user->id, $campaign));
    CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->end($this->user->id, $campaign));

    $this->travelTo('2026-10-28T01:00:00Z');
    Artisan::call('sms:release-held');

    expect(smsStatuses())->toBe(['skipped' => 2])
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->pluck('skip_reason')->unique()->all()))->toBe([SkipReason::Cancelled])
        ->and(app(FakeSmsGateway::class)->all())->toBe([]);
});

test('a send asks the payment check once, with what it costs at most, and a refusal sends and gives nothing', function () {
    lapsingMember($this->tenant);
    lapsingMember($this->tenant);
    $asked = [];
    app()->instance(PaymentCheck::class, new class($asked) implements PaymentCheck
    {
        /** @param  list<array{int, int}>  $asked */
        public function __construct(private array &$asked) {}

        public function allows(int $tenantId, int $sen): bool
        {
            $this->asked[] = [$tenantId, $sen];

            return false;
        }
    });

    $broadcast = startLapsingSend();

    // Two Members, one SMS part each, at 8 sen a part.
    expect($asked)->toBe([[3, 16]])
        ->and([$broadcast->status, $broadcast->failure, $broadcast->recipients])->toBe([BroadcastStatus::Failed, 'The send could not be paid for.', null])
        ->and(smsStatuses())->toBe([]);
});

test('a send costs at most its Members times the dearest of its channels', function () {
    $broadcast = new Broadcast(['text' => 'RM0 Hungry House: Come back for 20% off.', 'encoding' => 'ascii']);
    $cost = app(SendCost::class);

    $broadcast->channels = [MessageChannel::Push];
    expect($cost->atMost($broadcast, 100))->toBe(0);

    $broadcast->channels = [MessageChannel::Push, MessageChannel::Sms];
    expect($cost->atMost($broadcast, 100))->toBe(800);

    // WhatsApp's 38 sen is dearer than one SMS part.
    $broadcast->channels = [MessageChannel::Whatsapp, MessageChannel::Sms];
    expect($cost->atMost($broadcast, 100))->toBe(3800);
});
