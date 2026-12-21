<?php

use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\Members\Member;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The Automation page (CDP prototype v1.1 `auto.html`, `campaign-page.js` `pageAuto`; K8c): what it is, its Automatic
| Schedule as the builder reckons a month of its trigger, its figures this month and By Trigger Month from the
| warehouse, its recent runs live from the app, and its set-up as it was saved.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

test('it shows what it is, its set-up, its Automatic Schedule as the builder reckons it, and its recent runs', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'voucher_id' => makeVoucher(['name' => 'Welcome RM5'])->id, ...smsMessage('Welcome to {brand}!')]);
    signUpAtTill('+60123456789');
    runAutomations();

    $response = $this->get("/automations/{$welcome->id}");
    $response->assertInertia(fn ($page) => $page->component('Automations/Show')
        ->where('automation.id', $welcome->id)
        ->where('automation.name', 'Welcome')
        ->where('automation.trigger', 'welcome')
        ->where('automation.active', true)
        ->where('automation.offer.voucher.name', 'Welcome RM5')
        // Its kind, under its name in the links row's tip (W12).
        ->where('automation.offer.voucher.type', 'amount')
        // An SMS-only Automation has no template for the slide-in's Preview; the SMS sender is the Tenant (W12).
        ->where('preview', null)
        ->where('smsFrom', 'Hungry House')
        ->has('blanks')
        ->where('automation.runs', ['from' => '2026-10-29', 'fired' => true])
        ->where('plan.trigger', 'welcome')
        ->where('plan.timing', 'right_away')
        ->where('plan.sms_body', 'Welcome to {brand}!')
        ->count('recent', 1)
        ->where('recent.0.members', 1)
        ->where('recent.0.skipped', ['stale' => 0, 'capped' => 0, 'changed' => 0, 'otherOutlet' => 0])
        ->where('recent.0.failure', null)
        ->where('recent.0.delivered', true)
        ->where('recent.0.counts.sent', 1)
        ->where('recent.0.counts.queued', 0)
        ->where('figures.asOf', '2026-10-28')
        ->where('can.manage', true));

    // To and Cost a month are the builder's Reach and Cost for the plan it was saved with.
    $props = $response->viewData('page')['props'];
    $reach = $this->postJson('/automations/reach', $props['plan'])->assertOk()->json('reach');
    expect($props['schedule'])->toBe(['members' => $reach['will'], 'cost' => $reach['cost']]);
});

test('before its first send it has no figures and its runs count from the day it was turned on', function () {
    $this->travelTo('2026-10-20T02:00:00Z');
    $birthday = automation('birthday', ['name' => 'Birthday Treat', ...smsMessage('Happy birthday!')]);
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->post("/automations/{$birthday->id}/pause");

    $this->get("/automations/{$birthday->id}")->assertInertia(fn ($page) => $page
        ->where('automation.active', false)
        ->where('automation.offer', null)
        ->where('automation.runs', ['from' => '2026-10-20', 'fired' => false])
        ->where('recent', [])
        ->where('figures', null));
});

test('its figures are this month\'s, whole, by channel and by day, and By Trigger Month each month\'s, newest first', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'first_fired_at' => '2026-09-30T02:00:00Z']);
    $id = $welcome->id;
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 1, 'sent_on' => '2026-09-30', 'orders' => 1, 'sales' => 1000, 'messaging_cost' => 8]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 2, 'sent_on' => '2026-10-20', 'orders' => 1, 'sales' => 3000, 'food_cost' => 600, 'gross_profit' => 2400, 'messaging_cost' => 16]);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $id, 'member_id' => 'm-1', 'broadcast_id' => 9, 'messaged_on' => '2026-09-30', 'first_ordered_on' => '2026-10-01']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $id, 'member_id' => 'm-2', 'broadcast_id' => 10, 'first_ordered_on' => '2026-10-21']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $id, 'member_id' => 'm-3', 'broadcast_id' => 10, 'channel' => 'whatsapp']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 1, 'broadcast_id' => 9, 'status' => 'sent', 'deliveries' => 1, 'day' => '2026-09-30']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 2, 'broadcast_id' => 10, 'status' => 'sent', 'deliveries' => 1, 'cost' => 8]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 2, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'not_on_whatsapp', 'deliveries' => 1]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 1, 'broadcast_id' => 9, 'channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'expired', 'deliveries' => 1, 'day' => '2026-09-30']);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 2, 'broadcast_id' => 10, 'pos_order_id' => 'o-1', 'business_date' => '2026-10-21', 'sales' => 3000]);
    // September's run's order, on October's 1st: September's sales, not October's.
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'automation_id' => $id, 'automation_run_id' => 1, 'broadcast_id' => 9, 'pos_order_id' => 'o-0', 'business_date' => '2026-10-01', 'sales' => 1000]);

    $this->get("/automations/{$id}")->assertInertia(fn ($page) => $page
        ->where('figures.month', ['from' => '2026-10-01', 'until' => '2026-10-28'])
        ->where('figures.result.sales', 3000)
        ->where('figures.result.messaging_cost', 16)
        ->where('figures.funnel.messaged', 2)
        ->where('figures.funnel.orderedAfter', 1)
        ->where('figures.sent', 1)
        ->where('figures.byChannel.funnel.sms.messaged', 1)
        ->where('figures.byChannel.funnel.whatsapp.messaged', 1)
        ->where('figures.byChannel.sales.sms', 3000)
        ->where('figures.failures', ['whatsapp' => ['not_on_whatsapp' => 1]])
        // By day, the days with any: the 20th's Members messaged, then the 21st's order; September's Member who
        // ordered on the 1st is not in this month's Response Rate, nor their order in its sales.
        ->count('figures.trend', 2)
        ->where('figures.trend.0.date', '2026-10-20')
        ->where('figures.trend.0.messaged', 2)
        ->where('figures.trend.0.responseRate', 0)
        // The day's 8 sen of messages, with nothing back yet.
        ->where('figures.trend.0.roi', -1)
        ->where('figures.trend.1.date', '2026-10-21')
        ->where('figures.trend.1.sales', 3000)
        ->where('figures.trend.1.responseRate', 0.5)
        ->count('figures.months', 2)
        ->where('figures.months.0', ['month' => '2026-10', 'messaged' => 2, 'ordered' => 1, 'rate' => 0.5, 'sales' => 3000, 'cost' => 16, 'roi' => (3000 - 16) / 16])
        ->where('figures.months.1.month', '2026-09')
        ->where('figures.months.1.messaged', 1)
        ->where('figures.months.1.sales', 1000));
});

test('another Tenant\'s Automation is not found', function () {
    $welcome = automation('welcome');
    signInToTenant(Tenant::factory()->create(['id' => 4]), ['marketer']);

    $this->get("/automations/{$welcome->id}")->assertNotFound();
});

test('this month\'s WhatsApp Delivered is its runs\' that went out this month, live from the app\'s own Deliveries (CP-35)', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'first_fired_at' => '2026-09-30T02:00:00Z']);
    $members = Member::factory()->for($this->tenant)->count(4)->create()->pluck('id')->all();
    // A run on 30 Sep at 23:30 in Malaysia is September's; the others, October's.
    $runs = [['2026-09-30T15:30:00Z', ['delivered']], ['2026-10-01T02:00:00Z', ['delivered', 'failed']], ['2026-10-20T02:00:00Z', ['delivered', 'sent']]];

    CurrentTenant::run(3, function () use ($welcome, $members, $runs): void {
        foreach ($runs as $i => [$at, $statuses]) {
            $run = AutomationRun::query()->create(['automation_id' => $welcome->id, 'moments' => count($statuses), 'members' => count($statuses), 'stale' => 0, 'capped' => 0]);
            $send = Broadcast::query()->create(['automation_run_id' => $run->id, 'send_at' => $at, 'status' => BroadcastStatus::Sent, 'sent_at' => $at, 'channels' => [MessageChannel::Whatsapp]]);
            $message = WhatsappMessage::query()->create([
                'broadcast_id' => $send->id, 'template_version_id' => 1, 'template_name' => 'welcome', 'language' => 'en',
                'content' => (new TemplateContent(TemplateCategory::Marketing, 'Welcome!', HeaderType::Text, 'Hungry House'))->toArray(), 'fills' => [],
            ]);

            foreach ($statuses as $j => $status) {
                WhatsappDelivery::query()->create(['whatsapp_message_id' => $message->id, 'member_id' => $members[$j + $i % 2], 'status' => $status, 'queued_at' => $at]);
            }
        }
    });

    $this->get("/automations/{$welcome->id}")->assertInertia(fn ($page) => $page
        ->where('figures.month', ['from' => '2026-10-01', 'until' => '2026-10-28'])
        ->where('figures.delivered', 2));
});
