<?php

namespace App\Segments;

use App\Analytics\BucketRules;
use App\Analytics\Rhythm;
use App\Tenancy\TenantNotSet;
use App\Warehouse\FactsAsOf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Segments;
use Illuminate\Database\QueryException;

/**
 * The Segments' figures for Segment Performance (slice 12, D13, D15; CDP hi-fi `segments.html`) and All Segments: what
 * each one's latest run recorded, the same figures for all the Tenant's Members (the shares and the All Members row),
 * and the Visit Cadences. The runs are in the CDP's database; only the baseline and the cadences read the warehouse,
 * so when that fails the Segments still show.
 */
final readonly class SegmentComparison
{
    /** Days in an average month, for visits per Member per month. */
    private const DAYS_PER_MONTH = 30.4;

    /** A channel is a main one with this share of the Visits or more (CDP prototype v1.1 `all-segments.html`). */
    public const MAIN_CHANNEL_SHARE = 0.1;

    public function __construct(private SegmentFacts $facts) {}

    /**
     * Segment Performance: every Segment that isn't archived, largest first, the baseline, and the Visit Cadences.
     *
     * @return array{asOf: string|null, unavailable: bool, baseline: array{members: int, visitsPerMonth: float|null, spendPerVisit: float|null, salesPerMonth: float}|null, segments: list<array<string, mixed>>, cadences: list<array{rhythm: Rhythm, members: int, salesPerMonth: float}>|null}
     *
     * @throws TenantNotSet
     */
    public function read(): array
    {
        $figures = $this->figures(Segment::query()->active()->with('latestVersion')->get());
        $rows = collect($figures['segments'])
            ->sortBy([['members', 'desc'], fn (array $a, array $b): int => strcasecmp($a['name'], $b['name'])])
            ->values();

        return [
            ...$figures,
            'segments' => $rows->all(),
            'cadences' => $figures['asOf'] === null ? null : $this->cadences(CarbonImmutable::parse($figures['asOf'])),
        ];
    }

    /**
     * The Segments' figures from each one's latest run, keyed by id, and the baseline their shares read (All Segments
     * and Compare). The Segments come with their latest version.
     *
     * @param  Segments<int, Segment>  $segments
     * @return array{asOf: string|null, unavailable: bool, baseline: array{members: int, visitsPerMonth: float|null, spendPerVisit: float|null, salesPerMonth: float}|null, segments: array<int, array<string, mixed>>}
     *
     * @throws TenantNotSet
     */
    public function figures(Segments $segments): array
    {
        [$asOf, $baseline, $unavailable] = $this->baseline();

        $runs = SegmentRun::query()
            ->selectRaw('distinct on (segment_id) *')
            ->whereIn('segment_id', $segments->modelKeys())
            ->orderBy('segment_id')
            ->orderByDesc('as_of_date')
            ->get()
            ->keyBy('segment_id');

        return [
            'asOf' => $asOf,
            'unavailable' => $unavailable,
            'baseline' => $baseline,
            'segments' => $segments
                ->mapWithKeys(fn (Segment $segment): array => [$segment->id => $this->row($segment, $runs->get($segment->id), $baseline)])
                ->all(),
        ];
    }

    /**
     * The Tenant's Members over the same 91 days, as of the warehouse's latest as-of date.
     *
     * @return array{0: string|null, 1: array{members: int, visitsPerMonth: float|null, spendPerVisit: float|null, salesPerMonth: float}|null, 2: bool}
     *
     * @throws TenantNotSet
     */
    private function baseline(): array
    {
        try {
            $asOf = FactsAsOf::latest();

            if ($asOf === null) {
                return [null, null, false];
            }

            $members = $this->facts->count(Rules::everyone(), $asOf->date);
            $summary = $this->facts->summary(Rules::everyone(), $asOf->date);

            return [$asOf->date->toDateString(), [
                'members' => $members,
                'visitsPerMonth' => self::visitsPerMonth($summary['visits'], $members),
                'spendPerVisit' => self::spendPerVisit($summary['collected'], $summary['visits']),
                'salesPerMonth' => self::salesPerMonth($summary['collected']),
            ], false];
        } catch (QueryException $exception) {
            report($exception);

            return [null, null, true];
        }
    }

    /**
     * @param  array{members: int}|null  $baseline
     * @return array<string, mixed>
     */
    private function row(Segment $segment, ?SegmentRun $run, ?array $baseline): array
    {
        $figures = $run === null ? null : self::runFigures($run);

        return [
            'id' => $segment->id,
            'name' => $segment->displayName(),
            'prebuilt' => $segment->isPrebuilt(),
            // The run's Members, or none before the first run.
            'members' => $run?->members,
            'share' => $run === null || ! $baseline || $baseline['members'] === 0 ? null : $run->members / $baseline['members'],
            'asOf' => $run?->as_of_date->toDateString(),
            // The run used an older version than the latest: the next run catches up.
            'olderVersion' => $run !== null && $run->segment_version_id !== $segment->latestVersion->id,
            'figures' => $run !== null && $run->visits !== null,
            'visitsPerMonth' => $figures['visitsPerMonth'] ?? null,
            'spendPerVisit' => $figures['spendPerVisit'] ?? null,
            'salesPerMonth' => $figures['salesPerMonth'] ?? null,
            'mainDayPart' => $run !== null && $run->visits !== null ? DayPart::main($run->day_part_visits ?? [])?->value : null,
            'mainChannels' => $run?->channel_visits === null ? null : self::mainChannels($run->channel_visits),
        ];
    }

    /**
     * A run's Main Order Channels (CDP prototype v1.1 `all-segments.html`): the order channels with about a tenth of its
     * Visits or more, most first.
     *
     * @param  array<string, int>  $channelVisits
     * @return list<string>
     */
    public static function mainChannels(array $channelVisits): array
    {
        $total = array_sum($channelVisits);
        $main = array_filter($channelVisits, fn (int $visits): bool => $total > 0 && $visits / $total >= self::MAIN_CHANNEL_SHARE);
        uksort($main, fn (string $a, string $b): int => [$main[$b], $a] <=> [$main[$a], $b]);

        return array_keys($main);
    }

    /**
     * What one run says about its Segment (Segment Performance's figures, and the Segment page's Segment Trend): its
     * Members, and what they did over the 91 days to the run's date. A run from before slice 12c recorded no visits,
     * so it has only its Members. Room to Grow is the sales a month one more order a month from every Member would add
     * (Members × Average Order). Without spend in the 91 days (Dormant, CDP prototype v1.1 `seg-history.js` `has`),
     * the Segment has no Visits a Month, Average Order, Sales a Month or Room to Grow: none, rather than 0.0 and RM 0.
     *
     * @return array{members: int, visitsPerMonth: float|null, spendPerVisit: float|null, salesPerMonth: float|null, roomToGrow: float|null}
     */
    public static function runFigures(SegmentRun $run): array
    {
        if ($run->visits === null || ($run->collected ?? 0) <= 0) {
            return ['members' => $run->members, 'visitsPerMonth' => null, 'spendPerVisit' => null, 'salesPerMonth' => null, 'roomToGrow' => null];
        }

        $spendPerVisit = self::spendPerVisit((int) $run->collected, $run->visits);

        return [
            'members' => $run->members,
            'visitsPerMonth' => self::visitsPerMonth($run->visits, $run->members),
            'spendPerVisit' => $spendPerVisit,
            'salesPerMonth' => self::salesPerMonth((int) $run->collected),
            'roomToGrow' => $spendPerVisit === null ? null : $run->members * $spendPerVisit,
        ];
    }

    /**
     * The Visit Cadences (CDP hi-fi `segments.html`): each Rhythm's Members and their sales a month on the as-of date.
     * Every Member has one Rhythm, so they add up to all the Members. None when the warehouse cannot be read.
     *
     * @return list<array{rhythm: Rhythm, members: int, salesPerMonth: float}>|null
     *
     * @throws TenantNotSet
     */
    private function cadences(CarbonImmutable $asOf): ?array
    {
        try {
            return array_map(function (Rhythm $rhythm) use ($asOf): array {
                $rules = BucketRules::rules(null, $rhythm);

                return [
                    'rhythm' => $rhythm,
                    'members' => $this->facts->count($rules, $asOf),
                    'salesPerMonth' => self::salesPerMonth($this->facts->summary($rules, $asOf)['collected']),
                ];
            }, Rhythm::cases());
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }

    /** Visits per Member per month over the 91 days, over every Member, so Members who didn't visit count too. */
    private static function visitsPerMonth(int $visits, int $members): ?float
    {
        return $members === 0 ? null : $visits / $members * self::DAYS_PER_MONTH / SegmentFacts::SUMMARY_DAYS;
    }

    /**
     * What the Members spent in an average month of the 91 days, in sen: Members × Visits a month × spend per Visit,
     * which is what they paid over the 91 days, scaled to a month.
     */
    private static function salesPerMonth(int $collected): float
    {
        return $collected * self::DAYS_PER_MONTH / SegmentFacts::SUMMARY_DAYS;
    }

    /** In sen, as the builder's `average_spend`; none without a Visit. */
    private static function spendPerVisit(int $collected, int $visits): ?float
    {
        return $visits === 0 ? null : $collected / $visits;
    }
}
