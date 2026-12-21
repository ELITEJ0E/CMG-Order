<?php

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignResult;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\WarehouseMarts;

/*
| Campaign Results (slice 11): what the orders that used a Campaign's or an Automation's Voucher brought in, against
| what it cost, from the warehouse as of the last Closed Day (D9). Since slice 10b the mart has a row per Campaign
| Broadcast; a Campaign's results are its Broadcasts' summed (D12). The mart's food cost and gross profit are kept but
| not read since Results Settings was retired (K10, HITL 103).
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function sentCampaign(array $attributes = []): Campaign
{
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'voucher_id' => makeVoucher()->id, 'created_by' => test()->user->id, ...$attributes]));
    sentBroadcast($campaign);

    return $campaign;
}

function sentBroadcast(Campaign $campaign, string $sentAt = '2026-10-20T02:00:00Z'): Broadcast
{
    $segment = lapsingSegment();

    return CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => $sentAt,
        'status' => BroadcastStatus::Sent, 'scheduled_by' => $campaign->created_by, 'recipients' => 10, 'sent_at' => $sentAt,
    ]));
}

/**
 * The mart's row for the Campaign's only Broadcast.
 *
 * @param  array<string, mixed>  $facts
 */
function broadcastResult(Campaign $campaign, array $facts = []): void
{
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => CurrentTenant::run(3, fn () => $campaign->broadcasts()->sole()->id), ...$facts]);
}

/**
 * @param  array<string, mixed>  $facts
 */
function result(array $facts = []): CampaignResult
{
    return CampaignResult::fromRow((object) [
        'offer' => 'voucher', 'vouchers_issued' => 10, 'orders' => 2, 'sales' => 7000, 'voucher_discount' => 1000,
        'messaging_cost' => '48.0000', 'members_reached' => 10,
        'already_complete' => 0, 'completed' => 0, 'points_given' => 0, ...$facts,
    ]);
}

test('ROI is sales before the discount less the cost, over the cost (HITL 93); without a cost there is none', function () {
    // Cost: 1,000 discount + 48 messaging = 1,048. ROI: (7,000 − 1,048) ÷ 1,048.
    expect(result()->roi(1.0))->toEqualWithDelta(5952 / 1048, 1e-9)
        ->and(result()->cost(1.0))->toBe(1048.0)
        // A loss: (500 sales − 1,600 cost of 1,000 discount and 600 messaging) ÷ 1,600.
        ->and(result(['sales' => 500, 'messaging_cost' => '600'])->roi(1.0))->toEqualWithDelta(-1100 / 1600, 1e-9)
        // A cash voucher is a cost, never off sales: (7,000 − 1,248) ÷ 1,248.
        ->and(result(['cash_voucher_paid' => 200])->roi(1.0))->toEqualWithDelta(5752 / 1248, 1e-9)
        // Points at their cash value, and a self-promote Campaign's Promotion Spend: 1,048 + 100 points × 2 sen + 1,000.
        ->and(result(['points_given' => 100])->cost(2.0, 1000))->toBe(2248.0)
        ->and(result(['points_given' => 100])->roi(2.0, 1000))->toEqualWithDelta((7000 - 2248) / 2248, 1e-9)
        ->and(result(['voucher_discount' => 0, 'messaging_cost' => '0'])->roi(1.0))->toBeNull()
        // A fraction of a sen is kept for ROI, and rounded where it is shown (D7).
        ->and(result(['messaging_cost' => '25.5000'])->toArray(1.0))->toMatchArray(['messaging_cost' => 26, 'cost' => 1026]);
});

test('a profile offer shows its completion rate and cost per completion, never an ROI (slice 13g, D19)', function () {
    $profile = result([
        'offer' => 'profile', 'vouchers_issued' => 0, 'voucher_discount' => 0, 'orders' => 0, 'sales' => 0, 'members_reached' => 40, 'already_complete' => 5, 'completed' => 10, 'points_given' => 1000,
    ]);

    expect($profile->roi(1.0))->toBeNull()
        ->and($profile->toArray(1.0))->toMatchArray([
            'members_reached' => 40, 'already_complete' => 5, 'completed' => 10, 'completion_rate' => 0.25,
            'points_given' => 1000, 'points_cost' => 1000, 'cost' => 1048, 'cost_per_completion' => 105, 'roi' => null,
        ])
        ->and(result(['offer' => 'profile', 'completed' => 0, 'members_reached' => 0])->toArray(1.0))
        ->toMatchArray(['completion_rate' => null, 'cost_per_completion' => null]);
});

test('a sent Campaign shows its results as of the last Closed Day, the Tenant\'s own', function () {
    $campaign = sentCampaign();
    WarehouseMarts::refresh('2026-10-28');
    broadcastResult($campaign, [
        'vouchers_issued' => 10, 'orders' => 2, 'sales' => 7000, 'voucher_discount' => 1000,
        'food_cost' => 2560, 'gross_profit' => 4440, 'messaging_cost' => 48, 'food_cost_percent' => 32,
    ]);
    broadcastResult($campaign, ['tenant_id' => 4, 'orders' => 99, 'sales' => 99000]);

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->component('Campaigns/Show')
        ->where('figures.asOf', '2026-10-28')
        ->where('figures.unavailable', false)
        ->where('figures.result', fn ($result) => collect($result)->only(['vouchers_issued', 'orders', 'sales', 'voucher_discount', 'messaging_cost', 'cost'])->all()
            === ['vouchers_issued' => 10, 'orders' => 2, 'sales' => 7000, 'voucher_discount' => 1000, 'messaging_cost' => 48, 'cost' => 1048]
            // Food cost and gross profit are in the mart, but no page shows them (HITL 103).
            && collect($result)->keys()->intersect(['food_cost', 'gross_profit', 'food_cost_percent'])->isEmpty()
            // (7,000 sales − 1,048 cost) ÷ 1,048.
            && abs($result['roi'] - 5952 / 1048) < 1e-9)
        ->where('can', ['manage' => true, 'mobileApp' => true, 'vouchers' => true]));
});

test('a Campaign\'s results are its sends\' summed (slice 10b, D12)', function () {
    $campaign = sentCampaign();
    $first = CurrentTenant::run(3, fn () => $campaign->broadcasts()->sole());
    $second = sentBroadcast($campaign, '2026-10-24T02:00:00Z');
    CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $first->segment_id, 'segment_version_id' => $first->segment_version_id, 'send_at' => '2026-10-30T02:00:00Z',
        'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $this->user->id,
    ]));
    WarehouseMarts::refresh('2026-10-28');
    foreach ([[$first, 1, 2000, 500], [$second, 2, 5000, 1000]] as [$broadcast, $orders, $sales, $discount]) {
        WarehouseMarts::campaignResult([
            'tenant_id' => 3, 'campaign_id' => $campaign->id, 'broadcast_id' => $broadcast->id, 'vouchers_issued' => 5, 'orders' => $orders, 'sales' => $sales,
            'voucher_discount' => $discount, 'gross_profit' => $sales - $discount, 'food_cost' => 0, 'food_cost_percent' => 0,
        ]);
    }

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('figures.result.orders', 3)
        ->where('figures.result.sales', 7000)
        ->where('figures.result.vouchers_issued', 10)
        ->where('sends', fn ($sends) => collect($sends)->pluck('status')->all() === ['sent', 'sent', 'scheduled']));
});

test('an SMS-only Campaign with no orders yet has its messaging cost, all of it lost (D2; HITL 93)', function () {
    $campaign = sentCampaign(['voucher_id' => null]);
    WarehouseMarts::refresh('2026-10-28');
    broadcastResult($campaign, ['messaging_cost' => '16.0000']);

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('figures.result.messaging_cost', 16)
        ->where('figures.result.orders', 0)
        // (0 sales − 16 cost) ÷ 16.
        ->where('figures.result.roi', -1));
});

test('before the warehouse is first built, or when it cannot be read, the Campaign page still opens', function () {
    $campaign = sentCampaign();

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('figures', ['asOf' => null, 'unavailable' => false]));

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get("/campaigns/{$campaign->id}")->assertOk()->assertInertia(fn ($page) => $page->where('figures', ['asOf' => null, 'unavailable' => true]));
});

test('All Campaigns shows sales and ROI for the Campaigns that have results', function () {
    $reported = sentCampaign();
    $tooRecent = sentCampaign(['name' => 'Yesterday']);
    WarehouseMarts::refresh('2026-10-28');
    broadcastResult($reported, [
        'orders' => 1, 'sales' => 3000, 'voucher_discount' => 500,
        'gross_profit' => 2040, 'food_cost' => 960, 'food_cost_percent' => 32,
    ]);

    $this->get('/campaigns')->assertInertia(fn ($page) => $page
        ->where("figures.byCampaign.{$reported->id}.sales", 3000)
        // (3,000 sales − 500 discount) ÷ 500.
        ->where("figures.byCampaign.{$reported->id}.roi", fn ($roi) => abs($roi - 2500 / 500) < 1e-9)
        ->missing("figures.byCampaign.{$tooRecent->id}"));
});

test('an Automation shows its runs\' results this month, and By Trigger Month summed by the month they were sent, newest first', function () {
    $automation = CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => 'Welcome', 'trigger' => 'welcome', 'timing' => 'right_away', 'offer' => 'voucher', 'voucher_id' => makeVoucher()->id, 'created_by' => $this->user->id,
        'active_since' => now(), 'first_fired_at' => now(),
    ]));
    WarehouseMarts::refresh('2026-10-28');
    foreach ([[1, '2026-09-30', 1, 2000], [2, '2026-10-01', 1, 3000], [3, '2026-10-28', 2, 4000]] as [$run, $sentOn, $orders, $sales]) {
        WarehouseMarts::campaignResult([
            'tenant_id' => 3, 'automation_id' => $automation->id, 'automation_run_id' => $run, 'sent_on' => $sentOn,
            'vouchers_issued' => $orders, 'orders' => $orders, 'sales' => $sales, 'voucher_discount' => 500 * $orders, 'messaging_cost' => 8,
        ]);
    }
    WarehouseMarts::campaignResult(['tenant_id' => 4, 'automation_id' => $automation->id, 'automation_run_id' => 4, 'orders' => 50]);

    $this->get("/automations/{$automation->id}")->assertInertia(fn ($page) => $page->component('Automations/Show')
        ->where('automation.name', 'Welcome')
        ->where('figures.month', ['from' => '2026-10-01', 'until' => '2026-10-28'])
        ->where('figures.result.orders', 3)
        ->where('figures.result.sales', 7000)
        ->where('figures.result.messaging_cost', 16)
        ->where('figures.result.cost', 1516)
        // October's runs: (7,000 sales − 1,516 cost of 1,500 discount and 16 messaging) ÷ 1,516; no Food Cost % needed.
        ->where('figures.result.roi', fn ($roi) => abs($roi - 5484 / 1516) < 1e-9)
        ->where('figures.months.0.month', '2026-10')
        ->where('figures.months.0.sales', 7000)
        ->where('figures.months.0.cost', 1516)
        ->where('figures.months.1.month', '2026-09')
        ->where('figures.months.1.sales', 2000)
        ->count('figures.months', 2));
});

test('orders stored before slice 11 get their gross and discounts from their latest completion, or from the Voucher the CDP confirmed', function () {
    $migration = require database_path('migrations/customer/2026_10_29_000003_add_sales_to_pos_orders.php');
    // The push and WhatsApp tables' triggers use the function this migration creates, so they come off first and back after.
    $push = require database_path('migrations/customer/2026_11_08_000000_create_push_tables.php');
    $whatsapp = require database_path('migrations/customer/2026_11_30_000002_create_whatsapp_tables.php');
    $customer = DB::connection('customer');
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('customer');

    try {
        $whatsapp->down();
        $push->down();
        $migration->down();

        foreach (['ORD-1' => 3520, 'ORD-2' => 2000, 'ORD-3' => 1500] as $orderId => $collected) {
            $customer->table('pos_orders')->insert([
                'tenant_id' => 3, 'pos_order_id' => $orderId, 'order_version' => 1, 'outlet_id' => 'OUT-1', 'business_date' => '2026-10-01',
                'completed_at' => '2026-10-01T04:00:00Z', 'channel' => 'pos', 'order_type' => 'dine_in', 'collected' => $collected, 'currency' => 'MYR',
                'captured_offline' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([1 => ['gross' => 1000, 'collected' => 1000], 2 => ['gross' => 4000, 'promotion_discount' => 300, 'voucher_discount' => 500, 'collected' => 3520]] as $version => $totals) {
            $customer->table('pos_events')->insert([
                'tenant_id' => 3, 'event_id' => (string) Str::uuid(), 'event_type' => 'OrderCompleted', 'event_version' => 1, 'occurred_at' => now(),
                'payload' => json_encode(['data' => ['pos_order_id' => 'ORD-1', 'order_version' => $version, 'totals' => $totals]]),
                'status' => 'processed', 'received_at' => now(), 'processed_at' => now(),
            ]);
        }
        $member = Member::factory()->create(['tenant_id' => 3]);
        foreach (['confirmed', 'released'] as $status) {
            $customer->table('reservations')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => 3, 'kind' => 'voucher', 'member_id' => $member->id, 'pos_order_id' => 'ORD-2', 'outlet_id' => 'OUT-1',
                'discount' => 500, 'currency' => 'MYR', 'status' => $status, 'expires_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $migration->up();
        $push->up();
        $whatsapp->up();
    } finally {
        DB::setDefaultConnection($default);
    }

    expect($customer->table('pos_orders')->orderBy('pos_order_id')->get(['pos_order_id', 'gross', 'promotion_discount', 'voucher_discount'])->map(fn ($order) => (array) $order)->all())->toBe([
        ['pos_order_id' => 'ORD-1', 'gross' => 4000, 'promotion_discount' => 300, 'voucher_discount' => 500],
        ['pos_order_id' => 'ORD-2', 'gross' => 2500, 'promotion_discount' => 0, 'voucher_discount' => 500],
        ['pos_order_id' => 'ORD-3', 'gross' => 1500, 'promotion_discount' => 0, 'voucher_discount' => 0],
    ]);
});
