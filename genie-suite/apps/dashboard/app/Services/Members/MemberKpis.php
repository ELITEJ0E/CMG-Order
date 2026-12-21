<?php

namespace App\Services\Members;

use App\Data\Members\MemberNotesData;
use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendPoints;
use App\Services\Dashboard\TrendSeries;

/**
 * The Members page's four KPI cards (hi-fi v0.1 `#members`), each with the
 * comparison period and the daily series behind its spark line and trend.
 * The bands are the customer data platform's rule run over the EIOS members'
 * visits (mart_member_stages, step 18): a member's band, outlet and usual
 * monthly spend come from their last visit, so the outlet filter counts a
 * member at the outlet of that visit.
 *
 * - Active Members: members in the Active band, within twice their usual gap
 *   between orders, as of the end of the period (a level); beside it, their
 *   share of all members in scope.
 * - New Members: members who joined in the period, at the outlet of their
 *   first order.
 * - Member Retention Rate: of the members Active a year before the end of the
 *   period, the share Active at its end.
 * - Members at Risk: members in the At Risk band, 3 to 4 times their usual
 *   gap, as of the end of the period; beside it, their usual monthly spend.
 */
class MemberKpis
{
    public function __construct(private readonly TrendSeries $trendSeries) {}

    /**
     * @return array{metrics: array{activeMembers: MetricData, newMembers: MetricData, memberRetentionRate: MetricData, membersAtRisk: MetricData}, notes: MemberNotesData}
     */
    public function for(DashboardFilters $filters): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters));
    }

    private function load(DashboardFilters $filters): array
    {
        // Members' figures are levels: a point a day whatever the period (HITL 34 b).
        $points = $this->trendSeries->daily($filters);
        $stages = $this->trendSeries->snapshots($points, Mart::DailyMemberStages, $filters, [
            'active' => "COALESCE(SUM(members) FILTER (WHERE stage = 'active'), 0)",
            'atRisk' => "COALESCE(SUM(members) FILTER (WHERE stage = 'at_risk'), 0)",
            'members' => 'COALESCE(SUM(members), 0)',
        ]);
        $members = self::last($stages['current']['members']);
        $active = self::level($stages, 'active', $points);

        return [
            'metrics' => [
                'activeMembers' => $active,
                'newMembers' => $this->newMembers($filters, $points),
                'memberRetentionRate' => $this->retentionRate($filters, $points),
                'membersAtRisk' => self::level($stages, 'atRisk', $points),
            ],
            'notes' => new MemberNotesData(
                activeSharePct: $active->value === null || ! $members ? null : $active->value / $members * 100,
            ),
        ];
    }

    private function newMembers(DashboardFilters $filters, TrendPoints $points): MetricData
    {
        $sums = $this->trendSeries->sums($points, Mart::DailyNewMembers, $filters, [
            'new' => 'COALESCE(SUM(new_members), 0)',
        ]);
        $previous = $sums['previous']['new'] ?? null;

        return $points->metric(
            array_sum($sums['current']['new']),
            $previous === null ? null : array_sum($previous),
            $sums['current']['new'],
            $previous,
        );
    }

    private function retentionRate(DashboardFilters $filters, TrendPoints $points): MetricData
    {
        $snapshots = $this->trendSeries->snapshots($points, Mart::DailyMemberRetention, $filters, [
            'cohort' => 'COALESCE(SUM(members_year_ago), 0)',
            'still' => 'COALESCE(SUM(still_active), 0)',
        ]);
        $previous = $snapshots['previous'];

        return self::series(
            self::retained($snapshots['current']),
            $previous === null ? null : self::retained($previous),
            $points,
        );
    }

    /**
     * The retention rate by day, leaving out days with no one Active a year before.
     *
     * @param  array{cohort: array<int, float>, still: array<int, float>}  $snapshots
     * @return array<int, float>
     */
    private static function retained(array $snapshots): array
    {
        $rates = [];

        foreach ($snapshots['cohort'] as $day => $cohort) {
            if ($cohort > 0) {
                $rates[$day] = ($snapshots['still'][$day] ?? 0.0) / $cohort * 100;
            }
        }

        return $rates;
    }

    /**
     * A level as of the end of the period and of the comparison.
     *
     * @param  array{current: array<string, array<int, float>>, previous: array<string, array<int, float>>|null}  $snapshots
     */
    private static function level(array $snapshots, string $alias, TrendPoints $points): MetricData
    {
        return self::series($snapshots['current'][$alias], $snapshots['previous'][$alias] ?? null, $points);
    }

    /**
     * @param  array<int, float>  $current
     * @param  array<int, float>|null  $previous
     */
    private static function series(array $current, ?array $previous, TrendPoints $points): MetricData
    {
        if ($current === []) {
            return MetricData::none();
        }

        return $points->metric(
            self::last($current),
            $previous === null ? null : self::last($previous),
            $current,
            $previous,
        );
    }

    /**
     * @param  array<int, float>  $byDay
     */
    private static function last(array $byDay): ?float
    {
        return $byDay === [] ? null : end($byDay);
    }
}
