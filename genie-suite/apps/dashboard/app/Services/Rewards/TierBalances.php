<?php

namespace App\Services\Rewards;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Support\Carbon;

/**
 * Each tier's members or unredeemed points as of the end of the period, from
 * mart_daily_points_outstanding_by_tier: the last day the mart holds up to
 * then. The mart carries every tier every day, so that day holds them all.
 * Members holding no tier are left out. Programme-wide: no outlet. And the
 * order tiers are shown in.
 */
class TierBalances
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @param  'members'|'points_outstanding'  $column
     * @return array<string, int> by tier
     */
    public function asOfEnd(DashboardFilters $filters, string $column): array
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return [];
        }

        $day = $this->martQuery
            ->builder(Mart::DailyPointsOutstanding, $filters, DateWindow::range(Carbon::create(1970, 1, 1), $range['end']->copy()->endOfDay()))
            ->max('business_date');

        if ($day === null) {
            return [];
        }

        $day = Carbon::parse($day);

        return $this->martQuery
            ->builder(Mart::DailyPointsOutstanding, $filters, DateWindow::range($day->copy()->startOfDay(), $day->copy()->endOfDay()))
            ->where('tier', '<>', '')
            ->pluck($column, 'tier')
            ->map(fn ($value) => (int) $value)
            ->all();
    }

    /**
     * The tiers up the programme's ladder (dim_hh_loyalty_tiers' rank, Bronze
     * first), then by name for a tier outside it.
     *
     * @param  list<string>  $tiers
     * @return list<string>
     */
    public function ladder(DashboardFilters $filters, array $tiers): array
    {
        $ranks = $this->martQuery->builder(Mart::DimHhLoyaltyTiers, $filters)
            ->pluck('tier_rank', 'tier_name')
            ->mapWithKeys(fn ($rank, $name) => [mb_strtolower((string) $name) => (int) $rank])
            ->all();

        usort($tiers, fn (string $a, string $b) => [$ranks[mb_strtolower($a)] ?? PHP_INT_MAX, $a]
            <=> [$ranks[mb_strtolower($b)] ?? PHP_INT_MAX, $b]);

        return $tiers;
    }
}
