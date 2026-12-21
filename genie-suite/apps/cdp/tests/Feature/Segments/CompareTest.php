<?php

use App\Models\Tenant;
use App\Models\User;
use App\Segments\EvaluateSegment;
use App\Segments\EvaluateSegments;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentComparison;
use App\Segments\SegmentFacts;
use App\Segments\SegmentRun;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * @param  list<string>  $stages
 */
function stageRules(array $stages): Rules
{
    return Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => $stages]]]);
}

/**
 * A Tenant's own Segment of the Members in the given Lifecycle Stages.
 *
 * @param  list<string>  $stages
 */
function compareSegment(string $name, array $stages, int $tenantId = 3): Segment
{
    $user = User::factory()->for(Tenant::query()->findOrFail($tenantId))->create();

    return CurrentTenant::run($tenantId, fn (): Segment => app(SaveSegment::class)->create($name, null, stageRules($stages), $user));
}

/**
 * A Member at this Lifecycle Stage with these days of Visits: [business date, Day Part, Visits, collected], and the order
 * channel if not POS.
 *
 * @param  list<array{0: string, 1: string, 2: int, 3: int, 4?: string}>  $days
 */
function compareMember(string $stage, array $days = [], int $tenantId = 3): string
{
    $member = WarehouseMarts::profile(['tenant_id' => $tenantId, 'lifecycle_stage' => $stage])['member_id'];

    foreach ($days as $day) {
        [$date, $dayPart, $visits, $collected] = $day;
        WarehouseMarts::daily(['tenant_id' => $tenantId, 'member_id' => $member, 'business_date' => $date, 'day_part' => $dayPart, 'channel' => $day[4] ?? 'pos', 'visits' => $visits, 'collected' => $collected]);
    }

    return $member;
}

function evaluateForCompare(): void
{
    test()->artisan(EvaluateSegments::class)->assertSuccessful();
}

/** A float prop within a hair of the expected value. */
function near(float $expected): Closure
{
    return fn (mixed $value): bool => is_numeric($value) && abs((float) $value - $expected) < 1e-9;
}

test('a summary is the matching Members\' Visits in the 91 days to the as-of date, with who visited, when in the day and through which channel', function () {
    // The window is 2026-07-28 to 2026-10-26, both included.
    compareMember('lapsing', [['2026-10-26', 'lunch', 2, 6000], ['2026-07-28', 'dinner', 1, 2000, 'app'], ['2026-07-27', 'lunch', 5, 9000]]);
    compareMember('lapsing');
    compareMember('active', [['2026-10-26', 'breakfast', 1, 1000]]);
    compareMember('lapsing', [['2026-10-26', 'lunch', 4, 4000]], tenantId: 4);

    $summary = fn (Rules $rules): array => CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->summary($rules, CarbonImmutable::parse('2026-10-26')));

    expect($summary(stageRules(['lapsing'])))->toBe(['visits' => 3, 'collected' => 8000, 'visitingMembers' => 1, 'dayPartVisits' => ['lunch' => 2, 'dinner' => 1], 'channelVisits' => ['pos' => 2, 'app' => 1]])
        ->and($summary(Rules::everyone()))->toBe(['visits' => 4, 'collected' => 9000, 'visitingMembers' => 2, 'dayPartVisits' => ['breakfast' => 1, 'lunch' => 2, 'dinner' => 1], 'channelVisits' => ['pos' => 3, 'app' => 1]])
        ->and($summary(stageRules(['dormant'])))->toBe(['visits' => 0, 'collected' => 0, 'visitingMembers' => 0, 'dayPartVisits' => [], 'channelVisits' => []]);
});

test('a Segment\'s Main Order Channels are those with about a tenth of its Visits or more, most first', function () {
    expect(SegmentComparison::mainChannels(['pos' => 60, 'app' => 31, 'mini_program' => 9]))->toBe(['pos', 'app'])
        ->and(SegmentComparison::mainChannels(['app' => 10, 'pos' => 10, 'mini_program' => 80]))->toBe(['mini_program', 'app', 'pos'])
        ->and(SegmentComparison::mainChannels([]))->toBe([]);
});

test('each run records what its Members did for Compare; an archived Segment\'s closing run records none', function () {
    $segment = compareSegment('Lapsing', ['lapsing']);
    $archived = compareSegment('Old', ['lapsing']);
    compareMember('lapsing', [['2026-10-20', 'tea', 2, 3000], ['2026-10-21', 'tea', 1, 1000, 'app']]);
    WarehouseMarts::refresh('2026-10-25');
    evaluateForCompare();
    CurrentTenant::run(3, fn () => $archived->forceFill(['archived_at' => now()])->save());
    WarehouseMarts::refresh('2026-10-26');

    evaluateForCompare();

    $run = fn (Segment $segment): array => CurrentTenant::run(3, fn (): array => SegmentRun::query()->where('segment_id', $segment->id)->latest('as_of_date')->firstOrFail()
        ->only(['members', 'visits', 'collected', 'visiting_members', 'day_part_visits', 'channel_visits']));

    // jsonb keeps its keys in its own order, so the channels are compared by key (Main Order Channels sorts them).
    expect($run($segment))->toEqual(['members' => 1, 'visits' => 3, 'collected' => 4000, 'visiting_members' => 1, 'day_part_visits' => ['tea' => 3], 'channel_visits' => ['pos' => 2, 'app' => 1]])
        ->and($run($archived))->toBe(['members' => 0, 'visits' => 0, 'collected' => 0, 'visiting_members' => 0, 'day_part_visits' => [], 'channel_visits' => []]);
});

test('Compare shows every Segment that isn\'t archived by its latest run, against all the Tenant\'s Members, read-only for analysts', function () {
    $active = compareSegment('Regulars', ['active']);
    $lapsing = compareSegment('Slipping', ['lapsing']);
    $archived = compareSegment('Archived', ['active']);
    compareMember('lapsing', [['2026-10-01', 'lunch', 1, 3000]]);
    compareMember('lapsing');
    foreach (range(1, 3) as $ignored) {
        compareMember('active', [['2026-10-20', 'dinner', 3, 4500]]);
    }
    compareSegment('Kopi lovers', ['active'], tenantId: 4);
    WarehouseMarts::refresh('2026-10-26');
    evaluateForCompare();
    CurrentTenant::run(3, fn () => $archived->forceFill(['archived_at' => now()])->save());
    // Saved since the last run, its first run still queued.
    Queue::fake([EvaluateSegment::class]);
    $fresh = compareSegment('Fresh', ['never_visited']);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/segments')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Segments/Compare')
        ->where('canBuild', false)
        ->where('asOf', '2026-10-26')
        ->where('unavailable', false)
        // 10 Visits by 5 Members over 91 days; RM165.00 for 10 Visits.
        ->where('baseline.members', 5)
        ->where('baseline.visitsPerMonth', near(10 / 5 * 30.4 / 91))
        ->where('baseline.spendPerVisit', near(1650))
        ->has('segments', 3)
        ->where('segments.0.id', $active->id)
        ->where('segments.0.members', 3)
        ->where('segments.0.share', near(0.6))
        ->where('segments.0.visitsPerMonth', near(9 / 3 * 30.4 / 91))
        ->where('segments.0.spendPerVisit', near(1500))
        ->where('segments.0.mainDayPart', 'dinner')
        ->where('segments.0.figures', true)
        ->where('segments.0.olderVersion', false)
        ->where('segments.0.asOf', '2026-10-26')
        ->where('segments.1.id', $lapsing->id)
        ->where('segments.1.members', 2)
        ->where('segments.1.visitsPerMonth', near(1 / 2 * 30.4 / 91))
        ->where('segments.1.spendPerVisit', near(3000))
        ->where('segments.1.mainDayPart', 'lunch')
        ->where('segments.2.id', $fresh->id)
        ->where('segments.2.members', null)
        ->where('segments.2.figures', false)
        // RM135.00 over the 91 days, in an average month.
        ->where('segments.0.salesPerMonth', near(13500 * 30.4 / 91))
        ->where('baseline.salesPerMonth', near(16500 * 30.4 / 91))
        ->where('segments.0.mainChannels', ['pos'])
        ->where('segments.2.mainChannels', null)
        ->missing('kpis'));
});

test('Compare Segments shows the picked Segments side by side, each bar against the largest of all, and the three largest with figures when none is picked', function () {
    $active = compareSegment('Regulars', ['active']);
    $lapsing = compareSegment('Slipping', ['lapsing']);
    $everyone = compareSegment('Everyone', ['active', 'lapsing', 'never_visited']);
    compareSegment('No one', ['dormant']);
    $archived = compareSegment('Archived', ['active']);
    compareMember('lapsing', [['2026-10-01', 'lunch', 1, 3000]]);
    compareMember('never_visited');
    foreach (range(1, 3) as $ignored) {
        compareMember('active', [['2026-10-20', 'dinner', 3, 4500]]);
    }
    compareSegment('Kopi lovers', ['active'], tenantId: 4);
    WarehouseMarts::refresh('2026-10-26');
    evaluateForCompare();
    CurrentTenant::run(3, fn () => $archived->forceFill(['archived_at' => now()])->save());
    signInToTenant($this->tenant, ['analyst']);

    // An archived Segment, another Tenant's, an unknown one and a repeat are left out; four at most.
    $this->get("/segments/compare?s={$lapsing->id},{$archived->id},999999,{$active->id},{$lapsing->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Segments/SideBySide')
        ->where('canBuild', false)
        ->where('asOf', '2026-10-26')
        ->has('segments', 2)
        ->where('segments.0.id', $lapsing->id)
        ->where('segments.0.name', 'Slipping')
        ->where('segments.0.rules.all.0.fact', 'lifecycle_stage')
        ->where('segments.0.members', 1)
        ->where('segments.0.spendPerVisit', near(3000))
        ->where('segments.0.asOf', '2026-10-26')
        ->where('segments.1.id', $active->id)
        ->where('segments.1.members', 3)
        // The largest over every Segment that isn't archived: Everyone's Members, Regulars' visits, Slipping's order.
        ->where('largest.members', near(5))
        ->where('largest.visitsPerMonth', near(9 / 3 * 30.4 / 91))
        ->where('largest.spendPerVisit', near(3000))
        ->where('largest.salesPerMonth', near(16500 * 30.4 / 91)));

    // None picked: the three largest with figures, as Segment Performance's Compare opens; No one has no Members.
    $this->get('/segments/compare')->assertOk()->assertInertia(fn ($page) => $page
        ->has('segments', 3)
        ->where('segments.0.id', $everyone->id)
        ->where('segments.1.id', $active->id)
        ->where('segments.2.id', $lapsing->id));

    signInToTenant($this->tenant, ['marketer']);
    $this->get("/segments/compare?s={$lapsing->id}")->assertOk()->assertInertia(fn ($page) => $page->where('canBuild', true)->has('segments', 1));
});

test('the latest run without figures shows its Members and says the figures come with the next run', function () {
    $old = compareSegment('From before', ['lapsing']);
    WarehouseMarts::refresh('2026-10-26');
    CurrentTenant::run(3, fn () => SegmentRun::query()->create([
        'segment_id' => $old->id, 'segment_version_id' => $old->latestVersion->id, 'as_of_date' => '2026-10-26',
        'members' => 7, 'entered' => 7, 'exited' => 0, 'ran_at' => now(),
    ]));
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/segments')->assertInertia(fn ($page) => $page
        ->where('segments.0.members', 7)
        ->where('segments.0.figures', false)
        ->where('segments.0.visitsPerMonth', null)
        ->where('segments.0.mainDayPart', null)
        ->where('segments.0.salesPerMonth', null));
});

test('a Segment edited since its last run says its figures are the earlier version\'s', function () {
    $edited = compareSegment('Edited', ['active']);
    compareMember('active', [['2026-10-20', 'lunch', 1, 1000]]);
    WarehouseMarts::refresh('2026-10-26');
    evaluateForCompare();
    $user = signInToTenant($this->tenant, ['marketer']);
    CurrentTenant::run(3, fn () => app(SaveSegment::class)->update($edited->refresh(), 'Edited', null, stageRules(['active', 'lapsing']), $user));

    $this->get('/segments')->assertInertia(fn ($page) => $page
        ->where('canBuild', true)
        ->where('segments.0.olderVersion', true)
        ->where('segments.0.figures', true)
        ->where('segments.0.members', 1));
});

test('before the first build and when the warehouse cannot be read, Compare still lists the Segments', function () {
    $segment = compareSegment('Regulars', ['active']);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/segments')->assertOk()->assertInertia(fn ($page) => $page
        ->where('asOf', null)->where('baseline', null)->where('unavailable', false)->where('segments.0.members', null));

    compareMember('active', [['2026-10-20', 'lunch', 1, 1000]]);
    WarehouseMarts::refresh('2026-10-26');
    evaluateForCompare();
    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get('/segments')->assertOk()->assertInertia(fn ($page) => $page
        ->where('unavailable', true)
        ->where('baseline', null)
        ->where('segments.0.id', $segment->id)
        ->where('segments.0.members', 1)
        ->where('segments.0.share', null)
        ->where('cadences', null));
});

test('the Visit Cadences hold every Member once, with their sales a month, each opening its Prebuilt Segment for builders', function () {
    SyncPrebuiltSegments::forTenant(3);
    foreach ([[5, 'lunch'], [5, 'dinner'], [20, 'tea'], [null, 'lunch']] as [$gap, $dayPart]) {
        $member = WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active', 'usual_gap_days' => $gap])['member_id'];
        WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $member, 'business_date' => '2026-10-20', 'day_part' => $dayPart, 'visits' => 1, 'collected' => 9100]);
    }
    WarehouseMarts::refresh('2026-10-26');
    signInToTenant($this->tenant, ['marketer']);

    $weekly = CurrentTenant::run(3, fn (): Segment => Segment::query()->where('prebuilt_key', 'weekly_regulars')->sole());

    $this->get('/segments')->assertInertia(fn ($page) => $page
        ->where('cadences.0.key', 'weekly')
        ->where('cadences.0.members', 2)
        ->where('cadences.0.salesPerMonth', near(18200 * 30.4 / 91))
        ->where('cadences.0.href', "/segments/{$weekly->id}")
        ->where('cadences.2.key', 'monthly')
        ->where('cadences.2.members', 1)
        ->where('cadences.4.key', 'not_known_yet')
        ->where('cadences.4.members', 1)
        ->where('cadences.4.href', '/segments/create?rhythm=not_known_yet'));

    signInToTenant($this->tenant, ['analyst']);

    $this->get('/segments')->assertInertia(fn ($page) => $page->where('cadences.0.href', null));
});
