<?php

use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| All Automations (CDP prototype v1.1 `auto-campaigns.html`; K8c): each Automation, on or off, with what it is and its
| figures this month (the last Closed Day's, from its 1st) from the warehouse, ROI as the Campaign list has it; and Not
| Set Up, the triggers with none, each to set up.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

test('each Automation has a row with what it is and whether it is on, by name', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'voucher_id' => makeVoucher(['name' => 'Welcome RM5'])->id, ...smsMessage('Welcome to {brand}!')]);
    $birthday = automation('birthday', ['name' => 'Birthday Treat', 'active_since' => null, ...smsMessage('Happy birthday!'), 'channels' => ['sms', 'push']]);

    $this->get('/automations')->assertInertia(fn ($page) => $page->component('Automations/Index')
        ->count('automations', 2)
        ->where('automations.0.id', $birthday->id)
        ->where('automations.0.trigger', 'birthday')
        ->where('automations.0.active', false)
        ->where('automations.0.voucher', null)
        ->where('automations.0.channels', ['sms', 'push'])
        ->where('automations.1.id', $welcome->id)
        ->where('automations.1.name', 'Welcome')
        ->where('automations.1.active', true)
        ->where('automations.1.timing', 'right_away')
        ->where('automations.1.timingValue', null)
        ->where('automations.1.voucher', 'Welcome RM5')
        ->where('can.manage', true));
});

test('its figures are this month\'s: Sent from the deliveries, Response Rate from the Members first messaged, the rest from the runs sent', function () {
    $welcome = automation('welcome', ['name' => 'Welcome']);
    $quiet = automation('lapsed', ['name' => 'Lapsed']);
    $id = $welcome->id;
    // This month: two runs' results; last month's is left out.
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 1, 'sent_on' => '2026-10-01', 'orders' => 1, 'sales' => 2000, 'food_cost' => 400, 'gross_profit' => 1600, 'voucher_discount' => 300, 'messaging_cost' => 50]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 2, 'sent_on' => '2026-10-28', 'orders' => 1, 'sales' => 3000, 'food_cost' => 600, 'gross_profit' => 2400, 'voucher_discount' => 100, 'messaging_cost' => 50]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 3, 'sent_on' => '2026-09-30', 'orders' => 9, 'sales' => 90000]);
    foreach (['m-1' => '2026-10-21', 'm-2' => null, 'm-3' => null, 'm-4' => null] as $member => $ordered) {
        WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $id, 'member_id' => $member, 'broadcast_id' => 10, 'first_ordered_on' => $ordered]);
    }
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $id, 'member_id' => 'm-5', 'broadcast_id' => 9, 'messaged_on' => '2026-09-30', 'first_ordered_on' => '2026-10-01']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'broadcast_id' => 10, 'status' => 'sent', 'deliveries' => 3]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'delivered', 'deliveries' => 1]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'broadcast_id' => 10, 'status' => 'failed', 'reason' => 'invalid_number', 'deliveries' => 2]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'broadcast_id' => 9, 'status' => 'sent', 'deliveries' => 5, 'day' => '2026-09-30']);

    $this->get('/automations')->assertInertia(fn ($page) => $page
        ->where('figures.asOf', '2026-10-28')
        ->where('figures.month', ['from' => '2026-10-01', 'until' => '2026-10-28'])
        ->where("figures.byAutomation.{$id}.sent", 4)
        ->where("figures.byAutomation.{$id}.rate", 0.25)
        ->where("figures.byAutomation.{$id}.sales", 5000)
        // 400 Voucher discount + 100 messaging.
        ->where("figures.byAutomation.{$id}.cost", 500)
        // CampaignResult::roi, as the Campaign list has it: (5,000 sales − 500 cost) ÷ 500 (HITL 93).
        ->where("figures.byAutomation.{$id}.roi", fn (float $roi): bool => abs($roi - 4500 / 500) < 1e-9)
        ->missing("figures.byAutomation.{$quiet->id}"));
});

test('Not Set Up lists the triggers with no Automation, in the prototype\'s order; Add Automation goes once every trigger has one', function () {
    automation('welcome');
    automation('lapsed', ['active_since' => null]);

    $this->get('/automations')->assertInertia(fn ($page) => $page
        ->where('notSetUp', ['profile_completed', 'first_order', 'birthday', 'points_expiring', 'near_tier', 'tier_up'])
        ->where('can.add', true));

    foreach (['profile_completed', 'first_order', 'birthday', 'points_expiring', 'near_tier', 'tier_up'] as $trigger) {
        automation($trigger);
    }

    $this->get('/automations')->assertInertia(fn ($page) => $page->where('notSetUp', [])->where('can.add', false));
});

test('with no Closed Day yet it lists them without figures', function () {
    WarehouseMarts::fresh();
    automation('welcome');

    $this->get('/automations')->assertInertia(fn ($page) => $page->count('automations', 1)->where('figures.asOf', null)->missing('figures.byAutomation'));
});
