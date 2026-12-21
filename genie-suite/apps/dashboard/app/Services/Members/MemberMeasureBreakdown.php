<?php

namespace App\Services\Members;

use App\Data\Members\RecencyBandData;
use App\Data\Members\RetentionRowData;
use App\Data\Shared\MeasureBreakdownRowData;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Breakdown\BreakdownRows;
use App\Services\Breakdown\MartSums;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\TrendSeries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The Members measure pages' tables, for the period and its comparison, from
 * the same marts as the Members cards (MemberKpis).
 *
 * - Active Members and Member Retention Rate are levels, so a row is read as
 *   of the end of the period (the last day the mart holds up to it), not
 *   summed over its days.
 *   New Members sums the period's joiners.
 * - By outlet, a member is at the outlet that places them (their last
 *   visit, or their first order); by Joined Through, at the channel of their
 *   first order. Members no outlet places (no order yet) are left out of the
 *   rows.
 * - The Recency Distribution is the four bands as of the end of the period
 *   (hi-fi v1.2), each with its share of the banded members (never-visited
 *   members are in no band) and its members by day for the trend.
 */
class MemberMeasureBreakdown
{
    /**
     * The prototype's bands, in order (hi-fi v1.2: the CDP's Active, Lapsing,
     * At Risk and Dormant), each the mart's stages it holds: Dormant is the
     * mart's lapsed and lost.
     *
     * @var array<string, list<string>>
     */
    public const BANDS = [
        'active' => ['active'],
        'lapsing' => ['cooling'],
        'at_risk' => ['at_risk'],
        'dormant' => ['lapsed', 'lost'],
    ];

    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly MartSums $martSums,
        private readonly TrendSeries $trendSeries,
    ) {}

    /**
     * @return list<MeasureBreakdownRowData>
     */
    public function for(DashboardFilters $filters, MemberMeasure $measure, BreakdownDimension $dimension): array
    {
        $comparison = $filters->comparison();
        $figures = fn (DashboardFilters $scope) => match ($measure) {
            MemberMeasure::ActiveMembers => $this->activeMembers($scope, $dimension),
            MemberMeasure::NewMembers => $this->newMembers($scope, $dimension),
            default => [],
        };

        return BreakdownRows::rank($figures($filters), $comparison === null ? null : $figures($comparison), additive: true);
    }

    /**
     * @return list<RetentionRowData>
     */
    public function retention(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $comparison = $filters->comparison();
        $current = $this->retained($filters, $dimension);
        $previous = $comparison === null ? [] : $this->retained($comparison, $dimension);
        $rows = [];

        foreach ($current as $key => $row) {
            $before = $previous[$key] ?? null;

            $rows[] = new RetentionRowData(
                key: (string) $key,
                name: (string) $row['name'],
                membersYearAgo: (int) $row['cohort'],
                stillActive: (int) $row['still'],
                ratePct: $row['still'] / $row['cohort'] * 100,
                previousRatePct: $before === null ? null : $before['still'] / $before['cohort'] * 100,
            );
        }

        usort($rows, fn (RetentionRowData $a, RetentionRowData $b) => [$b->membersYearAgo, $a->name] <=> [$a->membersYearAgo, $b->name]);

        return $rows;
    }

    /**
     * @return list<RecencyBandData> empty when no member is banded
     */
    public function recency(DashboardFilters $filters): array
    {
        $aggregates = [];

        foreach (self::BANDS as $band => $stages) {
            $in = "stage IN ('".implode("', '", $stages)."')";
            $aggregates[$band] = "COALESCE(SUM(members) FILTER (WHERE {$in}), 0)";
            $aggregates["{$band}Spend"] = "COALESCE(SUM(usual_monthly_spend) FILTER (WHERE {$in}), 0)";
        }

        $days = $this->trendSeries->daily($filters);
        $snapshots = $this->trendSeries->snapshots($days, Mart::DailyMemberStages, $filters, $aggregates);
        $end = fn (?array $byDay) => $byDay === null || $byDay === [] ? null : end($byDay);
        $keys = array_keys(self::BANDS);
        $members = array_map(fn (string $band) => (float) $end($snapshots['current'][$band]), $keys);
        $total = array_sum($members);

        if ($total <= 0) {
            return [];
        }

        $bands = [];

        foreach ($keys as $index => $band) {
            $before = $end($snapshots['previous'][$band] ?? null);

            $bands[] = new RecencyBandData(
                key: $band,
                members: (int) $members[$index],
                sharePct: $members[$index] / $total * 100,
                usualMonthlySpend: (float) $end($snapshots['current']["{$band}Spend"]),
                changePct: $before === null || $before == 0.0 ? null : ($members[$index] - $before) / $before * 100,
                trend: $days->period($snapshots['current'][$band]),
            );
        }

        return $bands;
    }

    /**
     * @return array<string, array{name: string, value: float}>
     */
    private function activeMembers(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $day = $this->asOfEnd(Mart::DailyMemberStages, $filters);

        if ($day === null) {
            return [];
        }

        $sums = $this->martSums->by(Mart::DailyMemberStages, $day, $dimension, [
            'value' => 'SUM(members)',
        ], fn (Builder $query) => $query
            ->where('stage', 'active')
            ->where($dimension->keyColumn(), '<>', ''));

        return self::figures($sums);
    }

    /**
     * @return array<string, array{name: string, value: float}>
     */
    private function newMembers(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $sums = $this->martSums->by(Mart::DailyNewMembers, $filters, $dimension, [
            'value' => 'SUM(new_members)',
        ], fn (Builder $query) => $query->where($dimension->keyColumn(), '<>', ''));

        return self::figures($sums);
    }

    /**
     * Rows with anyone Active a year before the last day.
     *
     * @return array<string, array<string, float|string>>
     */
    private function retained(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $day = $this->asOfEnd(Mart::DailyMemberRetention, $filters);

        if ($day === null) {
            return [];
        }

        $sums = $this->martSums->by(Mart::DailyMemberRetention, $day, $dimension, [
            'cohort' => 'SUM(members_year_ago)',
            'still' => 'SUM(still_active)',
        ], fn (Builder $query) => $query->where($dimension->keyColumn(), '<>', ''));

        return array_filter($sums, fn (array $row) => $row['cohort'] > 0);
    }

    /**
     * @param  array<string, array<string, float|string>>  $sums
     * @return array<string, array{name: string, value: float}>
     */
    private static function figures(array $sums): array
    {
        $figures = [];

        foreach ($sums as $key => $row) {
            if ($row['value'] > 0) {
                $figures[(string) $key] = ['name' => (string) $row['name'], 'value' => (float) $row['value']];
            }
        }

        return $figures;
    }

    /**
     * The filters narrowed to the day a level is read on: the last day the
     * mart holds at or before the end of the period, as the cards carry it
     * (TrendSeries::snapshots). Null when it holds none.
     */
    private function asOfEnd(Mart $mart, DashboardFilters $filters): ?DashboardFilters
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return null;
        }

        $day = $this->martQuery
            ->builder($mart, $filters, DateWindow::range(Carbon::create(1970, 1, 1), $range['end']->copy()->endOfDay()))
            ->max('business_date');

        if ($day === null) {
            return null;
        }

        $day = Carbon::parse($day)->startOfDay();

        return $filters->withDateRange(['start' => $day, 'end' => $day->copy()->endOfDay()]);
    }
}
