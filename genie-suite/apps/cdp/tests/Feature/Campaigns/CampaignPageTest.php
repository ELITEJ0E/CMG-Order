<?php

use App\Broadcasting\Broadcast;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Campaign;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The Campaign page (CDP prototype v1.1 `campaign.html`, `campaign-page.js`; K6), by state: a draft's plan and what it
| still needs; a scheduled Campaign's plan with who it would reach; a Campaign sending or sent, its sends with how far
| each has gone and its figures from the warehouse; a self-promote Campaign's, with its Promotion Spend in its trend.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
    lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
});

test('a draft shows its plan and what it still needs, with no figures, and Set So Far opens the step a row needs', function () {
    $this->post('/campaigns/drafts', winBackPlan(['segment_id' => null, 'step' => 0]));
    $draft = lastBuilt();

    $this->get("/campaigns/{$draft->id}")->assertInertia(fn ($page) => $page->component('Campaigns/Show')
        ->where('campaign.status', 'draft')
        ->where('campaign.runs', null)
        ->where('plan.sms_body', 'Hi {{first_name}}, we miss you. Come back this week!')
        ->where('problems.segment_id', 'Choose a segment.')
        ->where('sends', [])
        ->where('figures', null)
        ->where('smsFrom', 'Hungry House'));

    $this->get("/campaigns/{$draft->id}/build?step=1")->assertInertia(fn ($page) => $page->component('Campaigns/Builder')->where('plan.step', 1));
});

test('a scheduled Campaign shows who its first send would reach and what it would cost, and no figures yet', function () {
    $this->post('/campaigns/launch', winBackPlan(['when' => 'later', 'send_on' => '2026-10-29', 'send_time' => '11:30']));
    $campaign = lastBuilt();

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('campaign.status', 'scheduled')
        ->where('campaign.segment.name', 'Lapsing')
        // Not run yet, so its link's tip names no count (W12).
        ->where('campaign.segment.members', null)
        ->where('campaign.runs', ['from' => '2026-10-29', 'until' => '2026-11-12'])
        ->where('sends.0.status', 'scheduled')
        ->where('sends.0.counts', null)
        ->where('estimate.will', 1)
        ->where('problems', [])
        ->where('figures', null)
        ->where('rules', ['quietFrom' => '21:00', 'quietUntil' => '09:00']));
});

test('a Campaign that has sent shows each send with how far it went, and its figures from the warehouse', function () {
    $this->post('/campaigns/launch', winBackPlan());
    $campaign = lastBuilt();
    $send = CurrentTenant::run(3, fn () => Broadcast::query()->where('campaign_id', $campaign->id)->sole());
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'member_id' => 'm-1', 'broadcast_id' => $send->id, 'messaged_on' => '2026-10-27', 'first_ordered_on' => '2026-10-28']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'member_id' => 'm-2', 'broadcast_id' => $send->id, 'messaged_on' => '2026-10-27']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => $send->id, 'day' => '2026-10-27', 'deliveries' => 2, 'cost' => 16]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => $send->id, 'day' => '2026-10-27', 'status' => 'failed', 'reason' => 'invalid_number', 'deliveries' => 1]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => $send->id, 'pos_order_id' => 'o-1', 'business_date' => '2026-10-28', 'sales' => 3000]);
    WarehouseMarts::refresh('2026-10-28');

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('campaign.status', 'running')
        ->where('campaign.runs', ['from' => '2026-10-27', 'until' => '2026-11-10'])
        ->where('sends.0', fn ($one) => $one['no'] === 1 && $one['status'] === 'sent' && $one['counts']['sent'] === 1 && $one['counts']['failed'] === 0)
        ->where('estimate', null)
        ->where('figures.asOf', '2026-10-28')
        ->where('figures.funnel', ['messaged' => 2, 'orderedAfter' => 1, 'usedVoucher' => 0, 'optedOut' => 0, 'responseRate' => 0.5])
        ->where("figures.bySend.sales.{$send->id}", 3000)
        ->where('figures.byChannel.sales.sms', 3000)
        ->where('figures.byChannel.cost.sms', 16)
        ->where('figures.failures', ['sms' => ['invalid_number' => 1]])
        ->where('figures.trend', fn ($days) => collect($days)->pluck('date')->all() === ['2026-10-27', '2026-10-28']
            && $days[1]['sales'] === 3000 && $days[1]['messaged'] === 2 && $days[1]['responseRate'] === 0.5)
        // Win back is judged on the lapsing Members who ordered again: Ordered After.
        ->where('figures.goal', ['figure' => 1, 'before' => null, 'unit' => 'members']));
});

test('Goal Result compares the messaged Members\' average order, the 4 weeks before against the 14 days after', function () {
    $this->post('/campaigns/launch', winBackPlan(['name' => 'Bigger baskets', 'goal' => 'average_spend']));
    $campaign = lastBuilt();
    $visit = fn (string $member, string $on, int $sen) => WarehouseMarts::campaignMemberVisit([
        'tenant_id' => 3, 'campaign_id' => $campaign->id, 'member_id' => $member, 'messaged_on' => '2026-10-27', 'business_date' => $on, 'collected' => $sen,
    ]);
    $visit('m-1', '2026-10-01', 2000);
    $visit('m-2', '2026-10-20', 3000);
    // More than 4 weeks before: not counted.
    $visit('m-1', '2026-09-20', 9000);
    $visit('m-1', '2026-10-28', 4000);
    $visit('m-2', '2026-11-09', 3000);
    // More than 14 days after: not counted.
    $visit('m-2', '2026-11-10', 9000);
    WarehouseMarts::refresh('2026-11-12');

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        // Before: RM 20 and RM 30. After: RM 40 and RM 30.
        ->where('figures.goal', fn ($goal) => $goal['unit'] === 'average_order' && (float) $goal['before'] === 2500.0 && (float) $goal['figure'] === 3500.0));
});

test('Goal Result counts every Member order in a quiet-time Campaign\'s hours and days, a week on average, before and since', function () {
    $this->post('/campaigns/launch', winBackPlan(['name' => 'Tea time', 'goal' => 'quiet_time', 'details' => ['dayparts' => ['tea'], 'days' => ['tue']]]));
    $campaign = lastBuilt();
    // Tuesdays at tea (15:00 to 17:00): two in the 4 weeks before, at 15:00 and 16:00; one since, on 27 Oct.
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-13', 'hour' => 15, 'member_orders' => 4]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-20', 'hour' => 16, 'member_orders' => 4]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-27', 'hour' => 15, 'member_orders' => 7]);
    // Out of its hours, or on another day: not counted.
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-27', 'hour' => 17, 'member_orders' => 50]);
    WarehouseMarts::ordersHour(['tenant_id' => 3, 'business_date' => '2026-10-28', 'hour' => 15, 'member_orders' => 50]);
    WarehouseMarts::refresh('2026-11-02');

    // Before: 8 over 4 weeks. Since: 7 over the 7 days from 27 Oct to 2 Nov.
    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('figures.goal', fn ($goal) => $goal['unit'] === 'orders_a_week' && (float) $goal['before'] === 2.0 && (float) $goal['figure'] === 7.0));
});

test('a self-promote Campaign shows its figures once it starts, its Promotion Spend paid up front in its trend\'s ROI', function () {
    $voucher = makeVoucher();
    $this->post('/campaigns/launch', winBackPlan([
        'name' => 'Sign-up Code Drop', 'goal' => 'sign_ups', 'segment_id' => null, 'channels' => [], 'when' => null, 'voucher_id' => $voucher->id,
        'places' => ['instagram'], 'starts_on' => '2026-10-27', 'ends_on' => '2026-11-27', 'promotion_spend' => '10',
    ]));
    $campaign = lastBuilt();
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => null, 'credited_by' => 'voucher', 'pos_order_id' => 'o-1', 'business_date' => '2026-10-27', 'sales' => 5000, 'food_cost' => 1000]);
    // Two code uses by a Member who joined on its first day, one by a Member who joined before it.
    foreach ([['m-1', '2026-10-27'], ['m-1', '2026-10-27'], ['m-2', '2026-03-01']] as [$member, $joined]) {
        WarehouseMarts::campaignMemberVisit(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'member_id' => $member, 'joined_on' => $joined, 'messaged_on' => null, 'business_date' => '2026-10-27', 'credited' => true]);
    }
    WarehouseMarts::refresh('2026-10-28');

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('campaign.timing', 'self_promote')
        ->where('campaign.places', ['instagram'])
        ->where('campaign.promotionSpend', 1000)
        ->where('campaign.voucher.name', $voucher->name)
        // Its kind, in the links row's tip (W12).
        ->where('campaign.voucher.type', 'amount')
        ->where('campaign.runs', ['from' => '2026-10-27', 'until' => '2026-11-27'])
        ->where('estimate', null)
        // (5,000 sales − 1,000 cost) ÷ 1,000 cost, the cost all Promotion Spend; food cost not in it (HITL 93).
        ->where('figures.trend.0', fn ($day) => $day['orders'] === 1 && $day['sales'] === 5000 && abs($day['roi'] - 4.0) < 1e-9)
        // Sign-ups: those who joined since it started and used the code, and their share of its uses.
        ->where('figures.goal', fn ($goal) => $goal['figure'] === 1 && $goal['unit'] === 'members' && abs($goal['share'] - 2 / 3) < 1e-9));
});

test('Duplicate rebuilds a launched Campaign\'s plan from its send', function () {
    $this->post('/campaigns/launch', winBackPlan(['channels' => ['sms'], 'leave_out_recent' => false]));
    $campaign = lastBuilt();
    $campaign->forceFill(['draft' => null])->save();

    expect(CampaignPlan::ofCampaign(CurrentTenant::run(3, fn () => Campaign::query()->findOrFail($campaign->id)))->toArray())->toMatchArray([
        'goal' => 'win_back',
        'segment_id' => lapsingSegment()->id,
        'channels' => ['sms'],
        'leave_out_recent' => false,
    ]);
});
