<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LoyaltyHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;

/**
 * Loyalty Performance's figure pages (CDP v1.1 gaps W10; prototype v1.1 `points-issued.html`, `points-used.html`,
 * `points-expired.html`, `points-outstanding.html`, `estimated-liability.html`, `redemption-rate.html`,
 * `redeeming-members.html`): Loyalty Performance's points (Loyalty::points), with the two figures only these pages
 * draw, and each page's breakdowns. Totals only, never a Member.
 *
 * - Redemption Rate: the points used over the points issued, point by point, each point's own.
 * - Redeeming Members: the Members who spent points, as cash off a bill or on a Reward, each once in a point however
 *   often they spent.
 * - By Order Channel: the channel of the order the points were earned on; points not on an order (a profile offer's,
 *   a referral's) have none.
 * - By Reward Type: points taken off a bill (`cash`) and points exchanged for a Reward's Voucher (`voucher`).
 * - By tier: the points of the Members on each tier on the as-of date, as Loyalty Performance's tiers and a tier's
 *   page count them, so a Member who moved tier takes their history with them; flows in the period and the period
 *   before, stocks at the period's end and on the day before it.
 */
final readonly class LoyaltyMeasures
{
    /** A figure page's slug, the prototype's file name, and the figure it reads. */
    public const array MEASURES = [
        'points-issued' => 'issued',
        'points-used' => 'used',
        'points-expired' => 'expired',
        'points-outstanding' => 'outstanding',
        'estimated-liability' => 'liability',
        'redemption-rate' => 'rate',
        'redeeming-members' => 'redeeming',
    ];

    public function __construct(
        private Loyalty $loyalty,
        private LoyaltyHistory $history,
        private MemberFacts $facts,
    ) {}

    /**
     * The figure's reading: Loyalty::points with the rate and the redeeming Members, and the figure's breakdowns,
     * `reward` only where Members can spend points on Rewards (the Mobile App).
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @param  value-of<self::MEASURES>  $figure
     * @return array{
     *     series: array<string, list<int|float|null>>,
     *     now: array<string, int|float|null>,
     *     previous: array<string, list<int|float|null>>|null,
     *     was: array<string, int|float|null>|null,
     *     before: array{outstanding: int, liability: int}|null,
     *     breakdown: array{
     *         channel?: list<array{key: string, now: int, was: int|null}>,
     *         reward?: list<array{key: string, now: int, was: int|null}>,
     *         tier: list<array{key: string, label: string, now: array{issued: int, used: int, expired: int, redeeming: int, outstanding: int, liability: int}, was: array{issued: int, used: int, expired: int, redeeming: int}|null, before: array{outstanding: int, liability: int}|null}>
     *     }
     * }
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, array $terms, string $figure, bool $rewards): array
    {
        $points = $this->loyalty->points($period, $terms);
        // A compare point the range has none for is null.
        $rate = fn (?int $used, ?int $issued): ?float => $used === null || ! $issued ? null : round($used / $issued, 4);
        $rates = fn (array $used, array $issued): array => array_map($rate, $used, $issued);

        $points['series']['rate'] = $rates($points['series']['used'], $points['series']['issued']);
        $points['now']['rate'] = $rate($points['now']['used'], $points['now']['issued']);

        if ($points['previous'] !== null) {
            $points['previous']['rate'] = $rates($points['previous']['used'], $points['previous']['issued']);
        }

        if ($points['was'] !== null) {
            $points['was']['rate'] = $rate($points['was']['used'], $points['was']['issued']);
        }

        if ($figure === 'redeeming') {
            $redeeming = $this->redeeming($period);
            $points['series']['redeeming'] = $redeeming['series'];
            $points['now']['redeeming'] = $redeeming['now'];

            if ($points['previous'] !== null) {
                $points['previous']['redeeming'] = $redeeming['previous'];
            }

            if ($points['was'] !== null) {
                $points['was']['redeeming'] = $redeeming['was'];
            }
        }

        return [
            ...$points,
            'breakdown' => [
                ...($figure === 'issued' ? ['channel' => $this->channels($period, 'points_earned')] : []),
                ...($figure === 'used' && $rewards ? ['reward' => $this->rewards($period)] : []),
                'tier' => $this->tiers($period, $terms),
            ],
        ];
    }

    /**
     * Points taken off bills in the chosen dates (Points Used's Cash Uses): the points, what they took off at the
     * programme's rate now (D16), the orders they came off, and the points by Order Channel, the most first.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @return array{points: int, discount: int, uses: int, channels: list<array{key: string, points: int}>}
     *
     * @throws TenantNotSet
     */
    public function cash(Period $period, array $terms): array
    {
        $rows = $this->history->channels()
            ->whereBetween('business_date', [$period->start()->toDateString(), $period->end->toDateString()])
            ->groupBy('channel')
            ->selectRaw('channel, sum(points_spent_cash) as points, sum(cash_uses) as uses')
            ->get();
        $points = (int) $rows->sum('points');

        return [
            'points' => $points,
            'discount' => $this->loyalty->worth($points, $terms),
            'uses' => (int) $rows->sum('uses'),
            'channels' => $rows->filter(fn (object $row): bool => (int) $row->points !== 0)
                ->map(fn (object $row): array => ['key' => (string) $row->channel, 'points' => (int) $row->points])
                ->sortByDesc('points')->values()->all(),
        ];
    }

    /**
     * A column of cdp_points_channels_daily by Order Channel ('' for none), in the period and the period before, the
     * most in the period first.
     *
     * @return list<array{key: string, now: int, was: int|null}>
     *
     * @throws TenantNotSet
     */
    private function channels(Period $period, string $column): array
    {
        $previous = $period->previous();
        $within = $this->within($period);

        return $this->history->channels()
            ->whereBetween('business_date', array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $period->span()))
            ->groupBy('channel')
            ->selectRaw("coalesce(channel, '') as channel, coalesce(sum({$column}) filter (where {$within['now']}), 0) as now, coalesce(sum({$column}) filter (where {$within['was']}), 0) as was", [...$within['nowBindings'], ...$within['wasBindings']])
            ->orderByDesc('now')->orderBy('channel')
            ->get()
            ->map(fn (object $row): array => ['key' => (string) $row->channel, 'now' => (int) $row->now, 'was' => $previous === null ? null : (int) $row->was])
            ->filter(fn (array $row): bool => $row['now'] !== 0 || ($row['was'] ?? 0) !== 0)
            ->values()->all();
    }

    /**
     * Points used by what they bought: taken off a bill, then exchanged for a Reward's Voucher, the prototype's order.
     *
     * @return list<array{key: string, now: int, was: int|null}>
     *
     * @throws TenantNotSet
     */
    private function rewards(Period $period): array
    {
        $previous = $period->previous();
        $within = $this->within($period);
        $row = $this->history->channels()
            ->whereBetween('business_date', array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $period->span()))
            ->selectRaw(implode(', ', [
                "coalesce(sum(points_spent_cash) filter (where {$within['now']}), 0) as cash_now",
                "coalesce(sum(points_spent_cash) filter (where {$within['was']}), 0) as cash_was",
                "coalesce(sum(points_spent_voucher) filter (where {$within['now']}), 0) as voucher_now",
                "coalesce(sum(points_spent_voucher) filter (where {$within['was']}), 0) as voucher_was",
            ]), [...$within['nowBindings'], ...$within['wasBindings'], ...$within['nowBindings'], ...$within['wasBindings']])
            ->first();

        return array_map(fn (string $key): array => [
            'key' => $key,
            'now' => (int) ($row->{"{$key}_now"} ?? 0),
            'was' => $previous === null ? null : (int) ($row->{"{$key}_was"} ?? 0),
        ], ['cash', 'voucher']);
    }

    /**
     * Each tier's points, the programme's tiers lowest first, each kept at nought, then a tier the programme no longer
     * has, under its code. A Member with no tier recorded is at the lowest, as Loyalty::tiers counts them.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @return list<array{key: string, label: string, now: array{issued: int, used: int, expired: int, redeeming: int, outstanding: int, liability: int}, was: array{issued: int, used: int, expired: int, redeeming: int}|null, before: array{outstanding: int, liability: int}|null}>
     *
     * @throws TenantNotSet
     */
    private function tiers(Period $period, array $terms): array
    {
        $programme = collect($terms['tiers'])->keyBy('code');
        $lowest = $programme->keys()->first();
        $previous = $period->previous();
        $dayBefore = $period->dayBefore();
        $within = $this->within($period);
        $daily = MemberFacts::POINTS_DAILY;
        $net = 'points_earned - points_redeemed - points_expired + points_adjusted';
        $flows = fn (string $when, string $as): string => implode(', ', [
            "coalesce(sum(points_earned) filter (where {$when}), 0) as {$as}issued",
            "coalesce(sum(points_redeemed) filter (where {$when}), 0) as {$as}used",
            "coalesce(sum(points_expired) filter (where {$when}), 0) as {$as}expired",
            "count(distinct {$daily}.member_id) filter (where points_redeemed > 0 and {$when}) as {$as}redeeming",
        ]);
        $repeat = fn (array $bindings): array => [...$bindings, ...$bindings, ...$bindings, ...$bindings];
        $holders = $this->facts->profilesOn($period->end)->select(MemberFacts::PROFILE.'.member_id', MemberFacts::PROFILE.'.tier');
        $columns = ['issued', 'used', 'expired', 'redeeming', 'was_issued', 'was_used', 'was_expired', 'was_redeeming', 'held', 'held_before'];

        $rows = $this->facts->pointsDaily()
            ->joinSub($holders, 'holders', 'holders.member_id', '=', "{$daily}.member_id")
            ->where('business_date', '<=', $period->span()[1]->toDateString())
            ->groupBy('holders.tier')
            ->selectRaw(implode(', ', [
                'holders.tier',
                $flows($within['now'], ''),
                $flows($within['was'], 'was_'),
                "coalesce(sum({$net}) filter (where business_date <= ?), 0) as held",
                "coalesce(sum({$net}) filter (where business_date <= ?), 0) as held_before",
            ]), [...$repeat($within['nowBindings']), ...$repeat($within['wasBindings']), $period->end->toDateString(), ($dayBefore ?? $period->start()->subDay())->toDateString()])
            ->get()
            ->groupBy(fn (object $row): string => $row->tier ?? $lowest ?? '')
            ->reject(fn (Collection $group, string $code): bool => $code === '')
            ->map(fn (Collection $group): array => array_combine($columns, array_map(fn (string $column): int => (int) $group->sum($column), $columns)));

        return $programme->keys()->merge($rows->keys()->diff($programme->keys())->sort())
            ->map(function (string $code) use ($programme, $rows, $previous, $dayBefore, $terms, $columns): array {
                $sums = $rows->get($code, array_fill_keys($columns, 0));

                return [
                    'key' => $code,
                    'label' => $programme->get($code)['name'] ?? $code,
                    'now' => [
                        'issued' => $sums['issued'],
                        'used' => $sums['used'],
                        'expired' => $sums['expired'],
                        'redeeming' => $sums['redeeming'],
                        'outstanding' => $sums['held'],
                        'liability' => $this->loyalty->worth($sums['held'], $terms),
                    ],
                    'was' => $previous === null ? null : ['issued' => $sums['was_issued'], 'used' => $sums['was_used'], 'expired' => $sums['was_expired'], 'redeeming' => $sums['was_redeeming']],
                    'before' => $dayBefore === null ? null : ['outstanding' => $sums['held_before'], 'liability' => $this->loyalty->worth($sums['held_before'], $terms)],
                ];
            })
            ->values()->all();
    }

    /**
     * The Members who spent points in each point of the period and of the compare range, and in each as a whole; a
     * compare point the range has none for is null.
     *
     * @return array{series: list<int>, now: int, previous: list<int|null>, was: int}
     *
     * @throws TenantNotSet
     */
    private function redeeming(Period $period): array
    {
        $trend = $period->trend();
        $previous = $period->previous();
        // Each span a row: the period's points, the period before's, then the two periods whole.
        $spans = [
            ...array_map(fn (array $point): array => ['now', $point[0], $point[1]], $trend->points),
            ...array_map(fn (array $point): array => ['previous', $point[0], $point[1]], array_filter($trend->previous ?? [])),
            ['period', $period->start(), $period->end],
            ...($previous === null ? [] : [['was', $previous[0], $previous[1]]]),
        ];
        $values = implode(', ', array_map(
            fn (int $index, array $span): string => sprintf("(%d, date '%s', date '%s')", $index, $span[1]->toDateString(), $span[2]->toDateString()),
            array_keys($spans),
            $spans,
        ));
        $daily = MemberFacts::POINTS_DAILY;

        $counts = $this->facts->pointsDaily()
            ->crossJoin(new Expression("(values {$values}) as spans (span, starts, ends)"))
            ->whereRaw("{$daily}.business_date between spans.starts and spans.ends")
            ->where('points_redeemed', '>', 0)
            ->groupBy('spans.span')
            ->selectRaw("spans.span, count(distinct {$daily}.member_id) as members")
            ->pluck('members', 'span')
            ->map(fn (mixed $members): int => (int) $members);
        $of = fn (string $kind): array => array_values(array_map(fn (int $index): int => $counts->get($index, 0), array_keys(array_filter($spans, fn (array $span): bool => $span[0] === $kind))));

        // Each compare point's count in its place, null where the range has none.
        $counted = array_combine(array_keys(array_filter($trend->previous ?? [])), $of('previous'));
        $previous = array_map(fn (int $index): ?int => $counted[$index] ?? null, array_keys($trend->previous ?? []));

        return ['series' => $of('now'), 'now' => $of('period')[0] ?? 0, 'previous' => $previous, 'was' => $of('was')[0] ?? 0];
    }

    /**
     * The conditions for a row of the period (`now`) and of the period before (`was`, never true when there is none),
     * on `business_date`, with their bindings.
     *
     * @return array{now: string, was: string, nowBindings: list<string>, wasBindings: list<string>}
     */
    private function within(Period $period): array
    {
        $previous = $period->previous();

        return [
            'now' => 'business_date between ? and ?',
            'was' => $previous === null ? 'false' : 'business_date between ? and ?',
            'nowBindings' => [$period->start()->toDateString(), $period->end->toDateString()],
            'wasBindings' => $previous === null ? [] : [$previous[0]->toDateString(), $previous[1]->toDateString()],
        ];
    }
}
