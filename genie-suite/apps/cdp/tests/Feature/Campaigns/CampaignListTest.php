<?php

use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| All Campaigns (CDP prototype v1.1 `campaigns.html`; K7): every Campaign, drafts included, with what it is from its
| sends or, for a draft, its plan; Sent live from the Deliveries; and the rest from the warehouse, a self-promote
| Campaign's Promotion Spend counted in its cost and ROI.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->travelTo('2026-10-27T02:00:00Z');
    signInToTenant($this->tenant, ['marketer']);
});

test('each Campaign has a row with what it is, a draft\'s from its plan, and Sent from its Deliveries', function () {
    $voucher = makeVoucher(['name' => 'RM10 Off']);
    lapsingMember($this->tenant);
    lapsingMember($this->tenant);
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by.']))->assertSessionHasNoErrors();
    $sent = lastBuilt();
    $this->post('/campaigns/drafts', winBackPlan(['name' => 'Tea Time', 'channels' => ['sms', 'push'], 'when' => null, 'step' => 3]));
    $draft = lastBuilt();

    $this->get('/campaigns')->assertInertia(fn ($page) => $page->component('Campaigns/Index')
        ->count('campaigns', 2)
        // Newest first.
        ->where('campaigns.0.id', $draft->id)
        ->where('campaigns.0.status', 'draft')
        ->where('campaigns.0.segment', 'Lapsing')
        // All Campaigns filters on it, as `?segment=` from a Segment page (F3).
        ->where('campaigns.0.segmentId', lapsingSegment()->id)
        ->where('campaigns.0.channels', ['sms', 'push'])
        ->where('campaigns.0.voucher', null)
        ->where('campaigns.0.sent', null)
        ->where('campaigns.1.id', $sent->id)
        ->where('campaigns.1.goal', 'win_back')
        ->where('campaigns.1.timing', 'once')
        ->where('campaigns.1.voucher', 'RM10 Off')
        ->where('campaigns.1.channels', ['sms'])
        ->where('campaigns.1.from', '2026-10-27')
        ->where('campaigns.1.sent', 2)
        ->where('can.manage', true));
});

test('a self-promote Campaign\'s Promotion Spend counts in its cost and ROI on the list', function () {
    $this->post('/campaigns/launch', winBackPlan([
        'name' => 'Sign-up Code Drop', 'goal' => 'sign_ups', 'segment_id' => null, 'channels' => [], 'when' => null, 'voucher_id' => makeVoucher()->id,
        'places' => ['instagram'], 'starts_on' => '2026-10-27', 'ends_on' => '2026-11-27', 'promotion_spend' => '10',
    ]));
    $promo = lastBuilt();
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $promo->id, 'broadcast_id' => null, 'credited_by' => 'voucher', 'pos_order_id' => 'o-1', 'business_date' => '2026-10-27', 'sales' => 5000, 'food_cost' => 1000]);
    WarehouseMarts::refresh('2026-10-28');

    $this->get('/campaigns')->assertInertia(fn ($page) => $page
        ->where('campaigns.0.timing', 'self_promote')
        ->where('campaigns.0.channels', [])
        ->where("figures.byCampaign.{$promo->id}.sales", 5000)
        ->where("figures.byCampaign.{$promo->id}.used", 1)
        ->where("figures.byCampaign.{$promo->id}.cost", 1000)
        // (5,000 sales − 1,000 cost, all promotion spend) ÷ 1,000, as its page's trend has it; food cost not in it (HITL 93).
        ->where("figures.byCampaign.{$promo->id}.roi", fn (float $roi): bool => abs($roi - 4.0) < 1e-9));
});

test('a Campaign with nothing in the warehouse and nothing paid up front has no figures', function () {
    $this->post('/campaigns/drafts', winBackPlan(['when' => null, 'step' => 2]));
    $draft = lastBuilt();

    $this->get('/campaigns')->assertInertia(fn ($page) => $page->missing("figures.byCampaign.{$draft->id}"));
});
