<?php

use App\Models\Tenant;
use App\Models\User;
use App\Segments\EvaluateSegment;
use App\Segments\EvaluateSegments;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentMembership;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * A Tenant's own Segment of the Members in the given Lifecycle Stages.
 *
 * @param  list<string>  $stages
 */
function stageSegment(array $stages = ['lapsing'], int $tenantId = 3, string $name = 'Lapsing'): Segment
{
    $user = User::factory()->for(Tenant::query()->findOrFail($tenantId))->create();

    return CurrentTenant::run($tenantId, fn (): Segment => app(SaveSegment::class)->create(
        $name, null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => $stages]]]), $user,
    ));
}

/**
 * A Member in the profile mart at this Lifecycle Stage.
 */
function memberAt(string $stage, int $tenantId = 3): string
{
    return WarehouseMarts::profile(['tenant_id' => $tenantId, 'lifecycle_stage' => $stage])['member_id'];
}

/**
 * The Segment's periods: [member ID, entered on, entered version, exited on], oldest first.
 *
 * @return list<array{string, string, int, string|null}>
 */
function periods(Segment $segment): array
{
    return CurrentTenant::run($segment->tenant_id, fn (): array => SegmentMembership::query()->where('segment_id', $segment->id)
        ->with('segment.versions')->orderBy('id')->get()
        ->map(fn (SegmentMembership $row): array => [
            $row->member_id,
            $row->entered_on->toDateString(),
            $row->segment->versions->firstWhere('id', $row->entered_version_id)->version,
            $row->exited_on?->toDateString(),
        ])->all());
}

/**
 * The Segment's runs: [as-of date, version, members, entered, exited].
 *
 * @return list<array{string, int, int, int, int}>
 */
function runs(Segment $segment): array
{
    return CurrentTenant::run($segment->tenant_id, fn (): array => SegmentRun::query()->where('segment_id', $segment->id)
        ->with('segmentVersion')->orderBy('as_of_date')->get()
        ->map(fn (SegmentRun $run): array => [$run->as_of_date->toDateString(), $run->segmentVersion->version, $run->members, $run->entered, $run->exited])->all());
}

function evaluate(): void
{
    test()->artisan(EvaluateSegments::class)->assertSuccessful();
}

test('a first run opens a period for each match; the next day\'s run closes the leavers\' and opens the newcomers\'', function () {
    $segment = stageSegment();
    $stays = memberAt('lapsing');
    $leaves = memberAt('lapsing');
    $joins = memberAt('active');
    memberAt('dormant');

    WarehouseMarts::refresh('2026-10-25');
    evaluate();

    expect(collect(periods($segment))->sortBy(0)->values()->all())->toEqual(collect([
        [$stays, '2026-10-25', 1, null],
        [$leaves, '2026-10-25', 1, null],
    ])->sortBy(0)->values()->all());

    WarehouseMarts::updateProfile($leaves, ['lifecycle_stage' => 'at_risk']);
    WarehouseMarts::updateProfile($joins, ['lifecycle_stage' => 'lapsing']);
    WarehouseMarts::refresh('2026-10-26');
    evaluate();

    $byMember = collect(periods($segment))->keyBy(0);
    expect($byMember[$stays])->toEqual([$stays, '2026-10-25', 1, null])
        ->and($byMember[$leaves])->toEqual([$leaves, '2026-10-25', 1, '2026-10-26'])
        ->and($byMember[$joins])->toEqual([$joins, '2026-10-26', 1, null])
        ->and(runs($segment))->toEqual([['2026-10-25', 1, 2, 2, 0], ['2026-10-26', 1, 2, 1, 1]]);

    // A Member who comes back gets a new period.
    WarehouseMarts::updateProfile($leaves, ['lifecycle_stage' => 'lapsing']);
    WarehouseMarts::refresh('2026-10-27');
    evaluate();

    expect(collect(periods($segment))->where(0, $leaves)->values()->all())
        ->toEqual([[$leaves, '2026-10-25', 1, '2026-10-26'], [$leaves, '2026-10-27', 1, null]]);
});

test('a second run for the same date changes nothing, and nothing is queued until the as-of date moves', function () {
    $segment = stageSegment();
    memberAt('lapsing');
    Queue::fake();

    evaluate();
    Queue::assertNothingPushed();

    WarehouseMarts::refresh('2026-10-26');
    evaluate();
    Queue::assertPushed(EvaluateSegment::class, fn (EvaluateSegment $job): bool => $job->segmentId === $segment->id && $job->tenantId === 3);

    // Run it, then once more for the same date, as a duplicate job would.
    $job = new EvaluateSegment(3, $segment->id);
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
    expect(runs($segment))->toEqual([['2026-10-26', 1, 1, 1, 0]])
        ->and(periods($segment))->toHaveCount(1);

    Queue::fake();
    evaluate();
    Queue::assertNothingPushed();
});

test('a run uses the latest version; Members who stay keep the version they entered with', function () {
    $segment = stageSegment();
    $lapsing = memberAt('lapsing');
    $atRisk = memberAt('at_risk');
    WarehouseMarts::refresh('2026-10-25');
    evaluate();

    $user = User::factory()->for($this->tenant)->create();
    CurrentTenant::run(3, fn () => app(SaveSegment::class)->update(
        $segment->refresh(), 'Lapsing', null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk']]]]), $user,
    ));
    WarehouseMarts::refresh('2026-10-26');
    evaluate();

    expect(collect(periods($segment))->keyBy(0)->all())->toEqual([
        $lapsing => [$lapsing, '2026-10-25', 1, null],
        $atRisk => [$atRisk, '2026-10-26', 2, null],
    ])->and(runs($segment))->toEqual([['2026-10-25', 1, 1, 1, 0], ['2026-10-26', 2, 2, 1, 0]]);
});

test('archiving closes the open periods at the next run; after that an archived Segment is not run', function () {
    $segment = stageSegment();
    $member = memberAt('lapsing');
    WarehouseMarts::refresh('2026-10-25');
    evaluate();

    CurrentTenant::run(3, fn () => $segment->refresh()->forceFill(['archived_at' => now()])->save());
    WarehouseMarts::refresh('2026-10-26');
    evaluate();

    expect(periods($segment))->toEqual([[$member, '2026-10-25', 1, '2026-10-26']])
        ->and(runs($segment))->toEqual([['2026-10-25', 1, 1, 1, 0], ['2026-10-26', 1, 0, 0, 1]]);

    WarehouseMarts::refresh('2026-10-27');
    Queue::fake();
    evaluate();
    Queue::assertNothingPushed();
});

test('Tenants never mix: each Segment sees only its own Tenant\'s Members', function () {
    $ours = stageSegment();
    $theirs = stageSegment(tenantId: 4);
    $ourMember = memberAt('lapsing');
    $theirMember = memberAt('lapsing', 4);
    WarehouseMarts::refresh('2026-10-26');

    evaluate();

    expect(periods($ours))->toEqual([[$ourMember, '2026-10-26', 1, null]])
        ->and(periods($theirs))->toEqual([[$theirMember, '2026-10-26', 1, null]])
        ->and(CurrentTenant::run(4, fn () => SegmentMembership::query()->pluck('tenant_id')->unique()->all()))->toBe([4]);
});

test('a run that read the marts across a rebuild is released and records nothing', function () {
    $segment = stageSegment();
    memberAt('lapsing');
    WarehouseMarts::refresh('2026-10-25');
    // The night's build lands while the run reads the Members.
    Event::listen(QueryExecuted::class, function (QueryExecuted $query): void {
        if ($query->connectionName === 'warehouse' && str_contains($query->sql, 'cdp_member_profile')) {
            WarehouseMarts::refresh('2026-10-26');
        }
    });

    $job = (new EvaluateSegment(3, $segment->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertReleased(60);
    expect(runs($segment))->toBe([])->and(periods($segment))->toBe([]);
});

test('runs never change, and a Member has one open period per Segment', function () {
    $segment = stageSegment();
    $member = memberAt('lapsing');
    WarehouseMarts::refresh('2026-10-26');
    evaluate();

    expect(fn () => CurrentTenant::run(3, fn () => SegmentRun::query()->sole()->update(['members' => 9])))->toThrow(QueryException::class)
        ->and(fn () => CurrentTenant::run(3, fn () => SegmentMembership::query()->create([
            'segment_id' => $segment->id, 'member_id' => $member, 'entered_on' => '2026-10-26', 'entered_version_id' => $segment->latestVersion->id,
        ])))->toThrow(QueryException::class);
});
