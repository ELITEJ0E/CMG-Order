<?php

namespace App\Analytics;

use App\Segments\SegmentFacts;
use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The Recency Distribution (slice 12): the current Tenant's Members by days since their last Visit, stacked by
 * Lifecycle Stage, for every Member or one Rhythm. The days are counted in bins up to 180, then one bin for the rest.
 * Measured against each Member's stage gap instead, the stages fall in fixed bands: Active up to 2x, Lapsing to 3x,
 * At risk to 4x, then Dormant. A Rhythm's Members are its Segment's, read through SegmentFacts (D9).
 */
final readonly class RecencyDistribution
{
    public const BIN_DAYS = [1, 3, 7];

    /** v1.1 opens on 3-day bars (`recency-detail.html` `bucket=3`). */
    public const DEFAULT_BIN_DAYS = 3;

    /** Days quiet from which every Member is in one last bin. */
    public const DAYS_CAP = 180;

    /** The gap axis's bins, in multiples of the stage gap, and where its last bin starts. */
    public const GAP_STEP = 0.25;

    public const GAP_CAP = 6;

    public function __construct(private SegmentFacts $facts) {}

    /**
     * @return array{bins: list<array{from: int, to: int|null}>, stages: array<string, list<int>>, neverVisited: int}
     *
     * @throws TenantNotSet
     */
    public function byDays(CarbonImmutable $asOf, ?Rhythm $rhythm, int $binDays): array
    {
        $binDays = in_array($binDays, self::BIN_DAYS, true) ? $binDays : self::DEFAULT_BIN_DAYS;
        $last = intdiv(self::DAYS_CAP + $binDays - 1, $binDays);
        $bins = array_map(fn (int $bin): array => $bin === $last
            ? ['from' => self::DAYS_CAP, 'to' => null]
            : ['from' => $bin * $binDays, 'to' => min(($bin + 1) * $binDays, self::DAYS_CAP) - 1], range(0, $last));

        return $this->count($asOf, $rhythm, $bins, sprintf(
            'case when (?::date - last_visit_on) >= %d then %d else (?::date - last_visit_on) / %d end',
            self::DAYS_CAP, $last, $binDays,
        ), [$asOf->toDateString(), $asOf->toDateString()]);
    }

    /**
     * @return array{bins: list<array{from: float, to: float|null}>, stages: array<string, list<int>>, neverVisited: int}
     *
     * @throws TenantNotSet
     */
    public function byGap(CarbonImmutable $asOf, ?Rhythm $rhythm): array
    {
        $last = (int) (self::GAP_CAP / self::GAP_STEP);
        $bins = array_map(fn (int $bin): array => [
            'from' => $bin * self::GAP_STEP,
            'to' => $bin === $last ? null : ($bin + 1) * self::GAP_STEP,
        ], range(0, $last));

        return $this->count($asOf, $rhythm, $bins, sprintf(
            'least(floor((?::date - last_visit_on) / stage_gap_days / %F), %d)::integer',
            self::GAP_STEP, $last,
        ), [$asOf->toDateString()]);
    }

    /**
     * @param  list<array<string, mixed>>  $bins
     * @param  list<mixed>  $bindings
     * @return array{bins: list<array<string, mixed>>, stages: array<string, list<int>>, neverVisited: int}
     */
    private function count(CarbonImmutable $asOf, ?Rhythm $rhythm, array $bins, string $bin, array $bindings): array
    {
        $binned = $this->members($asOf, $rhythm)
            ->whereNotNull('last_visit_on')
            ->selectRaw("({$bin}) as bin, lifecycle_stage", $bindings);
        $counts = $binned->newQuery()
            ->fromSub($binned, 'binned')
            ->groupBy('bin', 'lifecycle_stage')
            ->selectRaw('bin, lifecycle_stage, count(*) as members')
            ->get()
            ->groupBy('lifecycle_stage');

        return [
            'bins' => $bins,
            'stages' => collect(Stage::visited())->mapWithKeys(function (Stage $stage) use ($counts, $bins): array {
                $byBin = $counts->get($stage->value, collect())->pluck('members', 'bin');

                return [$stage->value => array_map(fn (int $bin): int => (int) $byBin->get($bin, 0), array_keys($bins))];
            })->all(),
            // A Member who joined after the as-of date is not counted yet, as in the stage history.
            'neverVisited' => $this->members($asOf, $rhythm)
                ->whereNull('last_visit_on')
                ->where('joined_on', '<=', $asOf->toDateString())
                ->count(),
        ];
    }

    /**
     * Each Rhythm's Members who have visited, on the as-of date: the chart's Members when it is picked (v1.1
     * `rhythmCounts`, "Weekly, 1,234").
     *
     * @return array<string, int>
     *
     * @throws TenantNotSet
     */
    public function rhythmCounts(CarbonImmutable $asOf): array
    {
        return collect(Rhythm::cases())
            ->mapWithKeys(fn (Rhythm $rhythm): array => [$rhythm->value => $this->members($asOf, $rhythm)->whereNotNull('last_visit_on')->count()])
            ->all();
    }

    private function members(CarbonImmutable $asOf, ?Rhythm $rhythm): Builder
    {
        return $this->facts->matching(BucketRules::rules(null, $rhythm), $asOf);
    }
}
