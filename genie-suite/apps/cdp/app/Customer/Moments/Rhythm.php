<?php

namespace App\Customer\Moments;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A Member's rhythm from the days they visited (slice 10, D3, D13). This is the PHP side of a rule dbt keeps too
 * (`int_cdp_member_gaps` and `cdp_member_profile`), and the two must agree; `rhythms:check` compares them nightly.
 *
 * - The Usual Gap is the median number of days between the distinct days visited, rounded to one decimal, and needs
 *   2 days visited.
 * - Lifecycle Stage judges it held between 7 and 45 days, and a Member is Lapsing once quiet for more than 2× that.
 *   With one day visited, a fixed 14 days stands in, but the lapsed trigger needs a gap of the Member's own.
 */
final readonly class Rhythm
{
    public const int MIN_GAP_DAYS = 7;

    public const int MAX_GAP_DAYS = 45;

    public const int LAPSING_TIMES = 2;

    /**
     * @param  string|null  $usualGapDays  one decimal, as the mart has it
     */
    private function __construct(
        public int $daysVisited,
        public CarbonImmutable $firstVisitOn,
        public CarbonImmutable $lastVisitOn,
        public ?string $usualGapDays,
    ) {}

    /**
     * @param  list<string>  $days  business dates (Y-m-d), in any order, repeats allowed
     */
    public static function of(array $days): self
    {
        $days = array_values(array_unique($days));
        sort($days);

        if ($days === []) {
            throw new InvalidArgumentException('A rhythm needs at least one day visited.');
        }

        $dates = array_map(fn (string $day): CarbonImmutable => CarbonImmutable::parse($day)->startOfDay(), $days);
        $gaps = [];

        for ($i = 1; $i < count($dates); $i++) {
            $gaps[] = (int) $dates[$i - 1]->diffInDays($dates[$i]);
        }

        return new self(count($dates), $dates[0], $dates[count($dates) - 1], $gaps === [] ? null : self::median($gaps));
    }

    /**
     * The first day the Member is quiet for more than 2× their Usual Gap, or null without one.
     */
    public function lapsesOn(): ?CarbonImmutable
    {
        if ($this->usualGapDays === null) {
            return null;
        }

        $gap = min(max((float) $this->usualGapDays, self::MIN_GAP_DAYS), self::MAX_GAP_DAYS);

        return $this->lastVisitOn->addDays((int) floor(self::LAPSING_TIMES * $gap) + 1);
    }

    /**
     * Postgres's percentile_cont(0.5): the middle gap, or the mean of the two middle ones.
     *
     * @param  non-empty-list<int>  $gaps
     */
    private static function median(array $gaps): string
    {
        sort($gaps);
        $middle = intdiv(count($gaps), 2);
        $median = count($gaps) % 2 === 1 ? $gaps[$middle] : ($gaps[$middle - 1] + $gaps[$middle]) / 2;

        return number_format($median, 1, '.', '');
    }
}
