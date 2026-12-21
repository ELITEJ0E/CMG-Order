<?php

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The Campaign builder (CDP prototype v1.1 `add-campaign.html`, `campaign-builder.html`, K5): the goal picker, then a
| step at a time; Save as Draft keeps the plan as it is, whole or not, and the last step sends, schedules or starts it
| once nothing is missing, in the builder's words. Reach and Cost answers with what the plan still needs.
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

test('the goal picker offers each goal, an Automation that covers Win Back and First-Timers, and past Campaigns to duplicate', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    $sent = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Raya Feast', 'goal' => 'festive', 'status' => CampaignStatus::Ended, 'created_by' => $user->id]));
    CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Half done', 'goal' => 'win_back', 'status' => CampaignStatus::Draft, 'created_by' => $user->id]));
    $lapsed = CurrentTenant::run(3, fn () => Automation::query()->create(['name' => 'We Miss You', 'trigger' => 'lapsed', 'timing' => 'right_away', 'channels' => ['sms'], 'body' => 'Hi', 'active_since' => now(), 'created_by' => $user->id]));

    $this->get('/campaigns/create')->assertInertia(fn ($page) => $page->component('Campaigns/Goals')
        ->where('covers.win_back.automation', ['id' => $lapsed->id, 'name' => 'We Miss You', 'on' => true])
        ->where('covers.first_timers.automation', null)
        ->where('past', [['id' => $sent->id, 'name' => 'Raya Feast', 'goal' => 'festive']]));

    // A Voucher's or a Segment's Use in Campaign starts from scratch with it.
    $this->get('/campaigns/create?voucher=7')->assertRedirect('/campaigns/build?goal=scratch&voucher=7');
    $this->get('/campaigns/build?goal=nonsense')->assertRedirect('/campaigns/create');
});

test('Use in a Campaign opens the builder on Who with the Segment or the Voucher picked, and says so (prototype v1.1, F3)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $segment = lapsingSegment();
    $voucher = makeVoucher(['name' => 'Free Teh Tarik']);

    $this->get("/campaigns/create?segment={$segment->id}")
        ->assertRedirect("/campaigns/build?goal=scratch&segment={$segment->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Segment added: Lapsing');
    $this->get("/campaigns/create?voucher={$voucher->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Voucher attached: Free Teh Tarik');
    $this->get("/campaigns/create?segment={$segment->id}&voucher={$voucher->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Segment and voucher added to this campaign');

    $this->get("/campaigns/build?goal=scratch&segment={$segment->id}")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('fresh', true)
        ->where('plan.goal', 'scratch')
        ->where('plan.segment_id', $segment->id)
        ->where('plan.step', 1));

    // An archived Segment is not picked, nor named; the builder starts on its goal.
    CurrentTenant::run(3, fn () => $segment->forceFill(['archived_at' => now()])->save());
    $this->get("/campaigns/create?segment={$segment->id}")->assertSessionMissing('toast');
    $this->get("/campaigns/build?goal=scratch&segment={$segment->id}")->assertInertia(fn ($page) => $page
        ->where('plan.segment_id', null)
        ->where('plan.step', 0));
});

test('a fresh plan starts on its goal, with the Tenant\'s Segments, rates and Test Phones', function () {
    signInToTenant($this->tenant, ['marketer']);
    $segment = lapsingSegment();
    testPhone('60123456789', name: 'Aina');

    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('fresh', true)
        ->where('draft', null)
        ->where('plan.goal', 'win_back')
        ->where('plan.leave_out_recent', true)
        ->where('segments', fn ($segments) => collect($segments)->contains(fn ($one) => $one['id'] === $segment->id && $one['prebuilt'] === 'lapsing'))
        ->where('rates.sms', 8)
        ->where('testPhones.0.name', 'Aina')
        ->where('today', '2026-10-27'));

    // Its goal's details are an object with every key, never an empty list, so a goal that fills them can (quiet time).
    $details = $this->get('/campaigns/build?goal=quiet_time')->viewData('page')['props']['plan']['details'];
    expect(json_encode($details))->toBe(json_encode((object) CampaignPlan::NO_DETAILS))->toStartWith('{"dayparts":[]');
});

test('Save as Draft keeps the plan as it is, whole or not, under Drafts, and the builder opens it where it was left', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/campaigns/drafts', winBackPlan(['name' => '', 'segment_id' => null, 'step' => 2]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Untitled campaign saved. It is under Drafts in Campaigns.');
    $draft = lastBuilt();

    expect($draft->status)->toBe(CampaignStatus::Draft)
        ->and($draft->draft['segment_id'])->toBeNull()
        ->and($draft->draft['sms_body'])->toBe('Hi {{first_name}}, we miss you. Come back this week!');

    $this->get("/campaigns/{$draft->id}/build")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('fresh', false)
        ->where('draft.id', $draft->id)
        ->where('plan.step', 2));

    $this->put("/campaigns/{$draft->id}/draft", winBackPlan(['name' => 'Come Back Soon']))->assertRedirect("/campaigns/{$draft->id}/build");
    expect(lastBuilt()->name)->toBe('Come Back Soon')
        ->and(CurrentTenant::run(3, fn () => Campaign::query()->count()))->toBe(1);
});

test('launching names what is still missing, by field, in the builder\'s words', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/campaigns/launch', winBackPlan(['name' => '', 'segment_id' => null, 'channels' => [], 'when' => null]))->assertSessionHasErrors([
        'name' => 'Add a campaign name.',
        'segment_id' => 'Choose a segment.',
        'channels' => 'Choose how members get it.',
        'when' => 'Choose when it goes out.',
    ]);
    $this->post('/campaigns/launch', winBackPlan(['sms_body' => 'Visit https://hh.my now']))->assertSessionHasErrors('sms_body');
    $this->post('/campaigns/launch', winBackPlan(['when' => 'repeat', 'send_on' => '2026-10-28', 'send_time' => '10:00', 'repeat' => 'weekly', 'ends_on' => '2027-03-01']))
        ->assertSessionHasErrors(['ends_on' => 'End it within 3 months. To run it longer, duplicate it when it ends.']);

    expect(CurrentTenant::run(3, fn () => Campaign::query()->count()))->toBe(0);
});

test('Send Now sends it at once, and Send Later schedules it for the day and time picked', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/campaigns/launch', winBackPlan())
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Win Back Lapsing Members is sending.');
    $now = lastBuilt();
    expect($now->status)->toBe(CampaignStatus::Running);

    $this->post('/campaigns/launch', winBackPlan(['name' => 'Later', 'when' => 'later', 'send_on' => '2026-10-29', 'send_time' => '11:30']))
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Later scheduled for 29 Oct 2026, 11:30am.');
    expect(CurrentTenant::run(3, fn () => Broadcast::query()->latest('id')->first()->status))->toBe(BroadcastStatus::Scheduled);
});

test('a draft launches as itself, and a launched Campaign is no longer a draft to build', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/drafts', winBackPlan());
    $draft = lastBuilt();

    $this->post("/campaigns/{$draft->id}/launch", winBackPlan())->assertRedirect("/campaigns/{$draft->id}");

    expect(CurrentTenant::run(3, fn () => Campaign::query()->count()))->toBe(1);
    $this->get("/campaigns/{$draft->id}/build")->assertRedirect("/campaigns/{$draft->id}");
    $this->post("/campaigns/{$draft->id}/launch", winBackPlan())->assertSessionHasErrors(['campaign' => 'This Campaign has been launched, so it is no longer a draft.']);
});

test('a Campaign whose first send fails is a draft again, and opens in the builder as it was launched', function () {
    signInToTenant($this->tenant, ['marketer']);
    $empty = CurrentTenant::run(3, fn () => Campaign::query()->count());
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');

    $this->post('/campaigns/launch', winBackPlan());
    $failed = lastBuilt();

    expect($empty)->toBe(0)
        ->and($failed->status)->toBe(CampaignStatus::Draft);
    $this->get("/campaigns/{$failed->id}/build")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('draft.id', $failed->id)
        ->where('plan.sms_body', 'Hi {{first_name}}, we miss you. Come back this week!')
        ->where('plan.step', 4));
});

test('a self-promote Campaign messages no one: it starts with its voucher, where it is promoted and its dates', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher();
    $promo = ['name' => 'Sign-up Code Drop', 'goal' => 'sign_ups', 'segment_id' => null, 'channels' => [], 'when' => null, 'voucher_id' => $voucher->id];

    $this->post('/campaigns/launch', winBackPlan([...$promo, 'places' => []]))->assertSessionHasErrors(['places' => 'Pick at least one place.', 'starts_on' => 'Add the dates it runs.']);
    $this->post('/campaigns/launch', winBackPlan([...$promo, 'places' => ['instagram'], 'starts_on' => '2026-10-27', 'ends_on' => '2026-11-27', 'promotion_spend' => '300']))
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Sign-up Code Drop started.');

    expect(lastBuilt()->status)->toBe(CampaignStatus::Running)
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->count()))->toBe(0);
});

test('Reach and Cost answers with who the plan reaches and what it still needs', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->postJson('/campaigns/reach', winBackPlan(['when' => null]))
        ->assertOk()
        ->assertJsonPath('problems', ['when' => 'Choose when it goes out.'])
        ->assertJsonStructure(['reach' => ['members', 'will', 'by', 'reachable' => ['whatsapp', 'sms', 'push'], 'cost', 'noConsent', 'noChannel']]);

    // Nothing missing is an empty object, never a list.
    expect($this->postJson('/campaigns/reach', winBackPlan())->getContent())->toContain('"problems":{}');
    $this->postJson('/campaigns/reach', winBackPlan(['segment_id' => null]))->assertJsonPath('reach', null);
});

test('a Draft Voucher a Campaign names stays listed, but the plan says it is still a draft (ADR-041 §3)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $draft = makeVoucher(['status' => 'draft']);

    $this->postJson('/campaigns/reach', winBackPlan(['voucher_id' => $draft->id]))
        ->assertJsonPath('problems.voucher_id', 'That Voucher is still a draft.');
    $this->post('/campaigns/drafts', winBackPlan(['voucher_id' => $draft->id]))->assertSessionHasNoErrors();
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $draft->id]))->assertSessionHasErrors(['voucher_id' => 'That Voucher is still a draft.']);

    // A draft Campaign that holds it opens with it listed, though the list leaves out other drafts.
    $this->get('/campaigns/'.lastBuilt()->id.'/build')->assertInertia(fn ($page) => $page->where('vouchers', fn ($vouchers) => collect($vouchers)->pluck('id')->contains($draft->id)));
});

test('the builder names the Automation already covering its goal, each Segment\'s members on its latest run and each Voucher\'s kind and validity (W12)', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    $segment = lapsingSegment();
    foreach (['2026-10-24' => 5, '2026-10-25' => 7] as $on => $members) {
        CurrentTenant::run(3, fn () => SegmentRun::query()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'as_of_date' => $on,
            'members' => $members, 'entered' => 0, 'exited' => 0, 'ran_at' => now(),
        ]));
    }
    $voucher = makeVoucher(['name' => 'Ten Percent', 'discount_type' => 'percent', 'amount' => null, 'percent' => 10]);
    $monthEnd = makeVoucher(['name' => 'Month End', 'validity' => 'month_end']);
    $lapsed = CurrentTenant::run(3, fn () => Automation::query()->create(['name' => 'We Miss You', 'trigger' => 'lapsed', 'timing' => 'right_away', 'channels' => ['sms'], 'body' => 'Hi', 'active_since' => now(), 'created_by' => $user->id]));

    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page
        ->where('cover', ['id' => $lapsed->id, 'name' => 'We Miss You', 'trigger' => 'lapsed'])
        ->where('segments', fn ($segments) => collect($segments)->firstWhere('id', $segment->id)['members'] === 7)
        ->where('vouchers', fn ($vouchers) => collect($vouchers)->firstWhere('id', $voucher->id)['type'] === 'percent')
        // How a copy's days are counted, for the hint: a month-end one reads "valid to the end of the month".
        ->where('vouchers', fn ($vouchers) => collect($vouchers)->firstWhere('id', $voucher->id)['validity'] === 'fixed'
            && collect($vouchers)->firstWhere('id', $monthEnd->id)['validity'] === 'month_end'));

    // No Automation covers a festive Campaign; one turned off covers nothing.
    $this->get('/campaigns/build?goal=festive')->assertInertia(fn ($page) => $page->where('cover', null));
    CurrentTenant::run(3, fn () => $lapsed->forceFill(['active_since' => null])->save());
    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page->where('cover', null));
});

/** A Lapsing Member with SMS consent who orders most at an outlet. */
function lapsingAt(Tenant $tenant, string $outlet): void
{
    $member = Member::factory()->for($tenant)->withConsent(['sms' => true])->create();
    WarehouseMarts::profile(['tenant_id' => $tenant->id, 'member_id' => $member->id, 'lifecycle_stage' => 'lapsing', 'consent_sms' => true, 'favourite_outlet_id' => $outlet]);
}

test('a Preferred Outlet narrows who is counted and messaged to Members who order most at one of them', function () {
    signInToTenant($this->tenant, ['marketer']);
    lapsingAt($this->tenant, 'HH-SS15');
    lapsingAt($this->tenant, 'HH-SS15');
    lapsingAt($this->tenant, 'HH-BANGSAR');

    // The builder offers each outlet by its name, which is its ID until the POS sends names.
    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page
        ->where('outlets', [['id' => 'HH-BANGSAR', 'name' => 'HH-BANGSAR'], ['id' => 'HH-SS15', 'name' => 'HH-SS15']]));

    // Four in the Segment; the one made before each test has no preferred outlet.
    $this->postJson('/campaigns/reach', winBackPlan(['outlets' => ['HH-SS15']]))
        ->assertJsonPath('reach.members', 4)
        ->assertJsonPath('reach.will', 2)
        ->assertJsonPath('reach.outletOut', 2);
    $this->postJson('/campaigns/reach', winBackPlan())->assertJsonPath('reach.will', 4)->assertJsonPath('reach.outletOut', 0);

    // Choose Outlets with none picked messages no one, and says so.
    $this->postJson('/campaigns/reach', winBackPlan(['outlets' => []]))
        ->assertJsonPath('problems.outlets', 'Choose at least one outlet, or switch to All Outlets.')
        ->assertJsonPath('reach.will', 0);
    $this->post('/campaigns/launch', winBackPlan(['outlets' => []]))->assertSessionHasErrors(['outlets' => 'Choose at least one outlet, or switch to All Outlets.']);

    $this->post('/campaigns/launch', winBackPlan(['outlets' => ['HH-SS15']]))->assertSessionHasNoErrors();
    expect(lastBuilt()->outlets)->toBe(['HH-SS15'])
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->latest('id')->first()->recipients))->toBe(2);
});

test('the outlet goal messages only the Members whose preferred outlet is its own', function () {
    signInToTenant($this->tenant, ['marketer']);
    lapsingAt($this->tenant, 'HH-SS15');
    lapsingAt($this->tenant, 'HH-BANGSAR');
    $plan = winBackPlan(['goal' => 'one_outlet', 'details' => ['dayparts' => [], 'days' => [], 'festival_other' => false, 'outlet' => 'HH-BANGSAR'], 'outlets' => ['HH-SS15']]);

    $this->postJson('/campaigns/reach', $plan)->assertJsonPath('reach.will', 1)->assertJsonPath('reach.outletOut', 2);
    $this->post('/campaigns/launch', $plan)->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => Broadcast::query()->latest('id')->first()->recipients))->toBe(1);
});

test('Send Test sends the plan as it is to the Test Phones ticked and a phone typed for this test only', function () {
    signInToTenant($this->tenant, ['marketer']);
    $phone = testPhone('60123456789', name: 'Aina');

    $this->post('/campaigns/build/test', [...winBackPlan(), 'test_phones' => [$phone->id], 'test_once' => ['019-876 5432']])
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Test sent: 2 messages to your test phones.');
    $this->post('/campaigns/build/test', [...winBackPlan(['channels' => []]), 'test_phones' => [$phone->id]])
        ->assertSessionHas('error', 'Choose how members get it.');
});

test('Duplicate starts a new plan from a past Campaign', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/campaigns/launch', winBackPlan());
    $sent = lastBuilt();

    $this->get("/campaigns/build?copy={$sent->id}")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')
        ->where('fresh', false)
        ->where('draft', null)
        ->where('plan.name', 'Win Back Lapsing Members (copy)')
        ->where('plan.goal', 'win_back')
        ->where('plan.sms_body', 'Hi {{first_name}}, we miss you. Come back this week!'));
});
