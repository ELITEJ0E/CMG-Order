<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use Carbon\CarbonImmutable;

/**
 * How each month's joiners keep coming back (slice 12): the share of a month's new Members who visited in each of the
 * 12 months after it. From the month of the Tenant's first POS Order (D12); the as-of date's month may be partly over.
 */
final readonly class JoinCohorts
{
    /** The months after joining shown, the month joined included. */
    public const MONTHS_AFTER = 12;

    /** The latest cohorts shown. */
    public const COHORTS = 12;

    public function __construct(private LifecycleHistory $history) {}

    /**
     * The latest cohorts, oldest first. A month not reached yet is null.
     *
     * @return list<array{month: string, members: int, months: list<array{visited: int, share: float}|null>}>
     *
     * @throws TenantNotSet
     */
    public function latest(CarbonImmutable $asOf, CarbonImmutable $firstOrderOn): array
    {
        $since = $asOf->startOfMonth()->subMonths(self::COHORTS - 1)->max($firstOrderOn->startOfMonth());

        return $this->history->cohorts()
            ->where('joined_month', '>=', $since->toDateString())
            ->orderBy('joined_month')
            ->orderBy('months_after')
            ->get(['joined_month', 'months_after', 'members', 'visited'])
            ->groupBy('joined_month')
            ->map(function ($months, string $joinedMonth): array {
                $reached = $months->keyBy('months_after');
                $members = (int) $months->first()->members;

                return [
                    'month' => substr($joinedMonth, 0, 7),
                    'members' => $members,
                    'months' => array_map(fn (int $after): ?array => $reached->has($after) ? [
                        'visited' => (int) $reached[$after]->visited,
                        'share' => $members === 0 ? 0.0 : $reached[$after]->visited / $members,
                    ] : null, range(0, self::MONTHS_AFTER)),
                ];
            })
            ->values()
            ->all();
    }
}
