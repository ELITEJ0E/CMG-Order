<?php

namespace App\Customer\Referrals;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Members\Member;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Referral Performance (CDP hi-fi v1.0 `referrals.html`; D5): the funnel from invite to rewarded first order, the
 * referral vouchers used and what referred Members spent, in the chosen dates and the period before, with the best
 * referrers. Live from the customer database, as nothing of referrals reaches the warehouse.
 *
 * - Invites Sent: the invites the app counted, by the day they were sent;
 * - Signed Up: friends who joined with a code, by the day they joined; a blocked one too, as they did sign up;
 * - Successful Referrals: referrals rewarded, by their first order's day; one taken back no longer counts;
 * - Referral Vouchers Used: the copies a referral gave, used, by the business day of their use;
 * - Sales from Referred Members: what friends not blocked spent after joining, after refunds, voided orders left out.
 */
final class ReferralPerformance
{
    public const array FIGURES = ['invites', 'signedUp', 'successful', 'vouchersUsed', 'sales'];

    /** A figure page's slug, the prototype's file name, and the figure it reads (D5's measure pages). */
    public const array MEASURES = [
        'invites-sent' => 'invites',
        'signed-up' => 'signedUp',
        'successful-referrals' => 'successful',
        'referral-vouchers-used' => 'vouchersUsed',
        'referred-sales' => 'sales',
    ];

    /**
     * Each figure's breakdown, the prototype's: invites and sign-ups by the referrer's tier, successful referrals by
     * their first order's outlet, referral Vouchers used by their order's channel, referred sales by channel and outlet.
     */
    public const array PARTS = [
        'invites' => ['tier'],
        'signedUp' => ['tier'],
        'successful' => ['outlet'],
        'vouchersUsed' => ['channel'],
        'sales' => ['channel', 'outlet'],
    ];

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * @return array{
     *     now: array<string, int>,
     *     before: array<string, int>|null,
     *     series: array<string, list<int>>,
     *     top: list<array{memberId: string, code: string, name: string|null, successful: int, sales: int}>
     * }
     */
    public function overview(Period $period): array
    {
        $previous = $period->previous();
        $rows = $this->rows(...$period->span());
        $now = array_map(fn (Collection $rows): Collection => $rows->filter(fn (object $row): bool => $period->holds($row->day))->values(), $rows);

        return [
            'now' => self::totals($now),
            'before' => $previous === null ? null : self::totals(array_map(fn (Collection $rows): Collection => $rows->filter(fn (object $row): bool => $period->previousHolds($row->day))->values(), $rows)),
            'series' => collect(self::FIGURES)->mapWithKeys(fn (string $figure): array => [
                $figure => $period->trend()->map(fn (CarbonImmutable $a, CarbonImmutable $b): int => self::sum($now[$figure]->filter(
                    fn (object $row): bool => $row->day >= $a->toDateString() && $row->day <= $b->toDateString(),
                ), $figure)),
            ])->all(),
            'top' => $this->top($now['successful'], $now['sales']),
        ];
    }

    /**
     * A figure's page (`invites-sent.html`, `signed-up.html`, `successful-referrals.html`, `referral-vouchers-used.html`,
     * `referred-sales.html`): every figure day by day in the chosen dates and the period before, point by point, with
     * the two each page may be set beside (`issued`, the referral Voucher copies given; `discount`, what the used ones
     * took off), and the figure's breakdown. A referrer's tier is the one they are on now: the log keeps none per invite.
     *
     * @return array{
     *     series: array<string, list<int>>,
     *     previous: array<string, list<int>>|null,
     *     now: array<string, int>,
     *     before: array<string, int>|null,
     *     breakdown: array<string, list<array{key: string, now: int, before: int|null}>>,
     *     tiers: list<array{code: string, name: string}>
     * }
     */
    public function measure(Period $period, string $figure): array
    {
        $previous = $period->previous();
        $rows = $this->rows(...$period->span());
        $now = array_map(fn (Collection $rows): Collection => $rows->filter(fn (object $row): bool => $period->holds($row->day))->values(), $rows);
        $before = $previous === null ? null : array_map(fn (Collection $rows): Collection => $rows->filter(fn (object $row): bool => $period->previousHolds($row->day))->values(), $rows);
        $figures = [...self::FIGURES, 'issued', 'discount'];
        $source = fn (string $figure): string => $figure === 'discount' ? 'vouchersUsed' : $figure;
        $value = fn (Collection $rows, string $figure): int => in_array($figure, ['sales', 'discount'], true) ? (int) $rows->sum('amount') : $rows->count();
        $totals = fn (array $set): array => collect($figures)->mapWithKeys(fn (string $figure): array => [$figure => $value($set[$source($figure)], $figure)])->all();
        $series = fn (array $set, bool $before): array => collect($figures)->mapWithKeys(fn (string $figure): array => [
            $figure => $period->trend()->map(fn (CarbonImmutable $a, CarbonImmutable $b): int => $value($set[$source($figure)]->filter(
                fn (object $row): bool => $row->day >= $a->toDateString() && $row->day <= $b->toDateString(),
            ), $figure), $before),
        ])->all();

        $programme = ProgrammeVersion::current();
        $referrers = $rows[$figure]->pluck('referrer_id')->filter()->unique()->values()->all();
        $tierOf = in_array('tier', self::PARTS[$figure], true) && $referrers !== []
            ? MemberPoints::query()->whereIn('member_id', $referrers)->pluck('tier', 'member_id')
            : collect();
        $tiers = array_map(fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name], $programme->tierList());
        $rank = array_flip(array_column($tiers, 'code'));

        $breakdown = [];

        foreach (self::PARTS[$figure] as $part) {
            $keyOf = fn (object $row): string => (string) match ($part) {
                'tier' => $tierOf[$row->referrer_id] ?? '',
                'outlet' => $row->outlet_id ?? '',
                'channel' => $row->channel ?? '',
            };
            $nowBy = $now[$figure]->groupBy($keyOf)->map(fn (Collection $rows): int => $value($rows, $figure));
            $beforeBy = $before === null ? null : $before[$figure]->groupBy($keyOf)->map(fn (Collection $rows): int => $value($rows, $figure));
            // Tiers are a fixed set: every tier of the programme's, at nought when no referrer in it counts.
            $keys = collect($part === 'tier' ? array_keys($rank) : [])->map(fn (string|int $code): string => (string) $code)
                ->merge($nowBy->keys())->merge($beforeBy?->keys() ?? [])->map(fn (string|int $key): string => (string) $key)->unique();
            $list = $keys->map(fn (string $key): array => ['key' => $key, 'now' => (int) ($nowBy[$key] ?? 0), 'before' => $beforeBy === null ? null : (int) ($beforeBy[$key] ?? 0)]);

            // Tiers keep the programme's order, no tier yet last; the rest the largest first.
            $breakdown[$part] = $part === 'tier'
                ? $list->sortBy(fn (array $row): int => $row['key'] === '' ? PHP_INT_MAX : ($rank[$row['key']] ?? PHP_INT_MAX - 1))->values()->all()
                : $list->sortByDesc('now')->values()->all();
        }

        return [
            'series' => $series($now, false),
            'previous' => $before === null ? null : $series($before, true),
            'now' => $totals($now),
            'before' => $before === null ? null : $totals($before),
            'breakdown' => $breakdown,
            'tiers' => $tiers,
        ];
    }

    /**
     * Each figure's rows from the first day to the last, each with its business day (`day`).
     *
     * @return array<string, Collection<int, object>>
     */
    private function rows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $db = CustomerDatabase::connection();
        $tenantId = $this->tenant->id();
        $between = [$from->toDateString(), $to->toDateString()];
        $zone = BusinessDay::TIMEZONE;
        // The Voucher copies referrals gave, to either side.
        $copies = Referral::query()->toBase()->select('referrer_member_voucher_id')->whereNotNull('referrer_member_voucher_id')
            ->union(Referral::query()->toBase()->select('member_member_voucher_id')->whereNotNull('member_member_voucher_id'));

        return [
            'invites' => ReferralInvite::query()->whereBetween('sent_on', $between)->toBase()->selectRaw('sent_on::text as day, member_id as referrer_id')->get(),
            'signedUp' => Referral::query()->whereBetween('joined_on', $between)->toBase()->selectRaw('joined_on::text as day, referrer_id')->get(),
            'successful' => Referral::query()->where('referrals.status', ReferralStatus::Rewarded)->whereBetween('referrals.qualified_on', $between)
                ->leftJoin('pos_orders as o', fn ($join) => $join->on('o.tenant_id', '=', 'referrals.tenant_id')->on('o.pos_order_id', '=', 'referrals.pos_order_id'))
                ->toBase()->selectRaw('referrals.qualified_on::text as day, referrals.referrer_id, referrals.member_id, o.outlet_id')->get(),
            'vouchersUsed' => $db->table('member_vouchers as mv')
                ->where('mv.tenant_id', $tenantId)
                ->where('mv.status', MemberVoucherStatus::Used->value)
                ->whereIn('mv.id', $copies)
                ->whereRaw('(mv.used_at at time zone ?)::date between ? and ?', [$zone, ...$between])
                ->leftJoin('reservations as r', 'r.id', '=', 'mv.reservation_id')
                ->leftJoin('pos_orders as o', fn ($join) => $join->on('o.tenant_id', '=', 'r.tenant_id')->on('o.pos_order_id', '=', 'r.pos_order_id'))
                ->selectRaw('(mv.used_at at time zone ?)::date::text as day, o.channel, o.outlet_id, coalesce(r.discount, 0) as amount', [$zone])
                ->get(),
            'sales' => $db->table('pos_orders as o')
                ->where('o.tenant_id', $tenantId)
                ->join('referrals as r', fn ($join) => $join->on('r.tenant_id', '=', 'o.tenant_id')->on('r.member_id', '=', 'o.member_id'))
                ->where('r.status', '!=', ReferralStatus::Blocked->value)
                ->whereNull('o.voided_at')
                ->whereColumn('o.business_date', '>=', 'r.joined_on')
                ->whereBetween('o.business_date', $between)
                ->selectRaw('o.business_date::text as day, o.member_id, o.channel, o.outlet_id, greatest(o.collected - o.refunded, 0) as amount')
                ->get(),
            // The referral Vouchers given (D5's measure pages): each copy by the business day it was issued.
            'issued' => $db->table('member_vouchers as mv')
                ->where('mv.tenant_id', $tenantId)
                ->whereIn('mv.id', $copies)
                ->whereRaw('(mv.issued_at at time zone ?)::date between ? and ?', [$zone, ...$between])
                ->selectRaw('(mv.issued_at at time zone ?)::date::text as day', [$zone])
                ->get(),
        ];
    }

    /**
     * @param  array<string, Collection<int, object>>  $rows
     * @return array<string, int>
     */
    private static function totals(array $rows): array
    {
        return collect(self::FIGURES)->mapWithKeys(fn (string $figure): array => [$figure => self::sum($rows[$figure], $figure)])->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private static function sum(Collection $rows, string $figure): int
    {
        return $figure === 'sales' ? (int) $rows->sum('amount') : $rows->count();
    }

    /**
     * The five referrers with the most successful referrals in the chosen dates, with what those friends spent in them;
     * ties to the higher sales.
     *
     * @param  Collection<int, object>  $successful
     * @param  Collection<int, object>  $sales
     * @return list<array{memberId: string, code: string, name: string|null, successful: int, sales: int}>
     */
    private function top(Collection $successful, Collection $sales): array
    {
        $spent = $sales->groupBy('member_id')->map(fn (Collection $orders): int => (int) $orders->sum('amount'));
        $ranked = $successful->groupBy('referrer_id')
            ->map(fn (Collection $friends, string $referrer): array => [
                'memberId' => $referrer,
                'successful' => $friends->count(),
                'sales' => (int) $friends->sum(fn (object $friend): int => $spent[$friend->member_id] ?? 0),
            ])
            ->sort(fn (array $a, array $b): int => [$b['successful'], $b['sales']] <=> [$a['successful'], $a['sales']])
            ->take(5)
            ->values();
        $members = Member::withTrashed()->whereKey($ranked->pluck('memberId')->all())->get()->keyBy('id');

        return $ranked->map(fn (array $row): array => [
            ...$row,
            'code' => $members->get($row['memberId'])?->code ?? '',
            'name' => $members->get($row['memberId'])?->name,
        ])->all();
    }
}
