<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Campaigns\SendBroadcast;
use App\Customer\Changes\ChangeLogEntry;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| Edit, Edit Next Message and Delete Draft (CDP prototype v1.1 `campaign.html`, `campaign-builder.html?edit=`; K6c): a
| launched Campaign with a send still to go opens in the builder at Review, its goal fixed and no Send Now; Save Changes
| puts the plan onto the Campaign and its next send, from which each repeat copies it, and sends already made stay as
| they were. A self-promote Campaign's changes apply at once. Only a draft is deleted.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
    lapsingMember($this->tenant);
});

function scheduledPlan(array $overrides = []): array
{
    return winBackPlan(['when' => 'later', 'send_on' => '2026-10-29', 'send_time' => '11:30', ...$overrides]);
}

/** @return list<Broadcast> */
function sendsOf(Campaign $campaign): array
{
    return CurrentTenant::run(3, fn (): array => Broadcast::query()->where('campaign_id', $campaign->id)->orderBy('send_at')->get()->all());
}

test('Edit opens a scheduled Campaign at Review, its next send in When, and Save Changes puts the plan onto it', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', scheduledPlan());
    $campaign = lastBuilt();

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('campaign.editable', true));
    $this->get("/campaigns/{$campaign->id}/build")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('draft', null)
        ->where('editing.id', $campaign->id)
        ->where('editing.nextAt', '2026-10-29T03:30:00+00:00')
        ->where('editing.offerFixed', false)
        ->where('plan.when', 'later')
        ->where('plan.send_on', '2026-10-29')
        ->where('plan.send_time', '11:30')
        ->where('plan.step', 9));
    // Edit Next Message opens the Message step.
    $this->get("/campaigns/{$campaign->id}/build?step=3")->assertInertia(fn ($page) => $page->where('plan.step', 3));

    $this->put("/campaigns/{$campaign->id}/plan", scheduledPlan(['name' => 'Come Back Soon', 'sms_body' => 'Hi {{first_name}}, a treat is waiting.', 'send_time' => '15:00']))
        ->assertRedirect("/campaigns/{$campaign->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Changes saved. They apply from the next send, 29 Oct 2026, 3:00pm.');

    [$send] = sendsOf($campaign);
    expect(lastBuilt()->name)->toBe('Come Back Soon')
        ->and(lastBuilt()->status)->toBe(CampaignStatus::Scheduled)
        ->and($send->body)->toBe('Hi {{first_name}}, a treat is waiting.')
        ->and($send->send_at->toIso8601String())->toBe('2026-10-29T07:00:00+00:00')
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'broadcast.update')->count()))->toBe(1)
        ->and(CurrentTenant::run(3, fn () => collect(ChangeLogEntry::query()->where('action', 'campaign.update')->latest('id')->first()?->details)
            ->contains(fn (array $detail): bool => $detail['field'] === 'name' && $detail['before'] === 'Win Back Lapsing Members' && $detail['after'] === 'Come Back Soon')))->toBeTrue();
});

test('an edit is checked whole, keeps its goal, and has no Send Now', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', scheduledPlan());
    $campaign = lastBuilt();

    $this->put("/campaigns/{$campaign->id}/plan", scheduledPlan(['name' => '', 'channels' => []]))
        ->assertSessionHasErrors(['name' => 'Add a campaign name.', 'channels' => 'Choose how members get it.']);
    $this->put("/campaigns/{$campaign->id}/plan", scheduledPlan(['goal' => 'regulars']))
        ->assertSessionHasErrors(['campaign' => 'A Campaign keeps its goal. To change it, duplicate the Campaign.']);
    $this->put("/campaigns/{$campaign->id}/plan", scheduledPlan(['when' => 'now']))
        ->assertSessionHasErrors(['when' => 'Choose when the next send goes out.']);

    expect(sendsOf($campaign)[0]->send_at->toIso8601String())->toBe('2026-10-29T03:30:00+00:00');
});

test('a repeating Campaign\'s edit applies from its next send, which each repeat then copies; the sends made stay', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', winBackPlan(['when' => 'repeat', 'send_on' => '2026-10-28', 'send_time' => '10:00', 'repeat' => 'weekly', 'ends_on' => '2026-11-30']));
    $campaign = lastBuilt();
    $this->travelTo('2026-10-28T02:01:00Z');
    SendBroadcast::start(sendsOf($campaign)[0]);
    // A day on, the session has lapsed.
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/campaigns/{$campaign->id}/build")->assertInertia(fn ($page) => $page
        ->where('editing.started', true)
        ->where('plan.when', 'repeat')
        ->where('plan.send_on', '2026-11-04'));

    $this->put("/campaigns/{$campaign->id}/plan", winBackPlan(['when' => 'repeat', 'send_on' => '2026-11-04', 'send_time' => '10:00', 'repeat' => 'weekly', 'ends_on' => '2026-11-30', 'sms_body' => 'Hi {{first_name}}, still missing you.']))
        ->assertSessionHasNoErrors();

    [$first, $next] = sendsOf($campaign);
    expect($first->status)->not->toBe(BroadcastStatus::Scheduled)
        ->and($first->body)->toBe('Hi {{first_name}}, we miss you. Come back this week!')
        ->and($next->status)->toBe(BroadcastStatus::Scheduled)
        ->and($next->body)->toBe('Hi {{first_name}}, still missing you.');

    $this->travelTo('2026-11-04T02:01:00Z');
    SendBroadcast::start($next->refresh());
    expect(sendsOf($campaign)[2]->body)->toBe('Hi {{first_name}}, still missing you.');
});

test('the voucher stays once a send has given it', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher();
    $other = makeVoucher(['name' => 'Another']);
    $plan = ['when' => 'repeat', 'send_on' => '2026-10-28', 'send_time' => '10:00', 'repeat' => 'weekly', 'ends_on' => '2026-11-30', 'voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by.'];
    $this->post('/campaigns/launch', winBackPlan($plan))->assertSessionHasNoErrors();
    $campaign = lastBuilt();
    $this->travelTo('2026-10-28T02:01:00Z');
    SendBroadcast::start(sendsOf($campaign)[0]);
    // A day on, the session has lapsed.
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/campaigns/{$campaign->id}/build")->assertInertia(fn ($page) => $page->where('editing.offerFixed', true));
    $this->put("/campaigns/{$campaign->id}/plan", winBackPlan([...$plan, 'send_on' => '2026-11-04', 'voucher_id' => $other->id]))
        ->assertSessionHasErrors(['voucher_id' => 'The voucher stays as it is once a message has given it.']);
});

test('a Campaign with no send left to go has nothing to edit', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', winBackPlan());
    $sent = lastBuilt();

    $this->get("/campaigns/{$sent->id}")->assertInertia(fn ($page) => $page->where('campaign.editable', false));
    $this->get("/campaigns/{$sent->id}/build")->assertRedirect("/campaigns/{$sent->id}");
    $this->put("/campaigns/{$sent->id}/plan", scheduledPlan())
        ->assertSessionHasErrors(['campaign' => 'This Campaign has nothing left to change. Its sends have gone out, or it has ended.']);
});

test('a self-promote Campaign\'s changes apply at once, and once started it keeps its first day', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher();
    $promo = ['name' => 'Sign-up Code Drop', 'goal' => 'sign_ups', 'segment_id' => null, 'channels' => [], 'when' => null, 'voucher_id' => $voucher->id,
        'places' => ['instagram'], 'starts_on' => '2026-10-27', 'ends_on' => '2026-11-27'];
    $this->post('/campaigns/launch', winBackPlan($promo));
    $campaign = lastBuilt();

    $this->put("/campaigns/{$campaign->id}/plan", winBackPlan([...$promo, 'places' => ['instagram', 'tiktok'], 'starts_on' => '2026-10-30', 'ends_on' => '2026-12-10', 'promotion_spend' => '450']))
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Changes to Sign-up Code Drop saved.');

    $saved = lastBuilt();
    expect($saved->places)->toBe(['instagram', 'tiktok'])
        ->and($saved->starts_on->toDateString())->toBe('2026-10-27')
        ->and($saved->ends_on->toDateString())->toBe('2026-12-10')
        ->and($saved->promotion_spend)->toBe('450.00')
        ->and($saved->status)->toBe(CampaignStatus::Running);
});

test('Delete Draft deletes a draft only, and the Change Log says so', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/drafts', winBackPlan(['name' => 'Half done']));
    $draft = lastBuilt();
    $this->post('/campaigns/launch', scheduledPlan());
    $scheduled = lastBuilt();

    $this->delete("/campaigns/{$scheduled->id}/draft")->assertSessionHasErrors(['campaign' => 'Only a draft can be deleted. End the Campaign instead.']);
    $this->delete("/campaigns/{$draft->id}/draft")
        ->assertRedirect('/campaigns')
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Half done deleted.');

    $this->get("/campaigns/{$draft->id}")->assertNotFound();
    expect(CurrentTenant::run(3, fn () => Campaign::query()->pluck('id')->all()))->toBe([$scheduled->id])
        ->and(CurrentTenant::run(3, fn () => Campaign::withTrashed()->find($draft->id)?->deleted_at))->not->toBeNull()
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'campaign.delete')->value('subject_name')))->toBe('Half done');
});

test('Edit and Delete Draft are for those who manage Campaigns', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', scheduledPlan());
    $campaign = lastBuilt();
    signInToTenant($this->tenant, ['analyst']);

    $this->get("/campaigns/{$campaign->id}/build")->assertForbidden();
    $this->put("/campaigns/{$campaign->id}/plan", scheduledPlan())->assertForbidden();
    $this->delete("/campaigns/{$campaign->id}/draft")->assertForbidden();
});
