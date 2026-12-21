<?php

use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Genie\Period\PeriodToken;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Recency's band drawer (CDP v1.1 gaps W20; prototype v1.1 `recency-band.js`): a band's Members on the period's last
| day, their days quiet, their line beside All Members, where they came from and went since the day before the dates,
| their usual Order Channel, and the ways out to them by permission. Totals only.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2026-01-01');
});

/**
 * Each Member's stage spans, `[stage, started_on, ended_on, visited_on]`, and their usual Order Channel.
 *
 * @param  list<array{0: string, 1: string, 2: string|null, 3: string|null}>  $spans
 */
function bandMember(string $id, array $spans, ?string $channel = null, int $tenantId = 3): void
{
    WarehouseMarts::profile(['tenant_id' => $tenantId, 'member_id' => $id, 'main_channel' => $channel]);

    foreach ($spans as [$stage, $started, $ended, $visited]) {
        WarehouseMarts::stageSpan(['tenant_id' => $tenantId, 'member_id' => $id, 'stage' => $stage, 'started_on' => $started, 'ended_on' => $ended, 'visited_on' => $visited]);
    }
}

/**
 * The dates are 1 to 28 Oct, the day before them 30 Sep. Lapsing on 28 Oct: A, B, C and D, 38, 57, 23 and 18 days
 * quiet. Lapsing on 30 Sep: B, E and F.
 */
function lapsingBand(): void
{
    // Active on 30 Sep, Lapsing since.
    bandMember('A', [['active', '2026-09-20', '2026-10-10', '2026-09-20'], ['lapsing', '2026-10-11', null, '2026-09-20']], 'pos');
    // Lapsing all along.
    bandMember('B', [['lapsing', '2026-09-25', null, '2026-09-01']], 'app');
    // Had not visited on 30 Sep, then visited once.
    bandMember('C', [['never_visited', '2026-09-01', '2026-10-04', null], ['active', '2026-10-05', '2026-10-14', '2026-10-05'], ['lapsing', '2026-10-15', null, '2026-10-05']], 'pos');
    // Joined in the dates: no stage on 30 Sep. No usual channel.
    bandMember('D', [['active', '2026-10-10', '2026-10-19', '2026-10-10'], ['lapsing', '2026-10-20', null, '2026-10-10']]);
    // Lapsing on 30 Sep, then Active from two Visits: one Active span each.
    bandMember('E', [['lapsing', '2026-09-10', '2026-10-02', '2026-08-20'], ['active', '2026-10-03', '2026-10-19', '2026-10-03'], ['active', '2026-10-20', null, '2026-10-20']], 'mini_program');
    // Lapsing on 30 Sep, At risk since.
    bandMember('F', [['lapsing', '2026-09-15', '2026-10-10', '2026-08-25'], ['at_risk', '2026-10-11', null, '2026-08-25']], 'pos');
    // Two who joined and have not visited.
    bandMember('H', [['never_visited', '2026-10-20', null, null]]);
    bandMember('I', [['never_visited', '2026-10-20', null, null]]);
    // Another Tenant's, Lapsing on both days.
    bandMember('G', [['lapsing', '2026-09-01', null, '2026-08-01']], 'pos', 4);

    WarehouseMarts::lifecycleDaily(3, [
        '2026-09-30' => ['active' => 1, 'lapsing' => 3, 'never_visited' => 1],
        '2026-10-15' => ['active' => 2, 'lapsing' => 3, 'at_risk' => 1],
        '2026-10-28' => ['active' => 1, 'lapsing' => 4, 'at_risk' => 1, 'never_visited' => 2],
    ]);
    WarehouseMarts::lifecycleDaily(4, ['2026-10-28' => ['lapsing' => 9]]);
}

/**
 * 28 days of 0, with the days given (1 Oct is 0).
 *
 * @param  array<int, int>  $days
 * @return list<int>
 */
function bandDays(array $days): array
{
    return array_replace(array_fill(0, 28, 0), $days);
}

test('a band\'s Members on the last day, their days quiet, their line, where they came from and went, and their channels', function () {
    lapsingBand();
    lapsingSegment();

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()->assertExactJson([
        'period' => ['start' => '2026-10-01', 'end' => '2026-10-28', 'dayBefore' => '2026-09-30'],
        'stage' => 'lapsing',
        // The row's own: Lapsing's 4 of the four bands' 6, Never visited left out.
        'members' => 4,
        'share' => 4 / 6,
        // 18, 23, 38 and 57 days since each one's last Visit.
        'days' => ['median' => 23, 'low' => 18, 'high' => 57],
        // All Members are the four visited stages.
        'trend' => ['band' => bandDays([14 => 3, 27 => 4]), 'all' => bandDays([14 => 6, 27 => 6])],
        // C had not visited and D had not joined: No order yet.
        'cameFrom' => [['stage' => null, 'members' => 2], ['stage' => 'active', 'members' => 1], ['stage' => 'lapsing', 'members' => 1]],
        'wentTo' => [['stage' => 'active', 'members' => 1], ['stage' => 'lapsing', 'members' => 1], ['stage' => 'at_risk', 'members' => 1]],
        // No loyalty programme: no tiers.
        'tiers' => null,
        'channels' => [['key' => 'pos', 'members' => 2], ['key' => 'app', 'members' => 1], ['key' => null, 'members' => 1]],
        // An analyst can only view them.
        'actions' => ['message' => null, 'segment' => null, 'members' => '/members?filter%5Bstage%5D=lapsing'],
    ]);
});

test('the band follows the page\'s period: its last day and the day before its dates, whatever the compare', function () {
    lapsingBand();

    // 19 to 28 Oct: on 18 Oct A, B and C were Lapsing and D Active.
    $this->getJson('/lifecycle/recency/bands/lapsing?period=10')->assertOk()
        ->assertJsonPath('period', ['start' => '2026-10-19', 'end' => '2026-10-28', 'dayBefore' => '2026-10-18'])
        ->assertJsonPath('cameFrom', [['stage' => 'lapsing', 'members' => 3], ['stage' => 'active', 'members' => 1]])
        ->assertJsonPath('trend.band', [0, 0, 0, 0, 0, 0, 0, 0, 0, 4]);
    // Against the year before, still the day before the dates.
    $this->getJson('/lifecycle/recency/bands/lapsing?compare=year')->assertOk()
        ->assertJsonPath('period.dayBefore', '2026-09-30')
        ->assertJsonPath('wentTo', [['stage' => 'active', 'members' => 1], ['stage' => 'lapsing', 'members' => 1], ['stage' => 'at_risk', 'members' => 1]]);
    // 1 to 15 Oct: on 15 Oct, Active are D (5 days quiet; not joined on 30 Sep) and E (12; Lapsing then).
    $this->getJson('/lifecycle/recency/bands/active?period='.PeriodToken::format('2026-10-01', '2026-10-15'))->assertOk()
        ->assertJsonPath('period.end', '2026-10-15')
        ->assertJsonPath('members', 2)
        ->assertJsonPath('days', ['median' => 5, 'low' => 5, 'high' => 12])
        ->assertJsonPath('cameFrom', [['stage' => 'lapsing', 'members' => 1], ['stage' => null, 'members' => 1]]);
});

test('Came From and Went are null when the dates start on the first order, as there is no day before', function () {
    lapsingBand();
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-10-01');
    lapsingBand();

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()
        ->assertJsonPath('period.dayBefore', null)
        ->assertJsonPath('cameFrom', null)
        ->assertJsonPath('wentTo', null)
        ->assertJsonPath('members', 4);
});

test('By Tier counts each band Member at their tier on the last day, the lowest with none yet, most first (ties in the programme\'s order)', function () {
    lapsingBand();
    enableLoyalty();
    $span = fn (string $member, string $tier, string $from, ?string $to = null, int $tenantId = 3) => WarehouseMarts::tierSpan([
        'tenant_id' => $tenantId, 'member_id' => $member, 'tier' => $tier, 'started_on' => $from, 'ended_on' => $to,
    ]);
    // A moves up after 20 Oct, C before it; B has no tier yet; D is on a tier the programme no longer has.
    $span('A', 'SILVER', '2026-05-01', '2026-10-24');
    $span('A', 'GOLD', '2026-10-25');
    $span('C', 'BRONZE', '2026-09-01', '2026-10-09');
    $span('C', 'SILVER', '2026-10-10');
    $span('D', 'DIAMOND', '2026-10-15');
    // Another Tenant's Member B, on Platinum.
    $span('B', 'PLATINUM', '2026-01-01', null, 4);

    $this->getJson('/lifecycle/recency/bands/lapsing?period='.PeriodToken::format('2026-10-01', '2026-10-20'))->assertOk()
        ->assertJsonPath('tiers', [['key' => 'SILVER', 'members' => 2], ['key' => 'BRONZE', 'members' => 1], ['key' => 'DIAMOND', 'members' => 1]]);
    // Ties: the programme's order, lowest first, then a tier it no longer has.
    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()
        ->assertJsonPath('tiers', [['key' => 'BRONZE', 'members' => 1], ['key' => 'SILVER', 'members' => 1], ['key' => 'GOLD', 'members' => 1], ['key' => 'DIAMOND', 'members' => 1]]);
});

test('By Tier is null with the programme off or with no tiers, as there are none to show', function () {
    lapsingBand();
    WarehouseMarts::tierSpan(['tenant_id' => 3, 'member_id' => 'A', 'tier' => 'GOLD', 'started_on' => '2026-01-01']);

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()->assertJsonPath('tiers', null);

    enableLoyalty(['tiers' => []]);

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()->assertJsonPath('tiers', null);
});

test('the Mobile App\'s channel shows only with the Mobile App', function () {
    lapsingBand();
    signInToTenant($this->tenant, ['analyst'], ['cdp']);

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()
        ->assertJsonPath('channels', [['key' => 'pos', 'members' => 2], ['key' => null, 'members' => 1]]);
});

test('Message These Members and Save as Segment go with permission: a band\'s own Segment, or Add Campaign and the builder', function (string $role, bool $builds) {
    signInToTenant($this->tenant, [$role]);
    $lapsing = lapsingSegment();
    $dormant = CurrentTenant::run(3, fn () => Segment::query()->where('prebuilt_key', 'dormant')->firstOrFail());

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()->assertJsonPath('actions', [
        'message' => $builds ? "/campaigns/create?segment={$lapsing->id}" : null,
        'segment' => $builds ? ['href' => "/segments/{$lapsing->id}", 'existing' => true] : null,
        'members' => '/members?filter%5Bstage%5D=lapsing',
    ]);
    $this->getJson('/lifecycle/recency/bands/dormant')->assertOk()
        ->assertJsonPath('actions.message', $builds ? "/campaigns/create?segment={$dormant->id}" : null);
    // No Segment of its own (Active Members asks for 2 Visits too): Add Campaign's goals, the band named as v1.1 does.
    $this->getJson('/lifecycle/recency/bands/at_risk')->assertOk()->assertJsonPath('actions', [
        'message' => $builds ? '/campaigns/create?stage=at_risk' : null,
        'segment' => $builds ? ['href' => '/segments/create?stage=at_risk', 'existing' => false] : null,
        'members' => '/members?filter%5Bstage%5D=at_risk',
    ]);
    $this->getJson('/lifecycle/recency/bands/active')->assertOk()
        ->assertJsonPath('actions.message', $builds ? '/campaigns/create?stage=active' : null);

    if ($builds) {
        // Add Campaign opens on its goals with the band named.
        $this->get('/campaigns/create?stage=at_risk')->assertOk()->assertInertia(fn ($page) => $page->component('Campaigns/Goals'));
        $this->get("/campaigns/create?segment={$lapsing->id}")->assertRedirect();
    }
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('before the first build the drawer is empty, and when the warehouse cannot be read it is a 503', function () {
    WarehouseMarts::fresh();

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertOk()->assertExactJson([
        'period' => null, 'stage' => 'lapsing', 'members' => 0, 'share' => null, 'days' => null, 'trend' => ['band' => [], 'all' => []],
        'cameFrom' => null, 'wentTo' => null, 'tiers' => null, 'channels' => [],
        'actions' => ['message' => null, 'segment' => null, 'members' => '/members?filter%5Bstage%5D=lapsing'],
    ]);

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->getJson('/lifecycle/recency/bands/lapsing')->assertStatus(503);
});

test('only the four bands open: Never visited and anything else are not found', function (string $band) {
    $this->getJson("/lifecycle/recency/bands/{$band}")->assertNotFound();
})->with(['never_visited', 'quiet', 'Lapsing']);
