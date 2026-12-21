<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\Repeat;
use App\Customer\Members\Member;
use App\Customer\Vouchers\VoucherStatus;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The top bar's notifications (CDP prototype v1.1 `notes()`, `wireBell`): Members slipping into Lapsing; what is coming
| up in the next 14 days; Campaigns ending in the next 7; Vouchers at 90 % of their cap; WhatsApp templates Meta
| rejected or is reviewing. One flat list, the latest day first, the module breaking ties. Today is Monday 7 Dec 2026
| in Malaysia, and the warehouse's facts are as of Sunday 6 Dec.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-12-06', '2026-12-06T18:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-12-07T02:00:00Z');
});

function notifications(): array
{
    return test()->getJson('/notifications')->assertOk()->json();
}

function campaignSending(string $name, string $sendAt, BroadcastStatus $status = BroadcastStatus::Scheduled, int $tenantId = 3): Broadcast
{
    return CurrentTenant::run($tenantId, function () use ($name, $sendAt, $status, $tenantId): Broadcast {
        $campaign = Campaign::query()->create(['name' => $name, 'created_by' => test()->user->id, 'status' => CampaignStatus::Scheduled, 'timing' => CampaignTiming::Once]);

        return $campaign->broadcasts()->create(['tenant_id' => $tenantId, 'send_at' => $sendAt, 'status' => $status, 'scheduled_by' => test()->user->id]);
    });
}

function campaignEnding(string $name, ?string $endsOn, array $attributes = []): Campaign
{
    return CurrentTenant::run(3, fn (): Campaign => Campaign::query()->create([
        'name' => $name,
        'created_by' => test()->user->id,
        'status' => CampaignStatus::Running,
        'timing' => CampaignTiming::Repeating,
        'repeat' => Repeat::Weekly,
        'starts_on' => '2026-11-01',
        'ends_on' => $endsOn,
        ...$attributes,
    ]));
}

function whatsappTemplate(string $name, TemplateStatus $status, ?string $rejection = null): WhatsappTemplate
{
    return CurrentTenant::run(3, function () use ($name, $status, $rejection): WhatsappTemplate {
        $template = WhatsappTemplate::query()->create(['name' => $name, 'meta_name' => str($name)->snake()->value(), 'language' => 'en', 'created_by' => test()->user->id]);
        $template->versions()->create([
            'number' => 1,
            ...(new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}.'))->columns(),
            'status' => $status,
            'rejection' => $rejection,
        ]);

        return $template;
    });
}

/** The Voucher with `issued` of its `cap` copies given to Members. */
function voucherIssued(string $name, int $issued, ?int $cap): int
{
    $voucher = makeVoucher(['name' => $name, 'status' => VoucherStatus::Active, 'cap_total' => $cap]);

    if ($issued > 0) {
        issueVoucher($voucher, ...Member::factory()->count($issued)->create(['tenant_id' => 3])->all());
    }

    return $voucher->id;
}

test('Members slipping: how many were Lapsing at the end of the day the facts are as of', function () {
    $this->user = signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::lifecycleDaily(3, ['2026-12-05' => ['lapsing' => 9], '2026-12-06' => ['lapsing' => 1204, 'at_risk' => 30]]);
    WarehouseMarts::lifecycleDaily(4, ['2026-12-06' => ['lapsing' => 77]]);

    expect(notifications()['items'])->toBe([[
        'id' => 'L-lapsing-2026-12-06',
        'module' => 'members',
        'day' => '2026-12-06',
        'title' => 'Members slipping',
        'when' => 'as at 6 Dec 2026',
        'line' => '1,204 members are Lapsing: quiet for 2 to 3 times their usual gap.',
        'href' => '/lifecycle',
    ]]);
});

test('no one Lapsing, or marts never built, is no news', function () {
    $this->user = signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::lifecycleDaily(3, ['2026-12-06' => ['active' => 10]]);

    expect(notifications())->toBe(['items' => [], 'unread' => false]);

    WarehouseMarts::fresh();
    WarehouseMarts::lifecycleDaily(3, ['2026-12-06' => ['lapsing' => 10]]);

    expect(notifications()['items'])->toBe([]);
});

test('coming up: Campaigns\' sends and Vouchers\' first days in the next 14 days, the latest first', function () {
    $this->user = signInToTenant($this->tenant, ['admin']);
    // 16:30 UTC on 7 Dec is half past midnight on 8 Dec in Malaysia; 15:59 UTC on 20 Dec is the 14th day's last minute.
    $tomorrow = campaignSending('Weekend Win Back', '2026-12-07T16:30:00Z');
    $last = campaignSending('Year End', '2026-12-20T15:59:00Z');
    campaignSending('Too far', '2026-12-20T16:00:00Z');
    campaignSending('Sent', '2026-12-08T02:00:00Z', BroadcastStatus::Sent);
    $starts = makeVoucher(['name' => 'Year End RM15 Off', 'status' => VoucherStatus::Active, 'valid_from' => '2026-12-14', 'valid_until' => '2027-01-31']);
    makeVoucher(['name' => 'Running already', 'status' => VoucherStatus::Active, 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-31']);
    makeVoucher(['name' => 'A draft', 'status' => VoucherStatus::Draft, 'valid_from' => '2026-12-10', 'valid_until' => '2026-12-31']);
    makeVoucher(['name' => 'Later', 'status' => VoucherStatus::Active, 'valid_from' => '2026-12-21', 'valid_until' => '2026-12-31']);

    expect(notifications()['items'])->toBe([
        ['id' => "U-send-{$last->id}-2026-12-20", 'module' => 'campaigns', 'day' => '2026-12-20', 'title' => 'Scheduled send', 'when' => '20 Dec 2026', 'line' => 'Year End sends.', 'href' => "/campaigns/{$last->campaign_id}"],
        ['id' => "U-voucher-{$starts->id}-2026-12-14", 'module' => 'vouchers', 'day' => '2026-12-14', 'title' => 'Voucher starts', 'when' => '14 Dec 2026', 'line' => 'Year End RM15 Off starts.', 'href' => "/vouchers/{$starts->id}"],
        ['id' => "U-send-{$tomorrow->id}-2026-12-08", 'module' => 'campaigns', 'day' => '2026-12-08', 'title' => 'Scheduled send', 'when' => '8 Dec 2026', 'line' => 'Weekend Win Back sends.', 'href' => "/campaigns/{$tomorrow->campaign_id}"],
    ]);
});

test('the loyalty programme\'s saved change, for staff who configure it, on the day it starts', function () {
    $this->user = signInToTenant($this->tenant, ['marketer']);
    enableLoyalty(since: '2026-06-01T00:00:00Z');
    $waiting = enableLoyalty(['starts_at' => '2026-12-14T16:00:00Z'], '2026-12-06T00:00:00Z');

    expect(notifications()['items'])->toBe([[
        'id' => "U-rules-{$waiting->version}-2026-12-15",
        'module' => 'loyalty',
        'day' => '2026-12-15',
        'title' => 'Rule change takes effect',
        'when' => '15 Dec 2026',
        'line' => 'The saved changes to the loyalty rules and tier benefits take effect.',
        'href' => '/loyalty',
    ]]);

    signInWithRoles($this->user, ['analyst']);
    expect(notifications()['items'])->toBe([]);
});

test('Campaigns ending in the next 7 days, today\'s included, but not one of a single day', function () {
    $this->user = signInToTenant($this->tenant, ['analyst']);
    $today = campaignEnding('Ends today', '2026-12-07');
    $week = campaignEnding('Ends in a week', '2026-12-14', ['timing' => CampaignTiming::SelfPromote, 'repeat' => null]);
    campaignEnding('Ends in 8 days', '2026-12-15');
    campaignEnding('Ended yesterday', '2026-12-06');
    campaignEnding('One day', '2026-12-09', ['timing' => CampaignTiming::SelfPromote, 'repeat' => null, 'starts_on' => '2026-12-09']);
    campaignEnding('Ended by staff', '2026-12-09', ['status' => CampaignStatus::Ended]);

    expect(notifications()['items'])->toBe([
        ['id' => "E-{$week->id}-2026-12-14", 'module' => 'campaigns', 'day' => '2026-12-14', 'title' => 'Campaign ends soon', 'when' => '14 Dec 2026', 'line' => 'Ends in a week ends on 14 Dec 2026.', 'href' => "/campaigns/{$week->id}"],
        ['id' => "E-{$today->id}-2026-12-07", 'module' => 'campaigns', 'day' => '2026-12-07', 'title' => 'Campaign ends soon', 'when' => '7 Dec 2026', 'line' => 'Ends today ends on 7 Dec 2026.', 'href' => "/campaigns/{$today->id}"],
    ]);
});

test('Vouchers whose copies given reach 90 % of their cap, with the Mobile App only', function () {
    $this->user = signInToTenant($this->tenant, ['analyst']);
    $near = voucherIssued('Teh Tarik', 9, 10);
    $full = voucherIssued('Kopi', 2, 2);
    voucherIssued('Below', 8, 10);
    voucherIssued('No cap', 5, null);

    expect(notifications()['items'])->toBe([
        ['id' => "C-{$full}", 'module' => 'vouchers', 'day' => '2026-12-07', 'title' => 'Voucher near its cap', 'when' => '2 of 2', 'line' => 'Kopi has no copies left to give.', 'href' => "/vouchers/{$full}"],
        ['id' => "C-{$near}", 'module' => 'vouchers', 'day' => '2026-12-07', 'title' => 'Voucher near its cap', 'when' => '9 of 10', 'line' => 'Teh Tarik has 1 copy left to give.', 'href' => "/vouchers/{$near}"],
    ]);

    signInWithRoles($this->user, ['analyst'], ['cdp']);
    expect(notifications()['items'])->toBe([]);
});

test('WhatsApp templates Meta rejected, with its reason, or is reviewing, for staff who manage Campaigns', function () {
    $this->user = signInToTenant($this->tenant, ['marketer']);
    $rejected = whatsappTemplate('Flash sale', TemplateStatus::Rejected, 'Too promotional for a Utility template.');
    $waiting = whatsappTemplate('Weekend deal', TemplateStatus::Waiting);
    whatsappTemplate('Approved', TemplateStatus::Approved);
    $archived = whatsappTemplate('Archived', TemplateStatus::Rejected);
    CurrentTenant::run(3, fn () => $archived->update(['archived_at' => now()]));

    expect(notifications()['items'])->toBe([
        ['id' => "T-{$rejected->latest->id}-rejected", 'module' => 'campaigns', 'day' => '2026-12-07', 'title' => 'WhatsApp template rejected', 'when' => 'rejected', 'line' => 'Flash sale: Too promotional for a Utility template.', 'href' => "/messaging/templates/{$rejected->id}"],
        ['id' => "T-{$waiting->latest->id}-waiting", 'module' => 'campaigns', 'day' => '2026-12-07', 'title' => 'WhatsApp template waiting for Meta', 'when' => 'waiting', 'line' => 'Weekend deal.', 'href' => "/messaging/templates/{$waiting->id}"],
    ]);

    signInWithRoles($this->user, ['support']);
    expect(notifications()['items'])->toBe([]);
});

test('one day\'s alerts go by module: Members, Campaigns, Vouchers, then the loyalty programme', function () {
    $this->user = signInToTenant($this->tenant, ['admin']);
    WarehouseMarts::refresh('2026-12-07', '2026-12-07T01:00:00Z');
    WarehouseMarts::lifecycleDaily(3, ['2026-12-07' => ['lapsing' => 3]]);
    voucherIssued('Teh Tarik', 1, 1);
    whatsappTemplate('Weekend deal', TemplateStatus::Waiting);

    expect(array_column(notifications()['items'], 'module'))->toBe(['members', 'campaigns', 'vouchers']);
});

test('the bell\'s dot shows while any alert is one the person has not seen; opening the panel marks them seen', function () {
    $this->user = signInToTenant($this->tenant, ['admin']);
    $other = signInToTenant($this->tenant, ['admin']);
    $this->actingAs($this->user);
    WarehouseMarts::lifecycleDaily(3, ['2026-12-06' => ['lapsing' => 3]]);

    expect(notifications()['unread'])->toBeTrue();

    $this->postJson('/notifications/read', ['ids' => ['L-lapsing-2026-12-06']])->assertNoContent();
    expect(notifications()['unread'])->toBeFalse();

    // A new alert brings the dot back; the one seen stays seen.
    whatsappTemplate('Weekend deal', TemplateStatus::Waiting);
    expect(notifications()['unread'])->toBeTrue();

    // Each person's own.
    $this->actingAs($other);
    $this->postJson('/notifications/read', ['ids' => []])->assertNoContent();
    expect(notifications()['unread'])->toBeTrue();
});

test('the read state takes a list of IDs, and is for staff signed in to the CDP', function () {
    $this->getJson('/notifications')->assertUnauthorized();
    $this->postJson('/notifications/read', ['ids' => ['x']])->assertUnauthorized();

    $this->user = signInToTenant($this->tenant, ['analyst']);
    $this->postJson('/notifications/read', ['ids' => 'x'])->assertUnprocessable();
    $this->postJson('/notifications/read', ['ids' => [['x']]])->assertUnprocessable();
    $this->postJson('/notifications/read')->assertUnprocessable();
});
