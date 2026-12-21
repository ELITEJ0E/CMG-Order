<?php

use App\Models\Tenant;
use App\Warehouse\LifecycleHistory;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Where Members Slip (CDP hi-fi v1.0 `recency-detail.html`; HITL 3 group A, A7, HITL 19), on the Recency Distribution's
| page: by the outlet a Member joined at and by order channel, the Members on the last day and those who stepped down
| from Active in the dates, against the period before. The period is the 28 days to 28 Oct; the one before 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
});

/**
 * A Member's profile and their stage periods, each `[stage, started_on, ended_on|null]`.
 *
 * @param  array<string, mixed>  $facts
 * @param  list<array{0: string, 1: string, 2: string|null}>  $periods
 */
function slipMember(array $facts, array $periods, int $tenantId = 3): void
{
    $member = WarehouseMarts::profile(['tenant_id' => $tenantId, 'join_source' => 'pos', ...$facts])['member_id'];

    foreach ($periods as [$stage, $from, $to]) {
        WarehouseMarts::stagePeriod(['tenant_id' => $tenantId, 'member_id' => $member, 'stage' => $stage, 'started_on' => $from, 'ended_on' => $to]);
    }
}

test('each outlet and channel counts its Members on the last day and those who stepped down from Active in the dates, against the period before', function () {
    // A slipped in the dates; B in the period before, and came back; D slipped in the dates and slipped further, once.
    slipMember(['joined_outlet_id' => 'OUT-1', 'first_channel' => 'pos'], [['active', '2026-01-05', '2026-10-15'], ['lapsing', '2026-10-16', null]]);
    slipMember(['joined_outlet_id' => 'OUT-1', 'join_source' => 'app'], [['active', '2026-02-01', '2026-09-09'], ['lapsing', '2026-09-10', '2026-10-09'], ['active', '2026-10-10', null]]);
    // C joined in the dates and is Active; D's step from Lapsing to At risk is not from Active.
    slipMember(['joined_outlet_id' => 'OUT-2', 'first_channel' => 'pos'], [['never_visited', '2026-10-05', '2026-10-11'], ['active', '2026-10-12', null]]);
    slipMember(['joined_outlet_id' => 'OUT-2', 'join_source' => 'mini_program', 'first_channel' => 'mini_program'],
        [['active', '2026-03-01', '2026-10-01'], ['lapsing', '2026-10-02', '2026-10-20'], ['at_risk', '2026-10-21', null]]);
    // E joined in the app at no outlet, and never ordered: in no outlet's row, and under the channel they joined through.
    slipMember(['joined_outlet_id' => null, 'join_source' => 'app'], [['never_visited', '2026-09-10', null]]);
    // F joined after the last day; another Tenant's Member slipped at OUT-1.
    slipMember(['joined_outlet_id' => 'OUT-2', 'first_channel' => 'pos'], [['never_visited', '2026-10-29', null]]);
    slipMember(['joined_outlet_id' => 'OUT-1', 'first_channel' => 'pos'], [['active', '2026-01-01', '2026-10-09'], ['lapsing', '2026-10-10', null]], tenantId: 4);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/recency?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('slips.outlet', [
            ['key' => 'OUT-1', 'now' => ['members' => 2, 'slipping' => 1], 'before' => ['members' => 2, 'slipping' => 1]],
            ['key' => 'OUT-2', 'now' => ['members' => 2, 'slipping' => 1], 'before' => ['members' => 1, 'slipping' => 0]],
        ])
        ->where('slips.channel', [
            ['key' => 'app', 'now' => ['members' => 2, 'slipping' => 0], 'before' => ['members' => 2, 'slipping' => 1]],
            ['key' => 'mini_program', 'now' => ['members' => 1, 'slipping' => 1], 'before' => ['members' => 1, 'slipping' => 0]],
            ['key' => 'pos', 'now' => ['members' => 2, 'slipping' => 1], 'before' => ['members' => 1, 'slipping' => 0]],
        ])
        ->where('outletNames', []));
});

test('with the period before cut by the first order, nothing is compared', function () {
    DB::connection(WarehouseMarts::FIXTURES)->table(LifecycleHistory::TENANT_HISTORY)->where('tenant_id', 3)->update(['first_order_on' => '2026-09-20']);
    slipMember(['joined_outlet_id' => 'OUT-1', 'first_channel' => 'pos'], [['active', '2026-09-20', '2026-10-15'], ['lapsing', '2026-10-16', null]]);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/recency?period=28')->assertInertia(fn ($page) => $page
        ->where('slips.outlet', [['key' => 'OUT-1', 'now' => ['members' => 1, 'slipping' => 1], 'before' => null]]));
});

test('a step down on the dates\' first or last day counts, to Dormant too, and a Member who slips twice counts once', function () {
    // On the first day, to Dormant; on the last day; twice in the dates; and one the day before the dates, not in them.
    slipMember(['joined_outlet_id' => 'OUT-1'], [['active', '2026-01-01', '2026-09-30'], ['dormant', '2026-10-01', null]]);
    slipMember(['joined_outlet_id' => 'OUT-1'], [['active', '2026-01-01', '2026-10-27'], ['lapsing', '2026-10-28', null]]);
    slipMember(['joined_outlet_id' => 'OUT-1'], [['active', '2026-01-01', '2026-10-04'], ['lapsing', '2026-10-05', '2026-10-09'], ['active', '2026-10-10', '2026-10-19'], ['lapsing', '2026-10-20', null]]);
    slipMember(['joined_outlet_id' => 'OUT-1'], [['active', '2026-01-01', '2026-09-29'], ['lapsing', '2026-09-30', null]]);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/recency?period=28')->assertInertia(fn ($page) => $page
        ->where('slips.outlet', [['key' => 'OUT-1', 'now' => ['members' => 4, 'slipping' => 3], 'before' => ['members' => 4, 'slipping' => 1]]]));
});
