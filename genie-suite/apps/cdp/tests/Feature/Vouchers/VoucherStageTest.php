<?php

use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\VoucherCarriers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Referrals\ReferralRules;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStages;
use App\Customer\Vouchers\VoucherStatus;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| A Voucher's stage (HITL 104; prototype v1.1 `voucher-data.js` `statusOf`): an active Voucher is Ready, Scheduled or
| Running by its first day, its issues and what gives it, which the CDP's Campaigns and Automations tell it through
| VoucherCarriers (ADR-025). Its page names them in its links row and its Campaigns tab.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 10:00 on 27 Oct in Malaysia.
    $this->travelTo('2026-10-27T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

function voucherStageKey(Voucher $voucher): string
{
    return CurrentTenant::run(3, fn (): string => app(VoucherStages::class)->one(Voucher::query()->findOrFail($voucher->id))->key);
}

/**
 * A Campaign launched with the Voucher, in the state given.
 *
 * @param  array<string, mixed>  $attributes
 */
function carrierCampaign(Voucher $voucher, CampaignStatus $status, array $attributes = []): Campaign
{
    return CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Win back', 'timing' => CampaignTiming::Once, 'status' => $status, 'offer' => 'voucher', 'voucher_id' => $voucher->id,
        'created_by' => test()->user->id, ...$attributes,
    ]));
}

/**
 * One of the Campaign's sends to the Lapsing Segment: scheduled, or sent with the Offer Issue it gave.
 *
 * @param  array<string, mixed>  $attributes
 */
function carrierSend(Campaign $campaign, string $sendAt, array $attributes = []): Broadcast
{
    $segment = CurrentTenant::run(3, fn () => Segment::query()->where('prebuilt_key', 'lapsing')->first()) ?? lapsingSegment();

    return CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
        'body' => '{brand}: hi', 'text' => 'RM0 Hungry House: hi', 'encoding' => 'ascii', 'send_at' => $sendAt,
        'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $campaign->created_by, ...$attributes,
    ]));
}

test('an active Voucher that has started, was never issued and nothing gives is Ready; one whose first day is to come is Scheduled; a draft stays a Draft', function () {
    $ready = makeVoucher(['name' => 'Ready']);
    $later = makeVoucher(['name' => 'Later', 'valid_from' => '2026-11-01']);
    $draft = makeVoucher(['name' => 'Draft', 'status' => VoucherStatus::Draft]);

    expect(voucherStageKey($ready))->toBe('ready')
        ->and(voucherStageKey($later))->toBe('scheduled')
        ->and(voucherStageKey($draft))->toBe('draft');

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($rows) => collect($rows)->sortBy('name')->mapWithKeys(fn ($row) => [$row['name'] => $row['stage']])->all() === [
            'Draft' => ['key' => 'draft', 'startsOn' => null, 'campaign' => null],
            'Later' => ['key' => 'scheduled', 'startsOn' => '2026-11-01', 'campaign' => null],
            'Ready' => ['key' => 'ready', 'startsOn' => null, 'campaign' => null],
        ]));
});

test('a Direct to Wallet Voucher is never Ready: Running from its first day, copies made or not, and Scheduled before it (ADR-049)', function () {
    $running = makeVoucher(['name' => 'Running', 'distribution' => 'wallet']);
    $later = makeVoucher(['name' => 'Later', 'distribution' => 'wallet', 'validity' => 'until_paused', 'valid_from' => '2026-11-01', 'valid_until' => null]);

    expect(voucherStageKey($running))->toBe('running')
        ->and(voucherStageKey($later))->toBe('scheduled');

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($rows) => collect($rows)->sortBy('name')->mapWithKeys(fn ($row) => [$row['name'] => [$row['stage'], $row['givenThrough'], $row['distribution']]])->all() === [
            'Later' => [['key' => 'scheduled', 'startsOn' => '2026-11-01', 'campaign' => null], ['wallet'], 'wallet'],
            'Running' => [['key' => 'running', 'startsOn' => null, 'campaign' => null], ['wallet'], 'wallet'],
        ]));
});

test('a Voucher that started in the past and was issued is Running, whatever gives it now', function () {
    $voucher = makeVoucher();
    issueVoucher($voucher, Member::factory()->for($this->tenant)->create());
    CurrentTenant::run(3, fn () => $voucher->forceFill(['first_issued_at' => '2026-10-01T02:00:00Z'])->save());

    expect(voucherStageKey($voucher))->toBe('running');

    // A new Campaign scheduled with it later does not take it back to Scheduled.
    carrierSend(carrierCampaign($voucher, CampaignStatus::Scheduled), '2026-11-05T04:00:00Z');
    expect(voucherStageKey($voucher))->toBe('running');
});

test('a Campaign that has not sent yet makes it Scheduled from its first send; once it sends, Running; a draft Campaign carries nothing', function () {
    $voucher = makeVoucher();
    $draft = carrierCampaign($voucher, CampaignStatus::Draft, ['name' => 'Still a draft']);
    carrierSend($draft, '2026-10-28T04:00:00Z');
    expect(voucherStageKey($voucher))->toBe('ready');

    $campaign = carrierCampaign($voucher, CampaignStatus::Scheduled, ['name' => 'November treat']);
    // 1 Nov 20:00 UTC is 2 Nov in Malaysia; the follow-up does not start it.
    carrierSend($campaign, '2026-11-01T20:00:00Z');
    carrierSend($campaign, '2026-11-10T04:00:00Z');
    carrierSend($campaign, '2026-10-30T04:00:00Z', ['follow_up' => 'not_ordered']);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page->where('vouchers.0.stage', ['key' => 'scheduled', 'startsOn' => '2026-11-02', 'campaign' => 'November treat']));

    // It sends: a running Campaign gives it now.
    CurrentTenant::run(3, fn () => $campaign->forceFill(['status' => CampaignStatus::Running])->save());
    expect(voucherStageKey($voucher))->toBe('running');

    // Paused, the Campaign still carries it; ended, it no longer does, and the Voucher, never issued, is Ready again.
    CurrentTenant::run(3, fn () => $campaign->forceFill(['status' => CampaignStatus::Paused])->save());
    expect(voucherStageKey($voucher))->toBe('running');
    CurrentTenant::run(3, fn () => $campaign->forceFill(['status' => CampaignStatus::Ended, 'ended_at' => now()])->save());
    expect(voucherStageKey($voucher))->toBe('ready');
});

test('a self-promote Campaign that has not started makes it Scheduled from its first day', function () {
    $voucher = makeVoucher();
    carrierCampaign($voucher, CampaignStatus::Scheduled, ['name' => 'Share the code', 'timing' => CampaignTiming::SelfPromote, 'starts_on' => '2026-11-15', 'ends_on' => '2026-11-30']);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page->where('vouchers.0.stage', ['key' => 'scheduled', 'startsOn' => '2026-11-15', 'campaign' => 'Share the code']));
});

test('an Automation that is on gives it now: Running; switched off, it is Ready again', function () {
    $voucher = makeVoucher();
    $automation = automation('birthday', ['voucher_id' => $voucher->id]);
    expect(voucherStageKey($voucher))->toBe('running');

    CurrentTenant::run(3, fn () => $automation->forceFill(['active_since' => null])->save());
    expect(voucherStageKey($voucher))->toBe('ready');
});

test('a Reward in the shop gives it now; one switched off or past its last day to redeem does not', function () {
    $voucher = makeVoucher();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    expect(voucherStageKey($voucher))->toBe('running');

    $this->get('/rewards')->assertInertia(fn ($page) => $page->where('rewards.0.voucher.stage', 'running'));

    CurrentTenant::run(3, fn () => $reward->forceFill(['redeem_until' => '2026-10-26'])->save());
    expect(voucherStageKey($voucher))->toBe('ready');

    CurrentTenant::run(3, fn () => $reward->forceFill(['redeem_until' => null, 'active' => false])->save());
    expect(voucherStageKey($voucher))->toBe('ready');
});

test('a tier\'s reward in the programme in force gives it now, while the programme is on', function () {
    $voucher = makeVoucher();
    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    $tiers[1]['reward_birthday'] = $voucher->id;

    enableLoyalty(['tiers' => $tiers]);
    expect(voucherStageKey($voucher))->toBe('running');

    enableLoyalty(['tiers' => $tiers, 'enabled' => false]);
    expect(voucherStageKey($voucher))->toBe('ready');
});

test('a tier\'s reward on reaching it or each month gives it now too, while the programme is on', function () {
    $up = makeVoucher(['name' => 'Welcome to Gold']);
    $monthly = makeVoucher(['name' => 'Gold monthly']);
    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    $tiers[1]['reward_up'] = $up->id;
    $tiers[2]['reward_monthly'] = $monthly->id;

    enableLoyalty(['tiers' => $tiers]);
    expect(voucherStageKey($up))->toBe('running')
        ->and(voucherStageKey($monthly))->toBe('running');

    enableLoyalty(['tiers' => $tiers, 'enabled' => false]);
    expect(voucherStageKey($up))->toBe('ready')
        ->and(voucherStageKey($monthly))->toBe('ready');
});

test('the referral rules\' rewards, the referrer\'s and the new member\'s, give it now while the rules are on', function () {
    $referrer = makeVoucher(['name' => 'Thanks for sharing']);
    $member = makeVoucher(['name' => 'Welcome gift']);
    $rules = CurrentTenant::run(3, fn () => ReferralRules::query()->create([
        'enabled' => true, 'min_tier' => null, 'min_order' => 2000, 'within_days' => 30,
        'referrer_reward' => ['kind' => 'voucher', 'voucher_id' => $referrer->id, 'points' => null],
        'member_reward' => ['kind' => 'voucher', 'voucher_id' => $member->id, 'points' => null],
        'yearly_cap' => 10, 'checks' => ['phone'], 'user_id' => $this->user->id,
    ]));
    expect(voucherStageKey($referrer))->toBe('running')
        ->and(voucherStageKey($member))->toBe('running');

    CurrentTenant::run(3, fn () => $rules->forceFill(['enabled' => false])->save());
    expect(voucherStageKey($referrer))->toBe('ready')
        ->and(voucherStageKey($member))->toBe('ready');

    // On again, but each rewards points: neither Voucher is given.
    CurrentTenant::run(3, fn () => $rules->forceFill([
        'enabled' => true,
        'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500],
        'member_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 200],
    ])->save());
    expect(voucherStageKey($referrer))->toBe('ready')
        ->and(voucherStageKey($member))->toBe('ready');
});

test('its first day starts it on the Malaysian day: today has started; tomorrow starts at midnight in Malaysia, 16:00 UTC', function () {
    $today = makeVoucher(['name' => 'Today', 'valid_from' => '2026-10-27']);
    $tomorrow = makeVoucher(['name' => 'Tomorrow', 'valid_from' => '2026-10-28']);

    expect(voucherStageKey($today))->toBe('ready')
        ->and(voucherStageKey($tomorrow))->toBe('scheduled');

    // 23:59 on 27 Oct in Malaysia: still to come.
    $this->travelTo('2026-10-27T15:59:00Z');
    expect(voucherStageKey($tomorrow))->toBe('scheduled');

    // Midnight on 28 Oct in Malaysia, still 27 Oct in UTC: it has started.
    $this->travelTo('2026-10-27T16:00:00Z');
    expect(voucherStageKey($tomorrow))->toBe('ready');
});

test('an issued Voucher stays Running when its only Campaign has ended or its Automation is off', function () {
    $campaigned = makeVoucher(['name' => 'Campaigned']);
    $campaign = carrierCampaign($campaigned, CampaignStatus::Running);
    issueVoucher($campaigned, Member::factory()->for($this->tenant)->create());
    CurrentTenant::run(3, fn () => $campaign->forceFill(['status' => CampaignStatus::Ended, 'ended_at' => now()])->save());

    $automated = makeVoucher(['name' => 'Automated']);
    $automation = automation('birthday', ['voucher_id' => $automated->id]);
    issueVoucher($automated, Member::factory()->for($this->tenant)->create());
    CurrentTenant::run(3, fn () => $automation->forceFill(['active_since' => null])->save());

    expect(voucherStageKey($campaigned))->toBe('running')
        ->and(voucherStageKey($automated))->toBe('running');
});

test('a Voucher whose first day is to come and that a Campaign will send starts at the earlier of the two', function () {
    // The Campaign sends first: it starts at that send.
    $sentFirst = makeVoucher(['name' => 'Sent first', 'valid_from' => '2026-11-10']);
    carrierSend(carrierCampaign($sentFirst, CampaignStatus::Scheduled, ['name' => 'Early send']), '2026-11-05T04:00:00Z');

    // Its first day comes first: it starts then.
    $startsFirst = makeVoucher(['name' => 'Starts first', 'valid_from' => '2026-11-03']);
    carrierSend(carrierCampaign($startsFirst, CampaignStatus::Scheduled, ['name' => 'Late send']), '2026-11-05T04:00:00Z');

    // A Campaign with no send scheduled yet does not move it.
    $undated = makeVoucher(['name' => 'Undated send', 'valid_from' => '2026-11-04']);
    carrierCampaign($undated, CampaignStatus::Scheduled, ['name' => 'No send yet']);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [$row['name'] => $row['stage']])->all() == [
            'Sent first' => ['key' => 'scheduled', 'startsOn' => '2026-11-05', 'campaign' => 'Early send'],
            'Starts first' => ['key' => 'scheduled', 'startsOn' => '2026-11-03', 'campaign' => null],
            'Undated send' => ['key' => 'scheduled', 'startsOn' => '2026-11-04', 'campaign' => null],
        ]));
});

test('a running Campaign with no send scheduled gives it now; a Scheduled one with none is Scheduled, its day not set yet', function () {
    $running = makeVoucher(['name' => 'Running']);
    carrierCampaign($running, CampaignStatus::Running, ['name' => 'Live, no sends']);
    $scheduled = makeVoucher(['name' => 'Scheduled']);
    carrierCampaign($scheduled, CampaignStatus::Scheduled, ['name' => 'Launched, no sends']);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [$row['name'] => $row['stage']])->all() == [
            'Running' => ['key' => 'running', 'startsOn' => null, 'campaign' => null],
            'Scheduled' => ['key' => 'scheduled', 'startsOn' => null, 'campaign' => 'Launched, no sends'],
        ]));

    // Its first send scheduled, it starts on that day.
    carrierSend(CurrentTenant::run(3, fn () => Campaign::query()->where('name', 'Launched, no sends')->firstOrFail()), '2026-11-02T04:00:00Z');
    $this->get("/vouchers/{$scheduled->id}")->assertInertia(fn ($page) => $page
        ->where('voucher.stage', ['key' => 'scheduled', 'startsOn' => '2026-11-02', 'campaign' => 'Launched, no sends']));
});

test('a draft Voucher stays a Draft whatever carries it', function () {
    $draft = makeVoucher(['status' => VoucherStatus::Draft]);
    carrierCampaign($draft, CampaignStatus::Running);
    automation('birthday', ['voucher_id' => $draft->id]);
    CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $draft->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));

    expect(voucherStageKey($draft))->toBe('draft');
});

test('Paused and Ended come before anything that gives it; a Voucher past its last day is Ended', function () {
    $paused = makeVoucher(['name' => 'Paused', 'status' => VoucherStatus::Paused]);
    automation('birthday', ['voucher_id' => $paused->id]);
    $ended = makeVoucher(['name' => 'Ended', 'status' => VoucherStatus::Ended, 'ended_at' => now()]);
    $expired = makeVoucher(['name' => 'Expired', 'valid_from' => '2026-01-01', 'valid_until' => '2026-10-26']);

    expect(voucherStageKey($paused))->toBe('paused')
        ->and(voucherStageKey($ended))->toBe('ended')
        ->and(voucherStageKey($expired))->toBe('ended');

    // Edit Terms' Pause switch shows the stage it resumes as.
    $this->get("/vouchers/{$paused->id}/edit")->assertInertia(fn ($page) => $page->where('voucher.stage.key', 'paused')->where('resumesAs', 'running'));
    $active = makeVoucher(['name' => 'Active']);
    $this->get("/vouchers/{$active->id}/edit")->assertInertia(fn ($page) => $page->where('voucher.stage.key', 'ready')->where('resumesAs', null));
});

test('VoucherCarriers names each launched Campaign, the latest first, then each Automation on or off, with the Offer Issues each gave', function () {
    $voucher = makeVoucher();
    $other = makeVoucher(['name' => 'Other']);
    $member = Member::factory()->for($this->tenant)->create();

    $sent = carrierCampaign($voucher, CampaignStatus::Running, ['name' => 'Sent one']);
    $issue = issueVoucher($voucher, $member)['issue_id'];
    carrierSend($sent, '2026-10-20T04:00:00Z', ['status' => BroadcastStatus::Sent, 'sent_at' => '2026-10-20T04:00:00Z', 'offer_issue_id' => $issue]);
    $later = carrierCampaign($voucher, CampaignStatus::Scheduled, ['name' => 'Later one']);
    carrierSend($later, '2026-11-03T04:00:00Z');
    carrierCampaign($voucher, CampaignStatus::Draft, ['name' => 'Draft one']);
    $on = automation('birthday', ['name' => 'Birthday', 'voucher_id' => $voucher->id]);
    $off = automation('lapsed', ['name' => 'Lapsed', 'voucher_id' => $voucher->id, 'active_since' => null]);
    $run = CurrentTenant::run(3, fn () => AutomationRun::query()->create(['automation_id' => $on->id, 'moments' => 1, 'members' => 1, 'stale' => 0, 'capped' => 0, 'voucher_id' => $voucher->id, 'offer_issue_id' => $issue + 1000]));

    $carriers = CurrentTenant::run(3, fn () => app(VoucherCarriers::class)->of([$voucher->id, $other->id]));

    expect(array_keys($carriers))->toBe([$voucher->id])
        ->and(array_map(fn ($carrier) => [$carrier->kind, $carrier->name, $carrier->status, $carrier->live, $carrier->startsOn, $carrier->issueIds], $carriers[$voucher->id]))->toBe([
            ['campaign', 'Later one', 'scheduled', true, '2026-11-03', []],
            ['campaign', 'Sent one', 'running', true, null, [$issue]],
            ['automation', 'Birthday', 'on', true, null, [$run->offer_issue_id]],
            ['automation', 'Lapsed', 'off', false, null, []],
        ]);
});

test('the Voucher page links what carries it and lists each in its Campaigns tab, with what each issued and what was used', function () {
    $voucher = makeVoucher(['name' => 'Tea time']);
    [$aina, $ben, $chen] = Member::factory()->for($this->tenant)->count(3)->create()->all();

    $campaign = carrierCampaign($voucher, CampaignStatus::Running, ['name' => 'October treat']);
    $issue = issueVoucher($voucher, $aina, $ben, $chen)['issue_id'];
    carrierSend($campaign, '2026-10-20T04:00:00Z', ['status' => BroadcastStatus::Sent, 'sent_at' => '2026-10-20T04:00:00Z', 'offer_issue_id' => $issue]);
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $aina->id)->update(['status' => 'used', 'used_at' => now()]));

    // One carrier: the header names it.
    $this->get("/vouchers/{$voucher->id}?tab=campaigns")->assertInertia(fn ($page) => $page->component('Vouchers/Show')
        ->where('tab', 'campaigns')
        ->where('voucher.stage.key', 'running')
        ->where('voucher.givenThrough', ['campaign'])
        ->where('carriers', [
            ['kind' => 'campaign', 'id' => $campaign->id, 'name' => 'October treat', 'status' => 'running', 'timing' => 'once', 'repeat' => null, 'issued' => 3, 'used' => 1],
        ]));

    // An Automation too: two carriers, and Distribution names both ways of giving it.
    $birthday = automation('birthday', ['name' => 'Birthday', 'voucher_id' => $voucher->id]);
    $this->get("/vouchers/{$voucher->id}?tab=terms")->assertInertia(fn ($page) => $page
        ->where('voucher.givenThrough', ['campaign', 'automation'])
        // What issued it first (the Campaign's send, named Everyone at the issue), then the live Campaign and
        // Automation, each with its ID for v1.1's link to it.
        ->where('distribution', [
            ['source' => 'campaign', 'name' => 'Everyone', 'id' => $campaign->id, 'points' => null],
            ['source' => 'campaign', 'name' => 'October treat', 'id' => $campaign->id, 'points' => null],
            ['source' => 'automation', 'name' => 'Birthday', 'id' => $birthday->id, 'points' => null],
        ])
        ->where('carriers.1', ['kind' => 'automation', 'id' => $birthday->id, 'name' => 'Birthday', 'status' => 'on', 'timing' => null, 'repeat' => null, 'issued' => 0, 'used' => 0]));
});

test('a Voucher nothing carries has an empty Campaigns tab, and no Distribution', function () {
    $voucher = makeVoucher();

    $this->get("/vouchers/{$voucher->id}?tab=campaigns")->assertInertia(fn ($page) => $page
        ->where('tab', 'campaigns')
        ->where('carriers', [])
        ->where('voucher.givenThrough', [])
        ->where('voucher.stage', ['key' => 'ready', 'startsOn' => null, 'campaign' => null]));
});

test('All Vouchers names how each is given, its live carriers included', function () {
    $voucher = makeVoucher();
    automation('birthday', ['voucher_id' => $voucher->id]);
    $off = makeVoucher(['name' => 'Off']);
    automation('lapsed', ['voucher_id' => $off->id, 'active_since' => null]);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [$row['name'] => [$row['givenThrough'], $row['stage']['key']]])->all() == [
            'RM5 off' => [['automation'], 'running'],
            'Off' => [[], 'ready'],
        ]));
});
