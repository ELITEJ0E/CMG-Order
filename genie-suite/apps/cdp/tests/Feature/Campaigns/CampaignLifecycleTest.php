<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\AdvanceCampaigns;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\DispatchBroadcasts;
use App\Campaigns\Repeat;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Messaging\FakeSmsGateway;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Tests\Support\WarehouseMarts;

/*
| A Campaign's goal, timing and state (prototype v1.1, K1): Draft, Scheduled and Running follow its sends; Paused and
| Ended are staff's or the clock's; a repeating Campaign schedules its next send as each starts.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
    WarehouseMarts::refresh('2026-10-26');
    $this->segment = lapsingSegment();
    lapsingMember($this->tenant);
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

function stateOf(Campaign $campaign): CampaignStatus
{
    return CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($campaign->id)->status);
}

/**
 * @return list<array{0: string, 1: array<string, array{0: mixed, 1: mixed}>}>
 */
function campaignMoves(): array
{
    return CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->where('action', 'like', 'campaign.%')
        ->whereNot('action', 'campaign.create')->orderBy('id')->get()
        ->map(fn (ChangeLogEntry $entry): array => [$entry->action, collect($entry->details)->mapWithKeys(fn (array $detail): array => [$detail['field'] => [$detail['before'], $detail['after']]])->all()])
        ->all());
}

/**
 * A Campaign as the builder saves it (K5), with one scheduled send.
 *
 * @param  array<string, mixed>  $attributes
 */
function campaignWithSend(Segment $segment, int $userId, array $attributes = [], string $sendAt = '2026-10-27T04:00:00Z'): Campaign
{
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Win back', 'goal' => CampaignGoal::WinBack, 'timing' => CampaignTiming::Once, 'status' => CampaignStatus::Scheduled,
        'created_by' => $userId, ...$attributes,
    ]));
    laterSend($campaign, $segment, $sendAt);

    return $campaign;
}

function laterSend(Campaign $campaign, Segment $segment, string $sendAt): Broadcast
{
    return CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
        'body' => '{brand}: hi', 'text' => 'RM0 Hungry House: hi', 'encoding' => 'ascii', 'send_at' => $sendAt,
        'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $campaign->created_by,
    ]));
}

test('a Campaign saved as a draft is a Draft; its first send makes it Scheduled, then Running, and it ends 14 days after its last send', function () {
    $this->post('/campaigns/drafts', winBackPlan())->assertSessionHasNoErrors();
    $saved = lastBuilt();
    expect([$saved->status, $saved->goal])->toBe([CampaignStatus::Draft, CampaignGoal::WinBack]);

    $this->post("/campaigns/{$saved->id}/launch", winBackPlan(['when' => 'later', 'send_on' => '2026-10-27', 'send_time' => '12:00']))->assertSessionHasNoErrors();
    expect(stateOf($saved))->toBe(CampaignStatus::Scheduled);

    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(stateOf($saved))->toBe(CampaignStatus::Running)
        ->and(app(FakeSmsGateway::class)->all())->toHaveCount(1);

    // Still within the 14 days its orders are credited in (ADR-045).
    $this->travelTo('2026-11-10T03:59:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    expect(stateOf($saved))->toBe(CampaignStatus::Running);

    $this->travelTo('2026-11-10T05:00:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    $ended = CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($saved->id));
    expect([$ended->status, $ended->ended_at?->toIso8601String()])->toBe([CampaignStatus::Ended, '2026-11-10T04:00:00+00:00']);
});

test('an announcement ends as soon as its last send is out, since it is judged on delivery alone', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id, ['name' => 'New menu', 'goal' => CampaignGoal::Announcement]);

    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Running);

    $this->travelTo('2026-10-27T05:00:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    $ended = CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($campaign->id));
    expect([$ended->status, $ended->ended_at?->toIso8601String()])->toBe([CampaignStatus::Ended, '2026-10-27T04:00:00+00:00']);
});

test('Cancel takes a scheduled Campaign back to a draft, its send cancelled; once a send has gone out it cannot', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id, [], '2026-10-28T04:00:00Z');

    $this->post("/campaigns/{$campaign->id}/cancel")->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Send cancelled. The campaign is under Drafts.'
        && $toast['view'] === ['href' => '/campaigns', 'label' => 'All Campaigns']);
    expect(stateOf($campaign))->toBe(CampaignStatus::Draft)
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->sole()->status))->toBe(BroadcastStatus::Cancelled)
        ->and(campaignMoves())->toBe([['campaign.cancel', ['status' => ['scheduled', 'draft']]]]);

    $running = campaignWithSend($this->segment, $this->user->id);
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    $this->post("/campaigns/{$running->id}/cancel")->assertSessionHas('error', 'Only a scheduled Campaign that has sent nothing can be cancelled.');
    expect(stateOf($running))->toBe(CampaignStatus::Running);
});

test('a paused Campaign sends nothing; resumed, the send that was due goes out', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id);
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    laterSend($campaign, $this->segment, '2026-10-28T04:00:00Z');

    $this->post("/campaigns/{$campaign->id}/pause")->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Win back paused. No new sends until you resume.'
        && $toast['undo'] === "/campaigns/{$campaign->id}/resume?undo=1");
    $this->post("/campaigns/{$campaign->id}/pause")->assertSessionHas('error', 'Only a running Campaign can be paused.');

    $this->travelTo('2026-10-28T05:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(app(FakeSmsGateway::class)->all())->toHaveCount(1)
        ->and(stateOf($campaign))->toBe(CampaignStatus::Paused);

    // The clock never ends a paused Campaign that sends messages: staff resume or end it.
    $this->travelTo('2026-12-01T05:00:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Paused);

    // The sign-in has long expired.
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/campaigns/{$campaign->id}/resume")->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Win back resumed'
        && $toast['undo'] === "/campaigns/{$campaign->id}/pause?undo=1");
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Running)
        ->and(app(FakeSmsGateway::class)->all())->toHaveCount(2)
        ->and(campaignMoves())->toBe([
            ['campaign.pause', ['status' => ['running', 'paused']]],
            ['campaign.resume', ['status' => ['paused', 'running']]],
        ]);
});

test('End cancels what is still scheduled; an ended Campaign cannot be resumed', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id);
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    $later = laterSend($campaign, $this->segment, '2026-10-30T04:00:00Z');

    $this->post("/campaigns/{$campaign->id}/end")->assertSessionHas('status');
    $ended = CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($campaign->id));
    expect([$ended->status, $ended->ended_at?->toIso8601String()])->toBe([CampaignStatus::Ended, '2026-10-27T04:00:00+00:00'])
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->findOrFail($later->id)->status))->toBe(BroadcastStatus::Cancelled);

    $this->post("/campaigns/{$campaign->id}/resume")->assertSessionHas('error', 'Only a paused Campaign can be resumed.');
    expect(campaignMoves())->toBe([['campaign.end', ['status' => ['running', 'ended']]]]);
});

test('a failed send with nothing else sent or scheduled puts the Campaign back to a draft', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id);
    CurrentTenant::run(3, fn () => Segment::query()->findOrFail($this->segment->id)->forceFill(['archived_at' => now()])->save());

    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();

    expect(CurrentTenant::run(3, fn () => Broadcast::query()->sole()->status))->toBe(BroadcastStatus::Failed)
        ->and(stateOf($campaign))->toBe(CampaignStatus::Draft);
});

test('a repeating Campaign schedules its next send as each starts, at the same day and time, up to its last day', function () {
    // Tuesday 27 Oct, 12:00 in Malaysia, weekly until Tuesday 10 Nov.
    $campaign = campaignWithSend($this->segment, $this->user->id, ['timing' => CampaignTiming::Repeating, 'repeat' => Repeat::Weekly, 'ends_on' => '2026-11-10']);
    $sends = fn (): array => CurrentTenant::run(3, fn (): array => Broadcast::query()->orderBy('id')->get()
        ->map(fn (Broadcast $broadcast): array => [$broadcast->send_at->toIso8601String(), $broadcast->status->value])->all());

    foreach (['2026-10-27T04:00:00Z', '2026-11-03T04:00:00Z', '2026-11-10T04:00:00Z'] as $at) {
        $this->travelTo($at);
        $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    }

    expect($sends())->toBe([
        ['2026-10-27T04:00:00+00:00', 'sent'],
        ['2026-11-03T04:00:00+00:00', 'sent'],
        ['2026-11-10T04:00:00+00:00', 'sent'],
    ])->and(stateOf($campaign))->toBe(CampaignStatus::Running);
});

test('a repeating Campaign resumed after a long pause sends the one that was due, then goes on from the next date, skipping those it missed', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id, ['timing' => CampaignTiming::Repeating, 'repeat' => Repeat::Weekly, 'ends_on' => '2026-12-31']);
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    $this->post("/campaigns/{$campaign->id}/pause");

    // Three weeks on, a Wednesday.
    $this->travelTo('2026-11-18T02:00:00Z');
    // The sign-in has long expired.
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/campaigns/{$campaign->id}/resume")->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Win back resumed'
        && $toast['undo'] === "/campaigns/{$campaign->id}/pause?undo=1");
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();

    expect(CurrentTenant::run(3, fn (): array => Broadcast::query()->orderBy('id')->get()
        ->map(fn (Broadcast $broadcast): array => [$broadcast->send_at->toIso8601String(), $broadcast->status->value])->all()))->toBe([
            ['2026-10-27T04:00:00+00:00', 'sent'],
            ['2026-11-03T04:00:00+00:00', 'sent'],
            ['2026-11-24T04:00:00+00:00', 'scheduled'],
        ]);
});

test('a self-promote Campaign runs from its first day to its last, by the Malaysian day', function () {
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Sign up at the counter', 'goal' => CampaignGoal::SignUps, 'timing' => CampaignTiming::SelfPromote,
        'status' => CampaignStatus::Scheduled, 'starts_on' => '2026-10-28', 'ends_on' => '2026-11-03', 'created_by' => $this->user->id,
    ]));

    // 23:59 on the 27th in Malaysia.
    $this->travelTo('2026-10-27T15:59:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Scheduled);

    $this->travelTo('2026-10-27T16:00:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Running);

    $this->travelTo('2026-11-03T15:59:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    expect(stateOf($campaign))->toBe(CampaignStatus::Running);

    $this->travelTo('2026-11-03T16:00:00Z');
    $this->artisan(AdvanceCampaigns::class)->assertSuccessful();
    $ended = CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($campaign->id));
    expect([$ended->status, $ended->ended_at?->toIso8601String()])->toBe([CampaignStatus::Ended, '2026-11-03T16:00:00+00:00']);
});

test('a repeating Campaign needs its repeat, and only it has one', function () {
    expect(fn () => CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Weekly', 'timing' => CampaignTiming::Repeating, 'created_by' => $this->user->id,
    ])))->toThrow(QueryException::class);
    expect(fn () => CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Once', 'timing' => CampaignTiming::Once, 'repeat' => Repeat::Weekly, 'created_by' => $this->user->id,
    ])))->toThrow(QueryException::class);
});

test('support and analysts cannot pause, resume, end or cancel a Campaign', function () {
    $campaign = campaignWithSend($this->segment, $this->user->id);
    signInToTenant($this->tenant, ['analyst']);

    foreach (['pause', 'resume', 'end', 'cancel'] as $move) {
        $this->post("/campaigns/{$campaign->id}/{$move}")->assertForbidden();
    }

    expect(stateOf($campaign))->toBe(CampaignStatus::Scheduled);
});
