<?php

use App\Automations\Automation;
use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Members\AuditAction;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Messaging\SmsMessage;
use App\Customer\Orders\PosOrder;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushMessage;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

test('an admin exports a Member\'s profile, consent history, POS orders (voided ones too) and audit trail, and the export is audited', function () {
    $tenant = Tenant::factory()->create(['name' => 'Hungry House']);
    $member = Member::factory()->for($tenant)->withConsent(['sms' => true, 'email' => false])->create(['phone' => '60123456789', 'first_name' => 'Aishah']);
    PosOrder::factory()->visitOf($member)->create(['pos_order_id' => 'ORD-1', 'outlet_id' => 'OUT-12', 'collected' => 2948, 'completed_at' => now()->subHour()]);
    PosOrder::factory()->visitOf($member)->create(['pos_order_id' => 'ORD-2', 'voided_at' => '2026-10-20T05:00:00Z', 'completed_at' => now()->subHours(2)]);
    PosOrder::factory()->for($tenant)->create();
    $user = signInToTenant($tenant, ['admin']);
    CurrentTenant::run($tenant->id, fn () => MemberAudit::query()->create([
        'member_id' => $member->id, 'user_id' => $user->id, 'action' => AuditAction::Edited, 'changes' => ['fields' => ['first_name']], 'recorded_at' => now(),
    ]));

    $response = $this->post("/members/{$member->id}/export")
        ->assertOk()
        ->assertHeader('Content-Disposition', "attachment; filename=\"member-{$member->id}.json\"");

    expect($response->json())
        ->tenant->toBe('Hungry House')
        ->member->phone->toBe('+60123456789')
        ->member->first_name->toBe('Aishah')
        ->member->joined_outlet_id->toBe('outlet-1')
        ->consent_history->toHaveCount(2)
        ->consent_history->{0}->outlet_id->toBe('outlet-1')
        ->consent_history->{0}->pos_staff_id->toBe('staff-1')
        ->orders->toHaveCount(2)
        ->orders->{0}->pos_order_id->toBe('ORD-1')
        ->orders->{0}->outlet_id->toBe('OUT-12')
        ->orders->{0}->collected->toBe(2948)
        ->orders->{0}->voided_at->toBeNull()
        ->orders->{1}->pos_order_id->toBe('ORD-2')
        ->orders->{1}->voided_at->toBe('2026-10-20T05:00:00+00:00')
        ->audit_trail->toHaveCount(1)
        ->audit_trail->{0}->action->toBe('edited');

    CurrentTenant::run($tenant->id, function () use ($user) {
        $export = MemberAudit::query()->latest('id')->first();
        expect($export->action->value)->toBe('exported')->and($export->user_id)->toBe($user->id);
    });
});

test('the export lists every Campaign and Automation message sent to the Member, oldest first, with what came of it; tests are not theirs (HITL 50)', function () {
    $this->travelTo('2026-11-04T04:00:00Z');
    $tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $member = Member::factory()->for($tenant)->create();
    $user = signInToTenant($tenant, ['admin']);
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'created_by' => $user->id]));
    $segment = lapsingSegment();
    $sent = CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => now(),
        'status' => BroadcastStatus::Sent, 'scheduled_by' => $user->id, 'recipients' => 1, 'sent_at' => now(), 'channels' => [MessageChannel::Sms],
    ]));
    $automation = CurrentTenant::run(3, fn () => Automation::query()->create(['name' => 'Welcome', 'trigger' => 'welcome', 'timing' => 'right_away', 'offer' => 'voucher', 'voucher_id' => makeVoucher()->id, 'created_by' => $user->id, 'active_since' => now()]));
    $run = CurrentTenant::run(3, fn () => AutomationRun::query()->create(['automation_id' => $automation->id, 'moments' => 1, 'members' => 1, 'stale' => 0, 'capped' => 0]));
    $welcome = CurrentTenant::run(3, fn () => Broadcast::query()->create([
        'automation_run_id' => $run->id, 'send_at' => now(), 'status' => BroadcastStatus::Sent, 'sent_at' => now(), 'channels' => [MessageChannel::Push],
    ]));

    CurrentTenant::run(3, function () use ($member, $sent, $welcome, $user): void {
        // Handed to SMS: the number has no WhatsApp (ADR-046).
        $whatsapp = WhatsappMessage::query()->create([
            'broadcast_id' => $sent->id, 'template_version_id' => 1, 'template_name' => 'we_miss_you', 'language' => 'en',
            'content' => (new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}, we miss you.', HeaderType::Text, 'Hungry House'))->toArray(),
            'fills' => ['first_name' => ['source' => 'first_name', 'fallback' => 'there']],
        ]);
        WhatsappDelivery::query()->create([
            'whatsapp_message_id' => $whatsapp->id, 'member_id' => $member->id, 'status' => 'failed', 'failure_reason' => 'not_on_whatsapp',
            'failure' => 'Number not on WhatsApp', 'handed_on' => true, 'queued_at' => now()->subHours(4), 'sent_at' => now()->subHours(4), 'failed_at' => now()->subHours(4),
        ]);
        $sms = SmsMessage::query()->create(['broadcast_id' => $sent->id, 'text' => 'Hungry House: we miss you', 'encoding' => 'ascii']);
        SmsDelivery::query()->create(['sms_message_id' => $sms->id, 'member_id' => $member->id, 'status' => 'delivered', 'queued_at' => now()->subHours(3), 'sent_at' => now()->subHours(3), 'delivered_at' => now()->subHours(2)]);
        $push = PushMessage::query()->create(['broadcast_id' => $welcome->id, 'title' => 'Welcome', 'body' => 'RM5 off your next visit', 'opens' => 'home']);
        PushDelivery::query()->create(['push_message_id' => $push->id, 'member_id' => $member->id, 'status' => 'skipped', 'skip_reason' => 'no_device', 'fallback_sms' => true, 'queued_at' => now()->subHour()]);
        $test = SmsMessage::query()->create(['test_by' => $user->id, 'text' => 'A test', 'encoding' => 'ascii']);
        SmsDelivery::query()->create(['sms_message_id' => $test->id, 'member_id' => $member->id, 'status' => 'sent', 'queued_at' => now(), 'sent_at' => now()]);
    });

    $messages = $this->post("/members/{$member->id}/export")->assertOk()->json('messages');

    expect($messages)->toBe([
        [
            'channel' => 'whatsapp', 'from' => 'campaign', 'from_name' => 'Win back', 'title' => 'Hungry House', 'text' => 'Hi {{first_name}}, we miss you.',
            'status' => 'failed', 'skip_reason' => null, 'failure' => 'Number not on WhatsApp', 'fallback_sms' => false,
            'queued_at' => '2026-11-04T00:00:00+00:00', 'sent_at' => '2026-11-04T00:00:00+00:00', 'delivered_at' => null,
        ],
        [
            'channel' => 'sms', 'from' => 'campaign', 'from_name' => 'Win back', 'title' => null, 'text' => 'Hungry House: we miss you',
            'status' => 'delivered', 'skip_reason' => null, 'failure' => null, 'fallback_sms' => false,
            'queued_at' => '2026-11-04T01:00:00+00:00', 'sent_at' => '2026-11-04T01:00:00+00:00', 'delivered_at' => '2026-11-04T02:00:00+00:00',
        ],
        [
            'channel' => 'push', 'from' => 'automation', 'from_name' => 'Welcome', 'title' => 'Welcome', 'text' => 'RM5 off your next visit',
            'status' => 'skipped', 'skip_reason' => 'no_device', 'failure' => null, 'fallback_sms' => true,
            'queued_at' => '2026-11-04T03:00:00+00:00', 'sent_at' => null, 'delivered_at' => null,
        ],
    ]);
});

test('the export lists the delivery addresses the Member keeps in the app, with when each was added and last changed (HITL 11)', function () {
    $tenant = Tenant::factory()->create(['name' => 'Hungry House']);
    $this->freezeSecond();
    $member = Member::factory()->for($tenant)->create();
    $address = giveAddress($member, ['line2' => 'Unit 3-2']);
    signInToTenant($tenant, ['admin']);

    expect($this->post("/members/{$member->id}/export")->assertOk()->json('addresses'))->toBe([[
        'id' => $address->id, 'label' => 'home', 'line1' => '12, Jalan Telawi 3', 'line2' => 'Unit 3-2', 'postcode' => '59100',
        'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur', 'primary' => true,
        'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String(),
    ]]);
});

test('the Member\'s own edits are on the exported trail by no one: they name no staff', function () {
    $tenant = Tenant::factory()->create(['name' => 'Hungry House']);
    $this->freezeSecond();
    $member = Member::factory()->for($tenant)->create();
    giveAddress($member);
    signInToTenant($tenant, ['admin']);

    expect($this->post("/members/{$member->id}/export")->assertOk()->json('audit_trail'))->toEqual([[
        'action' => 'self_edited', 'changes' => ['fields' => ['addresses'], 'address' => 'added', 'source' => 'app'], 'by' => null, 'recorded_at' => now()->toIso8601String(),
    ]]);
});

test('exporting needs members.export', function () {
    $tenant = Tenant::factory()->create();
    $member = Member::factory()->for($tenant)->create();
    signInToTenant($tenant, ['support']);

    $this->post("/members/{$member->id}/export")->assertForbidden();
    $this->assertDatabaseCount(MemberAudit::class, 0);
});
