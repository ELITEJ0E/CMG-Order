<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Genie\Period\Compare;
use Genie\Period\CompareAlign;
use Genie\Period\CompareMode;
use Genie\Period\PeriodToken;
use Illuminate\Http\Request;

/**
 * The days a page reports on (slice 12, D7; W16): any range of days up to the as-of date, from the URL's `period` (a
 * `PeriodToken`, or bare digits for the last N days, as older links wrote), compared with the range `compare` and
 * `align` give (`genie/period`, the Dashboard's math). It starts no earlier than the Tenant's first POS Order (D12): a
 * period reaching further back is cut there, and nothing before it has data to compare with. Stage counts are as of its
 * last day, and a change compares them with the compare range's last day.
 */
final readonly class Period
{
    /** A page opens at the last 28 days, as prototype v1.1 and the Dashboard (HITL 111). */
    public const DEFAULT_DAYS = 28;

    /** The most days bare digits may ask for, so a date never overflows. */
    private const MAX_DAYS = 99999;

    /**
     * @param  CarbonImmutable  $from  the first day asked for, which may be before the first order (a cut period)
     * @param  CarbonImmutable  $end  the last day reported on
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $compareRange  the compare dates, before any first-order rule
     * @param  CarbonImmutable  $asOf  the data's date: only the default period, the default match, `query()` and `today` read it
     * @param  bool  $rolling  whether it is the last N days to the as-of date (no `period`, or bare digits), not dates picked
     */
    private function __construct(
        private CarbonImmutable $from,
        public CarbonImmutable $end,
        public CarbonImmutable $firstOrderOn,
        public CompareMode $mode,
        public CompareAlign $align,
        private array $compareRange,
        private CarbonImmutable $asOf,
        private bool $rolling,
    ) {}

    /**
     * The period a page's URL asks for. `period`: a token (`2026-07-14`, `2026-07`, `2026-07-13..2026-07-19`), or bare
     * digits for the last N days to the as-of date; anything else is the last 28 days. Its end is no later than the
     * as-of date, as v1.1's picker (`shell.js` `clampIdx`); a token that ends before the first order has no data and is
     * the default too. `compare`: `year`, a token for a custom range (kept within the data, as v1.1's picker, unless it is
     * wholly before the first order, which has no data), else the
     * period before. `align`: `weekday` or `date`, else the default: Day of Week for the last N days (rolling, as they
     * always compared), the shared rule for a token (Exact Date to date).
     *
     * The period before the last N days is always as many days (or whole weeks) just before
     * (`Compare::previousDays`): they roll with the as-of date, so the to-date and year rules for dates picked never
     * apply, even when they happen to start on the 1st of a month or 1 January.
     *
     * Both dates are taken as the calendar days they name, whatever their time zone (a business day in Kuala Lumpur, a
     * warehouse date in UTC), so lengths and comparisons count days.
     */
    public static function from(?string $period, ?string $compare, ?string $align, CarbonImmutable $asOf, CarbonImmutable $firstOrderOn): self
    {
        $asOf = self::day($asOf);
        $firstOrderOn = self::day($firstOrderOn);
        $range = self::rangeOf($period);
        $range = $range !== null && $range[1]->gte($firstOrderOn) ? $range : null;
        $rolling = $range === null;
        [$from, $end] = $range ?? self::lastDays(self::daysOf($period) ?? self::DEFAULT_DAYS, $asOf);
        $end = $end->max($firstOrderOn)->min($asOf);
        $from = $from->min($end);
        $custom = self::rangeOf($compare);
        $mode = match (true) {
            $custom !== null => CompareMode::Custom,
            $compare === CompareMode::Year->value => CompareMode::Year,
            default => CompareMode::Previous,
        };
        $align = CompareAlign::tryFrom($align ?? '') ?? self::defaultAlign($rolling, $from, $end, $asOf);
        // A custom range is kept within the data, as v1.1's picker; one wholly before the first order is kept as asked,
        // so it has no data (previous() and dayBefore() null) rather than shrinking to the first order's day.
        $beforeData = $custom !== null && $custom[1]->lt($firstOrderOn);
        $within = fn (CarbonImmutable $day): string => ($beforeData ? $day : $day->max($firstOrderOn)->min($asOf))->toDateString();
        $dates = $rolling && $mode === CompareMode::Previous
            ? Compare::previousDays($from->toDateString(), $end->toDateString(), $align)
            : Compare::range(
                $mode, $from->toDateString(), $end->toDateString(), $align, $asOf,
                $custom === null ? null : [$within($custom[0]), $within($custom[1])],
            );

        return new self($from, $end, $firstOrderOn, $mode, $align, [self::parse($dates[0]), self::parse($dates[1])], $asOf, $rolling);
    }

    /**
     * The period a request's `period`, `compare` and `align` ask for (see from()); with no request, the default.
     */
    public static function fromRequest(?Request $request, CarbonImmutable $asOf, CarbonImmutable $firstOrderOn): self
    {
        $value = function (string $key) use ($request): ?string {
            $value = $request?->query($key);

            return is_string($value) ? $value : null;
        };

        return self::from($value('period'), $value('compare'), $value('align'), $asOf, $firstOrderOn);
    }

    /**
     * A measure page's "Compare with" picks (Compare campaigns, Compare vouchers): the URL's `with`. Before W16 they were
     * in `compare`, which is now the period's; an older link's `compare` still picks when there is no `with`, since the
     * pick parsers keep only ids and keys, and from() reads a `compare` that is neither `year` nor dates as Previous.
     */
    public static function picks(Request $request): ?string
    {
        $picks = $request->query('with', $request->query('compare'));

        return is_string($picks) ? $picks : null;
    }

    /**
     * The days from the first asked for to the last, a cut period's included (so a cut 28 days is still 28).
     */
    public function days(): int
    {
        return (int) $this->from->diffInDays($this->end) + 1;
    }

    /**
     * The first day reported on.
     */
    public function start(): CarbonImmutable
    {
        return $this->from->max($this->firstOrderOn);
    }

    /**
     * Whether the first order cuts the period short.
     */
    public function isCut(): bool
    {
        return $this->from->lt($this->firstOrderOn);
    }

    /**
     * The compare dates, whether or not they have data.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function compare(): array
    {
        return $this->compareRange;
    }

    /**
     * The compare range that flows (New Members, the Second-Order Rate) compare with; null when it starts before the
     * Tenant's first POS Order, as a part range would not compare (v1.1 `shell.js` `periodData`, `periodCompareRange`).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function previous(): ?array
    {
        return $this->compareRange[0]->lt($this->firstOrderOn) ? null : $this->compareRange;
    }

    /**
     * The day changes in a level (a headcount) compare with: the compare range's last day, or null when it is before
     * the Tenant's first POS Order and so has no history.
     */
    public function dayBefore(): ?CarbonImmutable
    {
        return $this->compareRange[1]->lt($this->firstOrderOn) ? null : $this->compareRange[1];
    }

    /**
     * The days a reader fetches at once to cover the period, the compare range (when it has data) and the day before:
     * the compare range may come before, overlap or (picked) follow the period, and may leave a gap before it.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function span(): array
    {
        $days = array_filter([$this->start(), $this->end, ...($this->previous() ?? []), $this->dayBefore()]);

        return [min($days), max($days)];
    }

    /**
     * Whether a `Y-m-d` day is in the period, from its first reported day.
     */
    public function holds(string $day): bool
    {
        return $day >= $this->start()->toDateString() && $day <= $this->end->toDateString();
    }

    /**
     * Whether a `Y-m-d` day is in the compare range; never when it has no data (previous() is null).
     */
    public function previousHolds(string $day): bool
    {
        $previous = $this->previous();

        return $previous !== null && $day >= $previous[0]->toDateString() && $day <= $previous[1]->toDateString();
    }

    /**
     * The points its trends and spark lines draw (HITL 54): by the day, the week or the month, from its length.
     */
    public function trend(): TrendPoints
    {
        return TrendPoints::of($this);
    }

    /**
     * The URL's short form of this period, each key only where it differs from the default (the last 28 days, compared
     * with the period before by Day of Week), so a page's links carry the period on. The last N days stay digits and
     * dates picked stay a token, so a link reads back as the same period with the same compare range.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        $query = match (true) {
            ! $this->rolling => ['period' => PeriodToken::format($this->from->toDateString(), $this->end->toDateString())],
            $this->days() !== self::DEFAULT_DAYS => ['period' => (string) $this->days()],
            default => [],
        };

        if ($this->mode !== CompareMode::Previous) {
            $query['compare'] = $this->mode === CompareMode::Year
                ? $this->mode->value
                : PeriodToken::format($this->compareRange[0]->toDateString(), $this->compareRange[1]->toDateString());
        }

        if ($this->align !== self::defaultAlign($this->rolling, $this->from, $this->end, $this->asOf)) {
            $query['align'] = $this->align->value;
        }

        return $query;
    }

    /**
     * With the compare range, the filter bar names its dates (HITL 17); with the points, the trends name theirs.
     *
     * @return array{days: int, today: string, start: string, end: string, cut: bool, firstDay: string, dayBefore: string|null, previous: array{start: string, end: string}|null, compare: array{mode: string, align: string, start: string, end: string}, query: array<string, string>, interval: string, points: list<array{start: string, end: string}>}
     */
    public function toArray(): array
    {
        $previous = $this->previous();

        return [
            'days' => $this->days(),
            // The day every preset ends by (the as-of date), so the filter and the captions tell a preset from dates picked.
            'today' => $this->asOf->toDateString(),
            'start' => $this->start()->toDateString(),
            'end' => $this->end->toDateString(),
            'cut' => $this->isCut(),
            // The first order's day: with no period before, a card says its data starts there (v1.1 "Data from <day> only").
            'firstDay' => $this->firstOrderOn->toDateString(),
            'dayBefore' => $this->dayBefore()?->toDateString(),
            'previous' => $previous === null ? null : ['start' => $previous[0]->toDateString(), 'end' => $previous[1]->toDateString()],
            'compare' => [
                'mode' => $this->mode->value,
                'align' => $this->align->value,
                'start' => $this->compareRange[0]->toDateString(),
                'end' => $this->compareRange[1]->toDateString(),
            ],
            'query' => $this->query(),
            ...$this->trend()->toArray(),
        ];
    }

    /**
     * The match a period opens on: Day of Week for the last N days, which roll with the as-of date; for dates picked,
     * the shared rule (Exact Date for a month or a year to date), as the client's `defaultAlign`.
     */
    private static function defaultAlign(bool $rolling, CarbonImmutable $from, CarbonImmutable $end, CarbonImmutable $asOf): CompareAlign
    {
        return $rolling ? CompareAlign::Weekday : Compare::defaultAlign($from->toDateString(), $end->toDateString(), $asOf);
    }

    /**
     * A token's dates, or null when the value is not a token (bare digits, a word, nothing).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function rangeOf(?string $token): ?array
    {
        $range = PeriodToken::parse($token);

        return $range === null ? null : [self::parse($range[0]), self::parse($range[1])];
    }

    private static function daysOf(?string $period): ?int
    {
        return $period !== null && preg_match('/^\+?[1-9]\d*$/', $period) === 1 && (int) $period <= self::MAX_DAYS ? (int) $period : null;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private static function lastDays(int $days, CarbonImmutable $asOf): array
    {
        return [$asOf->subDays($days - 1), $asOf];
    }

    private static function day(CarbonImmutable $date): CarbonImmutable
    {
        return self::parse($date->toDateString());
    }

    private static function parse(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
    }
}
