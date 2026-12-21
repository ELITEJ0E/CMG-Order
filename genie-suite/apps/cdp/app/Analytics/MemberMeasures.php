<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Member Trends' figure pages (CDP hi-fi v1.0 `members-total.html` … `went-quiet.html`, `shell.js` `trendPage`; HITL
 * 3 group A, A2): each figure day by day in the period and the one before, beside the lines its page compares it with,
 * then split by tier, stage, rhythm, channel or where the Members joined. Totals only, never a Member.
 *
 * Every figure counts as its Member Trends card does: Members on a day are the Lifecycle Stage history's, New Members
 * its joins, and the Second-Order Rate `Lifecycle::secondOrderCohort`. Came Back and Went Quiet count every move in the
 * dates, as their line does day by day (the user, 2026-11-25, not the prototype's start against end `activeFlows`): a
 * Member who went quiet and came back counts in both. Active Members' Movement counts the moves too, so New Members,
 * First Order and Came Back less Went Quiet still add up to the change in Active Members.
 *
 * A line draws the period's points (`TrendPoints`, HITL 54): a headcount reads its point's last day, a flow adds up its
 * point's days, and a rate is made from the point's summed parts.
 *
 * A Member's tier, usual channel, Rhythm, joining outlet and first order's channel are as their profile has them on
 * the as-of date: the warehouse keeps no history of them.
 *
 * New Members and the Second-Order Rate follow the outlets picked, by where each Member joined (HITL 16): their
 * figure, the lines beside it and the breakdowns. The other figures are the brand's, and their pages offer no pick.
 */
final readonly class MemberMeasures
{
    /** The stages a Member who stopped coming is in. */
    private const QUIET = ['lapsing', 'at_risk', 'dormant'];

    public function __construct(
        private LifecycleHistory $history,
        private MemberFacts $facts,
        private Lifecycle $lifecycle,
    ) {}

    /**
     * @param  list<string>  $tiers  the programme's tier codes, lowest first
     * @param  list<string>|null  $outlets  the joining outlets New Members and the Second-Order Rate count; null for all
     * @return array{series: array<string, list<int|float|null>>, previous: list<int|float|null>|null, now: int|float|null, before: int|float|null, breakdown: array<string, list<array<string, mixed>>>}
     *
     * @throws TenantNotSet
     */
    public function read(MemberMeasure $measure, Period $period, array $tiers, ?array $outlets = null): array
    {
        $start = $period->start();
        $previous = $period->previous();
        $trend = $period->trend();
        [$from, $to] = $period->span();
        $lines = $this->lines($measure, $from, $to, $outlets);
        $series = fn (string $line, bool $before = false): array => $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int|float|null => $lines($line, $from, $to), $before);
        [$figure] = $measure->lines();

        // A stock against the compare range's last day, a flow against the compare range.
        $now = [$start, $period->end];
        $before = $measure->isStock()
            ? ($period->dayBefore() === null ? null : [$period->dayBefore(), $period->dayBefore()])
            : $previous;

        return [
            'series' => collect($measure->lines())->mapWithKeys(fn (string $line): array => [$line => $series($line)])->all(),
            'previous' => $previous === null ? null : $series($figure, true),
            'now' => $this->headline($measure, $now, $lines, $outlets),
            'before' => $before === null ? null : $this->headline($measure, $before, $lines, $outlets),
            'breakdown' => collect($measure->parts())->mapWithKeys(fn (string $part): array => [
                $part => $part === 'movement'
                    ? $this->movement($now, $before === null ? null : $previous)
                    : $this->parts($measure, $part, $now, $before, $tiers, $outlets),
            ])->all(),
        ];
    }

    /**
     * The figure over the dates: a stock on their last day, a flow over them.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $dates
     * @param  callable(string, CarbonImmutable, CarbonImmutable): (int|float|null)  $lines
     * @param  list<string>|null  $outlets
     *
     * @throws TenantNotSet
     */
    private function headline(MemberMeasure $measure, array $dates, callable $lines, ?array $outlets): int|float|null
    {
        [$from, $to] = $dates;

        return match ($measure) {
            MemberMeasure::Total => $lines('total', $to, $to),
            MemberMeasure::Active => $lines('active', $to, $to),
            MemberMeasure::ActiveRate => $lines('activeRate', $to, $to),
            MemberMeasure::Lapsing => $lines('lapsing', $to, $to),
            MemberMeasure::New => $this->joined($from, $to, outlets: $outlets)->sum('members'),
            MemberMeasure::SecondOrderRate => self::ratio(...$this->cohort($from, $to, outlets: $outlets)->reduce(fn (array $sum, object $row): array => [$sum[0] + $row->second, $sum[1] + $row->members], [0, 0])),
            MemberMeasure::CameBack => $this->moves($from, $to)->filter(fn (object $row): bool => self::cameBack($row))->sum('members'),
            MemberMeasure::WentQuiet => $this->moves($from, $to)->filter(fn (object $row): bool => self::wentQuiet($row))->sum('members'),
        };
    }

    /**
     * Every line the page draws, a point (its first and last day) at a time, from the stage history's daily counts and
     * moves, its joins (`Lifecycle::joins`, as the New Members card counts them) and the Second-Order Rate's cohorts
     * when it draws them, read once from the day before `$from`. The joins and the cohorts follow the outlets picked.
     *
     * @param  list<string>|null  $outlets
     * @return callable(string, CarbonImmutable, CarbonImmutable): (int|float|null)
     *
     * @throws TenantNotSet
     */
    private function lines(MemberMeasure $measure, CarbonImmutable $from, CarbonImmutable $to, ?array $outlets): callable
    {
        $stages = $this->history->daily()
            ->whereBetween('business_date', [$from->subDay()->toDateString(), $to->toDateString()])
            ->get(['business_date', 'stage', 'members'])
            ->groupBy('business_date')
            ->map(fn (Collection $rows): Collection => $rows->pluck('members', 'stage')->map(fn (mixed $members): int => (int) $members));
        $quiet = "('".implode("', '", self::QUIET)."')";
        $moves = $this->history->moves()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('business_date')
            ->selectRaw("business_date, coalesce(sum(members) filter (where to_stage = 'active' and from_stage in {$quiet}), 0) as back")
            ->selectRaw("coalesce(sum(members) filter (where from_stage = 'active' and to_stage in {$quiet}), 0) as quiet")
            ->get()
            ->keyBy('business_date');

        $joins = in_array('new', $measure->lines(), true)
            ? $this->joined($from, $to, 'joined_on', outlets: $outlets)->pluck('members', 'key')
            : collect();
        $cohorts = collect();
        $average = null;

        if (array_intersect($measure->lines(), ['secondOrderRate', 'cohort', 'orderedAgain', 'average']) !== []) {
            $cohorts = $this->cohort($from, $to, 'joined_on', outlets: $outlets)->keyBy('key');
            // The last 12 months' joiners, each judged on their first 30 days: the rate's benchmark, flat.
            $average = self::ratio(...$this->cohort($to->subDays(364), $to, outlets: $outlets)->reduce(fn (array $sum, object $row): array => [$sum[0] + $row->second, $sum[1] + $row->members], [0, 0]));
        }

        $stage = fn (CarbonImmutable $day, ?string $stage = null): int => $stage === null
            ? (int) $stages->get($day->toDateString(), collect())->sum()
            : $stages->get($day->toDateString(), collect())->get($stage, 0);
        $move = fn (CarbonImmutable $day, string $kind): int => (int) ($moves->get($day->toDateString())?->{$kind} ?? 0);
        $joiners = fn (CarbonImmutable $day, string $count): int => (int) ($cohorts->get($day->subDays(Lifecycle::SECOND_ORDER_DAYS)->toDateString())?->{$count} ?? 0);
        $quietOn = fn (CarbonImmutable $day): int => array_sum(array_map(fn (string $stage_): int => $stage($day, $stage_), self::QUIET));

        // A flow over the point: its days added up.
        $sum = function (CarbonImmutable $from, CarbonImmutable $to, callable $onDay): int {
            $total = 0;

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $total += $onDay($day);
            }

            return $total;
        };
        $moved = fn (CarbonImmutable $from, CarbonImmutable $to, string $kind): int => $sum($from, $to, fn (CarbonImmutable $day): int => $move($day, $kind));
        $joined = fn (CarbonImmutable $from, CarbonImmutable $to, string $count): int => $sum($from, $to, fn (CarbonImmutable $day): int => $joiners($day, $count));

        return fn (string $line, CarbonImmutable $from, CarbonImmutable $to): int|float|null => match ($line) {
            'total' => $stage($to),
            'active' => $stage($to, 'active'),
            'lapsing' => $stage($to, 'lapsing'),
            'activeRate' => self::ratio($stage($to, 'active'), $stage($to)),
            'new' => $sum($from, $to, fn (CarbonImmutable $day): int => (int) $joins->get($day->toDateString(), 0)),
            'cameBack' => $moved($from, $to, 'back'),
            'wentQuiet' => $moved($from, $to, 'quiet'),
            // Of the Members who could: quiet, or Active, the day before the point.
            'cameBackRate' => self::ratio($moved($from, $to, 'back'), $quietOn($from->subDay())),
            'wentQuietRate' => self::ratio($moved($from, $to, 'quiet'), $stage($from->subDay(), 'active')),
            // The Members who joined 30 days before each day, judged on their first 30 days.
            'cohort' => $joined($from, $to, 'members'),
            'orderedAgain' => $joined($from, $to, 'second'),
            'secondOrderRate' => self::ratio($joined($from, $to, 'second'), $joined($from, $to, 'members')),
            'average' => $average,
        };
    }

    /**
     * One tab of the breakdown: each part's figure over the dates, and over the ones it is compared with. A rate's
     * part carries its weight, the Members it is a rate of.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $now
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $before
     * @param  list<string>  $tiers
     * @param  list<string>|null  $outlets
     * @return list<array{key: string, now: int|float|null, before: int|float|null, weight?: int}>
     *
     * @throws TenantNotSet
     */
    private function parts(MemberMeasure $measure, string $part, array $now, ?array $before, array $tiers, ?array $outlets): array
    {
        $read = fn (array $dates): Collection => match ($measure) {
            MemberMeasure::Total => $this->standing($dates[1], $part, $tiers)->groupBy('key')->map(fn (Collection $rows): array => ['value' => $rows->sum('members')]),
            MemberMeasure::Lapsing => $this->standing($dates[1], $part, $tiers)->groupBy('key')->map(fn (Collection $rows): array => ['value' => $rows->where('now', 'lapsing')->sum('members')]),
            MemberMeasure::Active => $this->standing($dates[1], $part, $tiers)->groupBy('key')->map(fn (Collection $rows): array => [
                'value' => $rows->where('now', 'active')->sum('members'),
                'weight' => $rows->sum('members'),
            ]),
            MemberMeasure::ActiveRate => $this->standing($dates[1], $part, $tiers)->groupBy('key')->map(fn (Collection $rows): array => [
                'value' => self::ratio($rows->where('now', 'active')->sum('members'), $rows->sum('members')),
                'weight' => $rows->sum('members'),
            ]),
            MemberMeasure::New => $this->joined($dates[0], $dates[1], $part, $tiers, $outlets)->keyBy('key')->map(fn (object $row): array => ['value' => (int) $row->members]),
            MemberMeasure::SecondOrderRate => $this->cohort($dates[0], $dates[1], $part, $tiers, $outlets)->keyBy('key')->map(fn (object $row): array => [
                'value' => self::ratio((int) $row->second, (int) $row->members),
                'weight' => (int) $row->members,
            ]),
            MemberMeasure::CameBack => $this->moves($dates[0], $dates[1], $part, $tiers)->filter(fn (object $row): bool => self::cameBack($row))
                ->groupBy('key')->map(fn (Collection $rows): array => ['value' => $rows->sum('members')]),
            MemberMeasure::WentQuiet => $this->moves($dates[0], $dates[1], $part, $tiers)->filter(fn (object $row): bool => self::wentQuiet($row))
                ->groupBy('key')->map(fn (Collection $rows): array => ['value' => $rows->sum('members')]),
        };

        $nowParts = $read($now);
        $beforeParts = $before === null ? null : $read($before);
        $keys = $this->order($part, $nowParts->keys()->merge($beforeParts?->keys() ?? [])->unique()->values(), $tiers);
        $weighted = in_array($measure, [MemberMeasure::Active, MemberMeasure::ActiveRate, MemberMeasure::SecondOrderRate], true);
        // A rate of nobody has no value; a count of nobody is 0.
        $empty = $measure->isRate() ? null : 0;

        return $keys->map(fn (string $key): array => [
            'key' => $key,
            'now' => $nowParts->get($key)['value'] ?? $empty,
            'before' => $beforeParts === null ? null : ($beforeParts->get($key)['value'] ?? $empty),
            ...$weighted ? ['weight' => $nowParts->get($key)['weight'] ?? 0] : [],
        ])->all();
    }

    /**
     * Active Members' Movement tab (`active-members.html`, the bridge as rows): Active at the start, every move in and
     * out in the dates, Active at the end. A move into Active by a Member who joined in the dates is New Members'; by
     * one who joined before and never visited, First Order's. Members never leave, an anonymised one counting on
     * (ADR-043).
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $now
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $before
     * @return list<array{key: string, now: int, before: int|null, base?: int}>
     *
     * @throws TenantNotSet
     */
    private function movement(array $now, ?array $before): array
    {
        $read = function (array $dates): array {
            $stood = $this->moved($dates[0], $dates[1]);
            $moves = $this->moves($dates[0], $dates[1]);
            $sum = fn (Collection $rows, callable $test): int => $rows->filter($test)->sum('members');
            $joining = fn (object $row): bool => $row->now === 'active' && in_array($row->was, [null, 'never_visited'], true);

            return [
                'start' => $sum($stood, fn (object $row): bool => $row->was === 'active'),
                'new' => $sum($moves, fn (object $row): bool => $joining($row) && $row->joined),
                'first' => $sum($moves, fn (object $row): bool => $joining($row) && ! $row->joined),
                'back' => $sum($moves, fn (object $row): bool => self::cameBack($row)),
                'quiet' => $sum($moves, fn (object $row): bool => self::wentQuiet($row)),
                'end' => $sum($stood, fn (object $row): bool => $row->now === 'active'),
                'quietBefore' => $sum($stood, fn (object $row): bool => in_array($row->was, self::QUIET, true)),
            ];
        };

        $is = $read($now);
        $was = $before === null ? null : $read($before);

        return array_map(fn (string $key): array => [
            'key' => $key,
            'now' => $is[$key],
            'before' => $was[$key] ?? null,
            // What a move is a share of: the Members quiet, or Active, the day before the dates.
            ...match ($key) {
                'back' => ['base' => $is['quietBefore']],
                'quiet' => ['base' => $is['start']],
                default => [],
            },
        ], ['start', 'new', 'first', 'back', 'quiet', 'end']);
    }

    /**
     * A set with its own order (tiers, stages, Rhythms) lists every one of its parts, the empty ones too; the rest
     * list the parts there are.
     *
     * @param  Collection<int, string>  $keys
     * @param  list<string>  $tiers
     * @return Collection<int, string>
     */
    private function order(string $part, Collection $keys, array $tiers): Collection
    {
        $fixed = match ($part) {
            'tier' => $tiers === [] ? null : collect($tiers)->merge($keys->diff($tiers)->sort()),
            'stage' => collect(Stage::cases())->map->value,
            'rhythm' => collect(Rhythm::cases())->map->value,
            'from', 'to' => collect(self::QUIET),
            default => null,
        };

        return ($fixed ?? $keys->sort())->values();
    }

    /**
     * Members on the day, by where they stood and the part they fall in.
     *
     * @param  list<string>  $tiers
     * @return Collection<int, object{key: string, now: string, members: int}>
     *
     * @throws TenantNotSet
     */
    private function standing(CarbonImmutable $day, string $part, array $tiers): Collection
    {
        $profile = MemberFacts::PROFILE;
        $key = $this->dimension($part, $tiers);

        return $this->facts->profiles()
            ->joinSub($this->stagesOn($day), 'now', 'now.member_id', '=', "{$profile}.member_id")
            ->groupByRaw("{$key}, now.stage")
            ->selectRaw("coalesce({$key}, '') as key, now.stage as now, count(*) as members")
            ->get()
            ->map(fn (object $row): object => (object) ['key' => (string) $row->key, 'now' => $row->now, 'members' => (int) $row->members]);
    }

    /**
     * Members on the last day by where they stood the day before the dates (null before they joined) and on it.
     *
     * @return Collection<int, object{was: string|null, now: string, members: int}>
     *
     * @throws TenantNotSet
     */
    private function moved(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $profile = MemberFacts::PROFILE;

        return $this->facts->profiles()
            ->joinSub($this->stagesOn($to), 'now', 'now.member_id', '=', "{$profile}.member_id")
            ->leftJoinSub($this->stagesOn($from->subDay()), 'was', 'was.member_id', '=', "{$profile}.member_id")
            ->groupByRaw('was.stage, now.stage')
            ->selectRaw('was.stage as was, now.stage as now, count(*) as members')
            ->get()
            ->map(fn (object $row): object => (object) ['was' => $row->was, 'now' => $row->now, 'members' => (int) $row->members]);
    }

    /**
     * Every move between stages in the dates (a stage period starting in them, against the one before it; null on
     * joining), by part: how many of each kind, and whether the Member joined in the dates (their first stage starts in
     * them). A Member counts once for each move.
     *
     * @param  list<string>  $tiers
     * @return Collection<int, object{key: string, was: string|null, now: string, joined: bool, members: int}>
     *
     * @throws TenantNotSet
     */
    private function moves(CarbonImmutable $from, CarbonImmutable $to, ?string $part = null, array $tiers = []): Collection
    {
        $profile = MemberFacts::PROFILE;
        $key = match ($part) {
            null => "''",
            'from' => 'move.was',
            'to', 'stage' => 'move.now',
            default => $this->dimension($part, $tiers),
        };
        $steps = $this->history->stages()
            ->select('member_id', 'stage', 'started_on')
            ->selectRaw('lag(stage) over (partition by member_id order by started_on) as was')
            ->selectRaw('min(started_on) over (partition by member_id) as joined_on');
        $moves = $this->history->stages()->newQuery()
            ->fromSub($steps, 'steps')
            ->whereBetween('started_on', [$from->toDateString(), $to->toDateString()])
            ->select('member_id', 'was', 'stage as now')
            ->selectRaw('joined_on >= ? as joined', [$from->toDateString()]);

        return $this->facts->profiles()
            ->joinSub($moves, 'move', 'move.member_id', '=', "{$profile}.member_id")
            ->groupByRaw($part === null ? 'move.was, move.now, move.joined' : "{$key}, move.was, move.now, move.joined")
            ->selectRaw("coalesce({$key}, '') as key, move.was as was, move.now as now, move.joined as joined, count(*) as members")
            ->get()
            ->map(fn (object $row): object => (object) ['key' => (string) $row->key, 'was' => $row->was, 'now' => $row->now, 'joined' => (bool) $row->joined, 'members' => (int) $row->members]);
    }

    /**
     * Members who joined in the dates (`Lifecycle::joins`), by part or by the day they joined.
     *
     * @param  list<string>  $tiers
     * @param  list<string>|null  $outlets
     * @return Collection<int, object{key: string, members: int}>
     *
     * @throws TenantNotSet
     */
    private function joined(CarbonImmutable $from, CarbonImmutable $to, ?string $part = null, array $tiers = [], ?array $outlets = null): Collection
    {
        $profile = MemberFacts::PROFILE;
        $key = match ($part) {
            null => "''",
            'joined_on' => 'first.joined_on::text',
            default => $this->dimension($part, $tiers),
        };

        return $this->facts->profiles()
            ->joinSub($this->lifecycle->joins($from, $to, $outlets), 'first', 'first.member_id', '=', "{$profile}.member_id")
            ->when($part !== null, fn (Builder $query) => $query->groupByRaw($key))
            ->selectRaw("coalesce({$key}, '') as key, count(*) as members")
            ->get()
            ->map(fn (object $row): object => (object) ['key' => (string) $row->key, 'members' => (int) $row->members]);
    }

    /**
     * The Second-Order Rate's cohort for the dates (`Lifecycle::secondOrderCohort`) by part, or by the day they
     * joined: how many, and how many of them ordered a second time.
     *
     * @param  list<string>  $tiers
     * @param  list<string>|null  $outlets
     * @return Collection<int, object{key: string, members: int, second: int}>
     *
     * @throws TenantNotSet
     */
    private function cohort(CarbonImmutable $from, CarbonImmutable $to, ?string $part = null, array $tiers = [], ?array $outlets = null): Collection
    {
        $profile = MemberFacts::PROFILE;
        $key = match ($part) {
            null => "''",
            'joined_on' => 'cohort.joined_on::text',
            default => $this->dimension($part, $tiers),
        };

        return $this->facts->profiles()
            ->joinSub($this->lifecycle->secondOrderCohort($from, $to, $outlets), 'cohort', 'cohort.member_id', '=', "{$profile}.member_id")
            ->when($part !== null, fn (Builder $query) => $query->groupByRaw($key))
            ->selectRaw("coalesce({$key}, '') as key, count(*) as members, count(*) filter (where cohort.second) as second")
            ->get()
            ->map(fn (object $row): object => (object) ['key' => (string) $row->key, 'members' => (int) $row->members, 'second' => (int) $row->second]);
    }

    /**
     * Each Member's Lifecycle Stage on the day: the period in a stage that covers it.
     *
     * @throws TenantNotSet
     */
    private function stagesOn(CarbonImmutable $day): Builder
    {
        $date = $day->toDateString();

        return $this->history->stages()
            ->where('started_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhere('ended_on', '>=', $date))
            ->select('member_id', 'stage');
    }

    /**
     * What a part is, in SQL over the profile and the stages joined to it. A Member with no tier recorded is at the
     * lowest, as the CDP shows them (8a2).
     *
     * @param  list<string>  $tiers
     */
    private function dimension(string $part, array $tiers): string
    {
        $profile = MemberFacts::PROFILE;

        return match ($part) {
            'tier' => $tiers === [] ? "{$profile}.tier" : "coalesce({$profile}.tier, {$this->facts->profiles()->getConnection()->escape($tiers[0])})",
            'channel' => "{$profile}.main_channel",
            'rhythm' => Rhythm::sql("{$profile}.usual_gap_days"),
            'outlet' => "{$profile}.joined_outlet_id",
            'joinSource' => "{$profile}.join_source",
            'firstChannel' => "{$profile}.first_channel",
            'stage' => 'now.stage',
        };
    }

    private static function cameBack(object $row): bool
    {
        return $row->now === 'active' && in_array($row->was, self::QUIET, true);
    }

    private static function wentQuiet(object $row): bool
    {
        return $row->was === 'active' && in_array($row->now, self::QUIET, true);
    }

    private static function ratio(int|float $part, int|float $whole): ?float
    {
        return $whole == 0 ? null : $part / $whole;
    }
}
