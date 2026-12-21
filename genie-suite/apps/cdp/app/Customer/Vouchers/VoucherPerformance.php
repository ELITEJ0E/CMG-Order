<?php

namespace App\Customer\Vouchers;

use App\Analytics\Period;
use App\Analytics\Stage;
use App\Analytics\TrendPoints;
use App\Customer\BusinessDay;
use App\Customer\Orders\PosOrder;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Warehouse\LifecycleHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * A Voucher's Performance tab (CDP hi-fi v1.0 `voucher.html`), live from the POS Orders that used it. A use is a copy
 * confirmed on an order that was not voided and did not give the copy back (slice 06b, D10), on the order's business
 * date. Its sales are the order's value before the discount, its Gross Sales (prototype v1.1 `voucher-model.js`: "Order
 * value, before the discount"; Campaigns count their sales before it too, HITL 93); its discount is what the copy took
 * off, or for a cash voucher what it paid.
 *
 * - Voucher Trend: uses, discount, sales and Voucher ROI ((sales less discount) over discount) each day, against the
 *   period before, as long. Days before its first issue are gaps, not zeros. Compare vouchers draws up to four other
 *   Vouchers' figures over the same days (`trend`).
 * - New and Won Back Members: each use by who made it. New on the Member's first order; Won Back when, the day before,
 *   the warehouse's stage history had them Dormant (not Lapsing or At risk, HITL 33); Regulars otherwise.
 * - Repeat Orders: each Member who used it, by when they next ordered with no Voucher after their last use in the dates:
 *   within 30 days, 31 to 60, not in 60, or too soon to tell. Members, not uses, as prototype v1.1 counts them on a
 *   Voucher's page ("Its users who ordered again with no voucher"; HITL 53's uses superseded, W9), so a Member who used
 *   it three times counts once. Voucher Performance still counts uses (`overview`).
 * - Breakdown: the uses by order channel and by outlet, with the discount they took.
 *
 * Voucher Performance (CDP hi-fi v1.0 `voucher-performance.html`, HITL 3 group A) reads the same figures over every
 * Voucher at once (`overview`), by the same rules, so its rows agree with each Voucher's own page: the copies issued
 * in the chosen dates and how many of them were used by the as-of date (the use rate), then the uses, who made them
 * and whether they came back, each Voucher and all of them together. Each of its figure pages (`measure`, A1b) reads
 * every figure point by point (HITL 54) in both periods, and the uses split by Voucher, order channel, outlet and how the copy was
 * given.
 */
final readonly class VoucherPerformance
{
    /**
     * Whether a use's Member had ordered before its order: false for a use on the Member's first order (v1.1's New
     * Members), over `reservations` joined to its `pos_orders`.
     */
    public const string RETURNING = <<<'SQL'
        exists (
            select 1 from pos_orders as earlier
            where earlier.tenant_id = pos_orders.tenant_id and earlier.member_id = reservations.member_id
                and earlier.voided_at is null and earlier.completed_at < pos_orders.completed_at
        )
        SQL;

    /** Days within which a next order counts as back, in the Repeat Orders' parts. */
    public const BACK_WITHIN = [30, 60];

    /** The stages a Member is won back from: only a Dormant Member had been lost; Lapsing and At risk ones count as Regulars (HITL 33). */
    public const WON_BACK_FROM = [Stage::Dormant];

    /** Outlets listed in the Breakdown, the most uses first. */
    public const OUTLETS_SHOWN = 12;

    /** Other Vouchers drawn on Voucher Trend at once (Compare vouchers, HITL 30). */
    public const COMPARED_AT_MOST = 4;

    public function __construct(private LifecycleHistory $history) {}

    /**
     * @return array{
     *     series: array<string, list<int|float|null>>,
     *     previous: array<string, list<int|float|null>>|null,
     *     now: array<string, int|float|null>,
     *     before: array<string, int|float|null>|null,
     *     who: array{new: int, wonBack: int, regular: int}|null,
     *     repeat: array{within30: int, within60: int, notBack: int, tooSoon: int},
     *     breakdown: array{channel: list<array{key: string, used: int, discount: int}>, outlet: list<array{key: string, used: int, discount: int}>}
     * }
     */
    public function read(Voucher $voucher, Period $period): array
    {
        $previous = $period->previous();
        $startedOn = $voucher->first_issued_at === null ? null : BusinessDay::on($voucher->first_issued_at);
        $uses = $this->uses($voucher, ...$period->span());
        $now = $uses->filter(fn (object $use): bool => $period->holds($use->business_date))->values();
        $before = $previous === null ? null : $uses->filter(fn (object $use): bool => $period->previousHolds($use->business_date))->values();
        // A period before the Voucher was first issued has nothing to compare with.
        $compares = $previous !== null && $startedOn !== null && $startedOn->lte($previous[1]);

        return [
            'series' => self::series($now, $period->trend(), false, $startedOn),
            'previous' => $compares ? self::series($before, $period->trend(), true, $startedOn) : null,
            'now' => self::totals($now),
            'before' => $compares ? self::totals($before) : null,
            'who' => $this->who($now),
            'repeat' => self::repeat(self::lastUses($now), $this->nextOrders($now), $period->end),
            'breakdown' => [
                'channel' => self::breakdown($now, 'channel'),
                'outlet' => array_slice(self::breakdown($now, 'outlet_id'), 0, self::OUTLETS_SHOWN),
            ],
        ];
    }

    /**
     * Voucher Performance over every Voucher (HITL 3 group A): the totals in the chosen dates and the period before,
     * point by point (HITL 54) for the cards' spark lines; who made the uses and whether they came back; and each Voucher issued or
     * used in the chosen dates with its own figures, by the same rules as its page.
     *
     * @return array{
     *     series: array<string, list<int|float|null>>,
     *     now: array<string, int|float|null>,
     *     before: array<string, int|float|null>|null,
     *     who: array{new: int, wonBack: int, regular: int}|null,
     *     repeat: array{within30: int, within60: int, notBack: int, tooSoon: int},
     *     vouchers: list<array<string, mixed>>
     * }
     */
    public function overview(Period $period): array
    {
        $previous = $period->previous();
        $uses = $this->uses(null, ...$period->span());
        $issued = self::issued(...$period->span());
        $inPeriod = fn (object $row): bool => $period->holds($row->business_date);
        $now = $uses->filter($inPeriod)->values();
        $issuedNow = $issued->filter($inPeriod)->values();
        $next = $this->nextOrders($now);
        $groups = $this->groups($now);

        $before = null;

        if ($previous !== null) {
            $inBefore = fn (object $row): bool => $period->previousHolds($row->business_date);
            $before = [...self::totals($uses->filter($inBefore)), ...self::issuedTotals($issued->filter($inBefore))];
        }

        return [
            'series' => self::overviewSeries($now, $issuedNow, $period->trend(), false),
            'now' => [...self::totals($now), ...self::issuedTotals($issuedNow)],
            'before' => $before,
            'who' => $groups === null ? null : self::groupCounts($now, $groups),
            'repeat' => self::repeat($now, $next, $period->end),
            'vouchers' => self::byVoucher($now, $issuedNow, $groups, $next, $period->end),
        ];
    }

    /**
     * All Vouchers' figures (prototype v1.1 `vouchers.html`, `period:'live'`; `voucher-model.js` `figures`): each Voucher
     * issued or used in the chosen dates with its own figures, by its ID, as Voucher Performance's rows (`overview`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function vouchers(Period $period): array
    {
        $start = $period->start();
        $uses = $this->uses(null, $start, $period->end);

        return collect(self::byVoucher($uses, self::issued($start, $period->end), $this->groups($uses), $this->nextOrders($uses), $period->end))
            ->keyBy('id')
            ->all();
    }

    /**
     * Another Voucher's Voucher Trend for Compare vouchers (HITL 30): each figure point by point over the same points, with
     * gaps before its first issue, and no period before.
     *
     * @return array<string, list<int|float|null>>
     */
    public function trend(Voucher $voucher, Period $period): array
    {
        $start = $period->start();
        $startedOn = $voucher->first_issued_at === null ? null : BusinessDay::on($voucher->first_issued_at);

        return self::series($this->uses($voucher, $start, $period->end), $period->trend(), false, $startedOn);
    }

    /**
     * A Voucher Performance figure's page (CDP hi-fi v1.0 `vouchers-used.html`, `discount-given.html`,
     * `voucher-order-sales.html`, `voucher-roi.html`; HITL 3 group A): every figure point by point (HITL 54) over every Voucher, in the
     * chosen dates and the period before, as long; the totals; and the uses split by Voucher, order channel, outlet and
     * how the copy was given (its Offer Issue's source), each part in both periods. A page reads its own figure from
     * the parts, Voucher ROI from their sales and discount, so its rows add up to its total.
     *
     * @return array{
     *     series: array<string, list<int|float|null>>,
     *     previous: array<string, list<int|float|null>>|null,
     *     now: array<string, int|float|null>,
     *     before: array<string, int|float|null>|null,
     *     breakdown: array<string, list<array{key: string, now: array{used: int, discount: int, sales: int}, before: array{used: int, discount: int, sales: int}|null}>>
     * }
     */
    public function measure(Period $period): array
    {
        $previous = $period->previous();
        $uses = $this->uses(null, ...$period->span());
        $issued = self::issued(...$period->span());
        $inPeriod = fn (object $row): bool => $period->holds($row->business_date);
        $inBefore = fn (object $row): bool => $period->previousHolds($row->business_date);
        [$now, $before] = [$uses->filter($inPeriod)->values(), $previous === null ? null : $uses->filter($inBefore)->values()];
        [$issuedNow, $issuedBefore] = [$issued->filter($inPeriod)->values(), $issued->filter($inBefore)->values()];

        return [
            'series' => self::overviewSeries($now, $issuedNow, $period->trend(), false),
            'previous' => $previous === null ? null : self::overviewSeries($before, $issuedBefore, $period->trend(), true),
            'now' => [...self::totals($now), ...self::issuedTotals($issuedNow)],
            'before' => $previous === null ? null : [...self::totals($before), ...self::issuedTotals($issuedBefore)],
            'breakdown' => [
                'voucher' => self::parts($now, $before, 'voucher_id'),
                'channel' => self::parts($now, $before, 'channel'),
                'outlet' => self::parts($now, $before, 'outlet_id'),
                'source' => self::parts($now, $before, 'source'),
            ],
        ];
    }

    /**
     * The Voucher's uses from `$from` to `$to`, or every Voucher's, each with its Voucher, how its copy was given (its
     * Offer Issue's source), its order's day, outlet, channel and sales, and whether the Member had ordered before it.
     *
     * @return Collection<int, object{voucher_id: int, source: string|null, member_id: string, discount: int, sales: int, business_date: string, completed_at: string, outlet_id: string, channel: string, returning: bool}>
     */
    private function uses(?Voucher $voucher, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Reservation::query()
            ->join('member_vouchers', 'member_vouchers.id', '=', 'reservations.member_voucher_id')
            ->join('pos_orders', fn ($join) => $join->on('pos_orders.tenant_id', '=', 'reservations.tenant_id')->on('pos_orders.pos_order_id', '=', 'reservations.pos_order_id'))
            ->leftJoin('offer_issues', 'offer_issues.id', '=', 'member_vouchers.offer_issue_id')
            ->when($voucher !== null, fn ($query) => $query->where('member_vouchers.voucher_id', $voucher?->id))
            // A test copy's use is no use of the Voucher (HITL 63); its order still counts in sales, as any order.
            ->where('member_vouchers.test', false)
            ->whereIn('reservations.kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->where('reservations.status', ReservationStatus::Confirmed)
            ->whereNull('reservations.returned_at')
            ->whereNull('pos_orders.voided_at')
            ->whereBetween('pos_orders.business_date', [$from->toDateString(), $to->toDateString()])
            ->select(['member_vouchers.voucher_id', 'reservations.pos_order_id', 'offer_issues.source', 'reservations.member_id', 'reservations.discount', 'pos_orders.outlet_id', 'pos_orders.channel'])
            ->selectRaw('pos_orders.business_date::text as business_date, pos_orders.completed_at, pos_orders.gross as sales')
            ->selectRaw(self::RETURNING.' as returning')
            ->toBase()
            ->get()
            ->map(function (object $use): object {
                $use->voucher_id = (int) $use->voucher_id;
                $use->discount = (int) $use->discount;
                $use->sales = (int) $use->sales;
                $use->returning = (bool) $use->returning;

                return $use;
            })
            ->pipe(fn (Collection $uses): Collection => self::salesOncePerVoucher($uses));
    }

    /**
     * A stackable line-level Voucher can be used more than once on an order (V14): each use counts, and takes its
     * discount, but the order's sales count once for the Voucher, on the use that took the most off (the first on a
     * tie), so that Voucher ROI keeps the sales of a use that took a discount.
     *
     * @param  Collection<int, object>  $uses
     * @return Collection<int, object>
     */
    private static function salesOncePerVoucher(Collection $uses): Collection
    {
        $carrier = [];

        foreach ($uses as $index => $use) {
            $key = $use->voucher_id.'|'.$use->pos_order_id;

            if (! isset($carrier[$key]) || $use->discount > $uses[$carrier[$key]]->discount) {
                $carrier[$key] = $index;
            }
        }

        $carriers = array_flip($carrier);

        return $uses->map(function (object $use, int $index) use ($carriers): object {
            if (! isset($carriers[$index])) {
                $use->sales = 0;
            }

            return $use;
        });
    }

    /**
     * Each figure a point at a time (HITL 54: by the day, the week or the month), Voucher ROI from the point's own sales
     * and discount; null for a point that ends before the Voucher was first issued.
     *
     * @param  Collection<int, object>  $uses
     * @return array<string, list<int|float|null>>
     */
    private static function series(Collection $uses, TrendPoints $trend, bool $previous, ?CarbonImmutable $startedOn): array
    {
        $points = $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): ?array => $startedOn !== null && $to->gte($startedOn)
            ? self::totals(self::between($uses, $from, $to))
            : null, $previous);

        return collect(['used', 'discount', 'sales', 'roi'])
            ->mapWithKeys(fn (string $figure): array => [$figure => array_map(fn (?array $totals): int|float|null => $totals[$figure] ?? null, $points)])
            ->all();
    }

    /**
     * The rows whose business date falls in a point.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private static function between(Collection $rows, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $rows->filter(fn (object $row): bool => $row->business_date >= $from->toDateString() && $row->business_date <= $to->toDateString());
    }

    /**
     * The uses' count, discount and order sales, and their Voucher ROI. Voucher ROI counts only the sales of the uses
     * that took a discount (prototype v1.1 `voucher-model.js` `salesD`): a Voucher that costs nothing, such as a
     * bonus-points one, would otherwise raise every other Voucher's return.
     *
     * @param  Collection<int, object>  $uses
     * @return array{used: int, discount: int, sales: int, roi: float|null}
     */
    private static function totals(Collection $uses): array
    {
        $discount = (int) $uses->sum('discount');

        return ['used' => $uses->count(), 'discount' => $discount, 'sales' => (int) $uses->sum('sales'), 'roi' => self::roi($discount, self::discountedSales($uses))];
    }

    /**
     * The order sales of the uses that took a discount, what Voucher ROI is counted on.
     *
     * @param  Collection<int, object>  $uses
     */
    private static function discountedSales(Collection $uses): int
    {
        return (int) $uses->filter(fn (object $use): bool => $use->discount > 0)->sum('sales');
    }

    /**
     * Voucher ROI: the sales less the discount, for each ringgit of discount; none with no discount.
     */
    private static function roi(int $discount, int $discountedSales): ?float
    {
        return $discount === 0 ? null : ($discountedSales - $discount) / $discount;
    }

    /**
     * The uses by who made them. Null when the warehouse cannot be read, as Won Back needs its stage history.
     *
     * @param  Collection<int, object>  $uses
     * @return array{new: int, wonBack: int, regular: int}|null
     */
    private function who(Collection $uses): ?array
    {
        $groups = $this->groups($uses);

        return $groups === null ? null : self::groupCounts($uses, $groups);
    }

    /**
     * Each use's group, by its place in `$uses`: new on the Member's first order, won back when the day before the
     * warehouse's stage history had them Dormant, a regular otherwise. Null when the warehouse cannot be read.
     *
     * @param  Collection<int, object>  $uses
     * @return array<int, 'new'|'wonBack'|'regular'>|null
     */
    private function groups(Collection $uses): ?array
    {
        try {
            $lost = $this->lostDays($uses->where('returning', true));
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }

        return $uses->map(fn (object $use): string => match (true) {
            ! $use->returning => 'new',
            self::within($lost[$use->member_id] ?? [], CarbonImmutable::parse($use->business_date)->subDay()->toDateString()) => 'wonBack',
            default => 'regular',
        })->all();
    }

    /**
     * @param  Collection<int, object>  $uses
     * @param  array<int, string>  $groups
     * @return array{new: int, wonBack: int, regular: int}
     */
    private static function groupCounts(Collection $uses, array $groups): array
    {
        $counts = ['new' => 0, 'wonBack' => 0, 'regular' => 0];

        foreach ($uses->keys() as $index) {
            $counts[$groups[$index]]++;
        }

        return $counts;
    }

    /**
     * The periods each Member spent in a stage they are won back from (Dormant), around the days of their uses.
     *
     * @param  Collection<int, object>  $uses
     * @return array<string, list<array{0: string, 1: string|null}>>
     */
    private function lostDays(Collection $uses): array
    {
        if ($uses->isEmpty()) {
            return [];
        }

        $first = CarbonImmutable::parse($uses->min('business_date'))->subDay()->toDateString();
        $last = CarbonImmutable::parse($uses->max('business_date'))->subDay()->toDateString();
        $periods = [];

        foreach ($uses->pluck('member_id')->unique()->chunk(1000) as $members) {
            $this->history->stages()
                ->whereIn('member_id', $members->values()->all())
                ->whereIn('stage', array_map(fn (Stage $stage): string => $stage->value, self::WON_BACK_FROM))
                ->where('started_on', '<=', $last)
                ->where(fn ($query) => $query->whereNull('ended_on')->orWhere('ended_on', '>=', $first))
                ->get(['member_id', 'started_on', 'ended_on'])
                ->each(function (object $period) use (&$periods): void {
                    $periods[$period->member_id][] = [(string) $period->started_on, $period->ended_on === null ? null : (string) $period->ended_on];
                });
        }

        return $periods;
    }

    /**
     * @param  list<array{0: string, 1: string|null}>  $periods
     */
    private static function within(array $periods, string $day): bool
    {
        foreach ($periods as [$from, $to]) {
            if ($from <= $day && ($to === null || $to >= $day)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each Member's first use among `$uses`, by Member.
     *
     * @param  Collection<int, object>  $uses
     * @return Collection<string, object>
     */
    private static function firsts(Collection $uses): Collection
    {
        return $uses->sortBy('completed_at')->unique('member_id')->keyBy('member_id');
    }

    /**
     * The orders with no Voucher of each Member who made one of `$uses`, from their first use on, oldest first.
     *
     * @param  Collection<int, object>  $uses
     * @return array<string, list<array{0: string, 1: string}>> completed at and business date
     */
    private function nextOrders(Collection $uses): array
    {
        $firsts = self::firsts($uses);
        $orders = [];

        if ($firsts->isEmpty()) {
            return $orders;
        }

        foreach ($firsts->keys()->chunk(1000) as $members) {
            PosOrder::query()
                ->whereIn('member_id', $members->values()->all())
                ->whereNull('voided_at')
                ->where('completed_at', '>', $firsts->min('completed_at'))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('reservations')
                    ->whereColumn('reservations.tenant_id', 'pos_orders.tenant_id')
                    ->whereColumn('reservations.pos_order_id', 'pos_orders.pos_order_id')
                    ->whereIn('reservations.kind', [ReservationKind::Voucher->value, ReservationKind::CashVoucher->value])
                    ->where('reservations.status', ReservationStatus::Confirmed->value)
                    ->whereNull('reservations.returned_at'))
                ->orderBy('completed_at')
                ->toBase()
                ->get(['member_id', 'completed_at', 'business_date'])
                ->each(function (object $order) use (&$orders): void {
                    $orders[$order->member_id][] = [(string) $order->completed_at, (string) $order->business_date];
                });
        }

        return $orders;
    }

    /**
     * Each Member's last use, for Repeat Orders by Member on a Voucher's page.
     *
     * @param  Collection<int, object>  $uses
     * @return Collection<int, object>
     */
    private static function lastUses(Collection $uses): Collection
    {
        return $uses->sortBy(fn (object $use): string => (string) $use->completed_at)->keyBy('member_id')->values();
    }

    /**
     * Each use, by the days from it to its Member's next order with no Voucher.
     *
     * @param  Collection<int, object>  $uses
     * @param  array<string, list<array{0: string, 1: string}>>  $orders
     * @return array{within30: int, within60: int, notBack: int, tooSoon: int}
     */
    private static function repeat(Collection $uses, array $orders, CarbonImmutable $asOf): array
    {
        $parts = ['within30' => 0, 'within60' => 0, 'notBack' => 0, 'tooSoon' => 0];
        [$soon, $late] = self::BACK_WITHIN;

        foreach ($uses as $use) {
            $usedAt = CarbonImmutable::parse($use->completed_at);
            $next = null;

            foreach ($orders[$use->member_id] ?? [] as [$completedAt, $day]) {
                if (CarbonImmutable::parse($completedAt)->gt($usedAt)) {
                    $next = $day;

                    break;
                }
            }

            $used = CarbonImmutable::parse($use->business_date);
            $gap = $next === null ? null : (int) $used->diffInDays(CarbonImmutable::parse($next));

            $part = match (true) {
                $gap !== null && $gap <= $soon => 'within30',
                $gap !== null && $gap <= $late => 'within60',
                $used->diffInDays($asOf) >= $late => 'notBack',
                default => 'tooSoon',
            };
            $parts[$part]++;
        }

        return $parts;
    }

    /**
     * The copies issued from `$from` to `$to`, by Voucher and day, and how many of them were used by now.
     *
     * @return Collection<int, object{voucher_id: int, business_date: string, issued: int, used: int}>
     */
    private static function issued(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $day = "(member_vouchers.issued_at at time zone '".BusinessDay::TIMEZONE."')::date";

        return MemberVoucher::query()
            ->selectRaw("voucher_id, {$day}::text as business_date, count(*) as issued, count(*) filter (where status = ?) as used", [MemberVoucherStatus::Used->value])
            ->whereRaw("{$day} between ? and ?", [$from->toDateString(), $to->toDateString()])
            ->where('test', false)
            ->groupByRaw("voucher_id, {$day}")
            ->toBase()
            ->get()
            ->map(function (object $row): object {
                $row->voucher_id = (int) $row->voucher_id;
                $row->issued = (int) $row->issued;
                $row->used = (int) $row->used;

                return $row;
            });
    }

    /**
     * The copies issued and the share of them used by now: the use rate.
     *
     * @param  Collection<int, object>  $issued
     * @return array{issued: int, useRate: float|null}
     */
    private static function issuedTotals(Collection $issued): array
    {
        $count = (int) $issued->sum('issued');

        return ['issued' => $count, 'useRate' => $count === 0 ? null : $issued->sum('used') / $count];
    }

    /**
     * Each figure a point at a time across every Voucher (HITL 54), for the cards' spark lines and the figure pages.
     *
     * @param  Collection<int, object>  $uses
     * @param  Collection<int, object>  $issued
     * @return array<string, list<int|float|null>>
     */
    private static function overviewSeries(Collection $uses, Collection $issued, TrendPoints $trend, bool $previous): array
    {
        $points = $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): array => [
            ...self::issuedTotals(self::between($issued, $from, $to)),
            ...self::totals(self::between($uses, $from, $to)),
        ], $previous);

        return collect(['issued', 'useRate', 'used', 'discount', 'sales', 'roi'])
            ->mapWithKeys(fn (string $figure): array => [$figure => array_map(fn (?array $point): int|float|null => $point[$figure] ?? null, $points)])
            ->all();
    }

    /**
     * Each Voucher issued or used in the chosen dates, with its figures, the most used first.
     *
     * @param  Collection<int, object>  $uses
     * @param  Collection<int, object>  $issued
     * @param  array<int, string>|null  $groups
     * @param  array<string, list<array{0: string, 1: string}>>  $orders
     * @return list<array<string, mixed>>
     */
    private static function byVoucher(Collection $uses, Collection $issued, ?array $groups, array $orders, CarbonImmutable $asOf): array
    {
        $ids = $uses->pluck('voucher_id')->merge($issued->pluck('voucher_id'))->unique()->values();
        $usesOf = $uses->groupBy('voucher_id', preserveKeys: true);
        $issuedOf = $issued->groupBy('voucher_id');

        return Voucher::query()->whereIn('id', $ids->all())->get(['id', 'name', 'kind', 'status'])
            ->map(function (Voucher $voucher) use ($usesOf, $issuedOf, $groups, $orders, $asOf): array {
                $own = $usesOf->get($voucher->id, collect());
                $firsts = self::firsts($own);
                $repeat = self::repeat($own, $orders, $asOf);
                $judged = $repeat['within30'] + $repeat['within60'] + $repeat['notBack'];

                return [
                    'id' => $voucher->id,
                    'name' => $voucher->name,
                    'kind' => $voucher->kind->value,
                    'status' => $voucher->status->value,
                    ...self::totals($own),
                    ...self::issuedTotals($issuedOf->get($voucher->id, collect())),
                    'users' => $firsts->count(),
                    'who' => $groups === null ? null : self::groupCounts($own, $groups),
                    // Of its uses whose next order could be judged: back with no voucher within 30 and 60 days.
                    'judged' => $judged,
                    'back30' => $judged === 0 ? null : $repeat['within30'] / $judged,
                    'back60' => $judged === 0 ? null : ($repeat['within30'] + $repeat['within60']) / $judged,
                ];
            })
            ->sortBy([['used', 'desc'], ['issued', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * The uses by `$column`, in the chosen dates and the period before: each part's uses, discount and sales, the most
     * used now first. A part used only in the period before is kept, at nothing now. Each part also has the sales of its
     * uses that took a discount, which its Voucher ROI is counted on.
     *
     * @param  Collection<int, object>  $now
     * @param  Collection<int, object>|null  $before
     * @return list<array{key: string, now: array{used: int, discount: int, sales: int, discountedSales: int}, before: array{used: int, discount: int, sales: int, discountedSales: int}|null}>
     */
    private static function parts(Collection $now, ?Collection $before, string $column): array
    {
        $sum = fn (?Collection $uses): array => [
            'used' => $uses?->count() ?? 0,
            'discount' => (int) $uses?->sum('discount'),
            'sales' => (int) $uses?->sum('sales'),
            'discountedSales' => $uses === null ? 0 : self::discountedSales($uses),
        ];
        $nowBy = $now->groupBy(fn (object $use): string => (string) $use->{$column});
        $beforeBy = $before?->groupBy(fn (object $use): string => (string) $use->{$column});

        return $nowBy->keys()->merge($beforeBy?->keys() ?? [])->unique()
            ->map(fn (string $key): array => [
                'key' => $key,
                'now' => $sum($nowBy->get($key)),
                'before' => $beforeBy === null ? null : $sum($beforeBy->get($key)),
            ])
            ->sortBy([fn (array $a, array $b): int => $b['now']['used'] <=> $a['now']['used'], fn (array $a, array $b): int => strcmp($a['key'], $b['key'])])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, object>  $uses
     * @return list<array{key: string, used: int, discount: int}>
     */
    private static function breakdown(Collection $uses, string $column): array
    {
        return $uses->groupBy($column)
            ->map(fn (Collection $group, int|string $key): array => ['key' => (string) $key, 'used' => $group->count(), 'discount' => (int) $group->sum('discount')])
            ->sortBy([['used', 'desc'], ['key', 'asc']])
            ->values()
            ->all();
    }
}
