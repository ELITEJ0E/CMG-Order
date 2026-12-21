<?php

namespace App\Services\Dashboard\Mart;

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The "when" of a mart query, decoupled from the "which column" (Grain).
 * Four shapes exist across the codebase today:
 *   - a date range (Daily/Hourly grain, or Monthly-by-range)
 *   - a month anchor (Monthly grain's usual whereYear+whereMonth predicate)
 *   - open (no date predicate at all — core dims, or an unfiltered request)
 */
final readonly class DateWindow
{
    private function __construct(
        private ?Carbon $start,
        private ?Carbon $end,
        private ?Carbon $anchor,
    ) {}

    /**
     * A date range, inclusive. Used for Daily/Hourly grains, and for
     * Monthly-by-range (SalesMetricsQuery::monthlyNetByMonth, against the
     * `month` column).
     *
     * NOTE: on the sales/campaign marts, `month` is a `timestamp` in
     * production (dbt emits `date_trunc('month', ...)` with no `::date`
     * cast) but a `date` in the test fixtures. Monthly-by-range is only
     * safe today because callers always pass month-aligned bounds.
     */
    public static function range(Carbon $start, Carbon $end): self
    {
        return new self($start, $end, null);
    }

    public static function monthAnchor(Carbon $anchor): self
    {
        return new self(null, null, $anchor);
    }

    public static function open(): self
    {
        return new self(null, null, null);
    }

    /**
     * Bridges the array{start,end} shape used throughout DashboardFilters
     * and the code this replaces (DailyMartQuery's $dateRangeOverride).
     *
     * @param  array{start: Carbon, end: Carbon}  $range
     */
    public static function fromRange(array $range): self
    {
        return self::range($range['start'], $range['end']);
    }

    public static function forFilters(DashboardFilters $filters, Grain $grain): self
    {
        return match ($grain) {
            Grain::Daily, Grain::Hourly => ($range = $filters->dateRange()) !== null
                ? self::fromRange($range)
                : self::open(),

            // A Monthly-grain mart is filtered by its month anchor whenever one is
            // available — not gated on $filters->period. The old code (MonthlyMartQuery
            // ::filteredQuery:42 / HybridMartQuery::monthlyFilteredQuery:42) guarded this
            // with `if ($filters->usesMonthlyMart())`, but every caller of those methods
            // was already inside a usesMonthlyMart() branch, so the guard never actually
            // fired — it was dead defensive code that would have silently produced an
            // unfiltered (open) query for any future direct Mart::Monthly* read under a
            // non-monthly period. Removed here now that MartFamily routes daily/monthly
            // through one place, so a caller genuinely explicit about wanting a monthly
            // mart also gets it correctly windowed.
            Grain::Monthly => ($anchor = $filters->monthAnchor()) !== null
                ? self::monthAnchor($anchor)
                : self::open(),

            Grain::Timeless => self::open(),
        };
    }

    public function isOpen(): bool
    {
        return $this->start === null && $this->anchor === null;
    }

    /** The one day this range covers; null for a longer range, an anchor or open. */
    public function day(): ?Carbon
    {
        return $this->start !== null && $this->end !== null && $this->start->isSameDay($this->end)
            ? $this->start->copy()->startOfDay()
            : null;
    }

    public function isAnchored(): bool
    {
        return $this->anchor !== null;
    }

    public function start(): Carbon
    {
        return $this->start ?? throw new LogicException('DateWindow has no range.');
    }

    public function end(): Carbon
    {
        return $this->end ?? throw new LogicException('DateWindow has no range.');
    }

    public function anchor(): Carbon
    {
        return $this->anchor ?? throw new LogicException('DateWindow has no anchor.');
    }
}
