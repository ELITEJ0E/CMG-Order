<?php

namespace App\Customer\Vouchers;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Vouchers as All Vouchers' rows (CDP hi-fi v1.0 `vouchers.html`), with their copies issued and used, those held on an
 * order now and the discount completed orders took; and Compare vouchers (HITL 30, `shell.js` `comparePicker`): the
 * list of Vouchers to pick from and the picked ones' figures day by day, for a Voucher's page and for Voucher
 * Performance's measure pages.
 */
final class VoucherRows
{
    /**
     * Each Voucher with its counts (`row` reads them).
     *
     * @return Builder<Voucher>
     */
    public static function query(): Builder
    {
        // Test copies count in none of them (HITL 63), as `Voucher::copies` leaves them out.
        $copies = fn () => MemberVoucher::query()->select('id')->whereColumn('member_vouchers.voucher_id', 'vouchers.id')->where('member_vouchers.test', false);
        $reservations = fn () => Reservation::query()->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])->whereIn('member_voucher_id', $copies());

        return Voucher::query()->select('vouchers.*')
            ->withCount(['copies as issued_count', 'copies as used_count' => fn (Builder $copy) => $copy->where('status', MemberVoucherStatus::Used)])
            ->selectSub($reservations()->open()->selectRaw('count(*)'), 'held_count')
            ->selectSub($reservations()->where('status', ReservationStatus::Confirmed)->selectRaw('coalesce(sum(discount), 0)'), 'discount_given');
    }

    /**
     * A Voucher read through `query`, as All Vouchers' row, with its stage (VoucherStages) and who can use it, by name
     * (VoucherEligibility::names). A draft's terms are what it has so far (Voucher::termsSoFar), its name '' until it
     * has one, and it has not expired: it is not running. `termsFixed` says only its name and caps change now
     * (Voucher::termsFixed).
     *
     * @param  array{kind: string, names: list<string>}  $who
     * @return array<string, mixed>
     */
    public static function row(Voucher $voucher, VoucherStage $stage, array $who): array
    {
        return [
            'id' => $voucher->id,
            'name' => $voucher->name,
            'kind' => $voucher->kind->value,
            'distribution' => $voucher->distribution->value,
            'status' => $voucher->isEnded() ? VoucherStatus::Ended->value : $voucher->status->value,
            'stage' => $stage->toArray(),
            'terms' => $voucher->termsSoFar(),
            'validity' => ['mode' => $voucher->validity->value, 'days' => $voucher->validity_days],
            'caps' => ['total' => $voucher->cap_total, 'perMember' => $voucher->cap_per_member, 'perOutletDaily' => $voucher->daily_cap_per_outlet],
            'who' => $who,
            'ended' => $voucher->isEnded(),
            'expired' => ! $voucher->isDraft() && $voucher->terms()->expiredAt(now()),
            'issuedAt' => $voucher->first_issued_at?->toIso8601String(),
            'termsFixed' => $voucher->termsFixed(),
            'endedAt' => $voucher->ended_at?->toIso8601String(),
            'counts' => [
                'issued' => (int) $voucher->getAttribute('issued_count'),
                'used' => (int) $voucher->getAttribute('used_count'),
                'held' => (int) $voucher->getAttribute('held_count'),
                'discount' => (int) $voucher->getAttribute('discount_given'),
            ],
        ];
    }

    /**
     * All Vouchers' figures in the chosen dates (prototype v1.1 `vouchers.html`, `period:'live'`; `VM.listCols`), by
     * Voucher ID: Voucher Performance's for each Voucher issued or used in them (zeros for one that was neither), the
     * points Members spent claiming it in them (from the ledger, as Points-to-voucher counts them), and its Outstanding:
     * copies issued, not used and still valid on the as-of day, whatever the dates (v1.1 `FIG.outstanding`), none once
     * it has ended. A Direct to Wallet Voucher has neither a Use Rate nor an Outstanding (ADR-049): every eligible
     * Member has it, and its copies are made only as orders use it.
     *
     * @param  iterable<Voucher>  $vouchers
     * @return array<int, array<string, int|float|null>>
     */
    public static function figures(iterable $vouchers, Period $period, VoucherPerformance $performance): array
    {
        $performed = $performance->vouchers($period);
        $from = CarbonImmutable::parse($period->start()->toDateString(), BusinessDay::TIMEZONE)->utc();
        $to = CarbonImmutable::parse($period->end->toDateString(), BusinessDay::TIMEZONE)->addDay()->utc();
        $spent = PointEntry::query()
            ->join('member_vouchers', 'member_vouchers.id', '=', 'point_entries.member_voucher_id')
            ->where('point_entries.kind', PointKind::Redeem)
            ->where('member_vouchers.test', false)
            ->where('point_entries.recorded_at', '>=', $from)->where('point_entries.recorded_at', '<', $to)
            ->groupBy('member_vouchers.voucher_id')
            ->selectRaw('member_vouchers.voucher_id, -sum(point_entries.points) as spent')
            ->toBase()
            ->pluck('spent', 'voucher_id');
        $outstanding = MemberVoucher::query()
            ->where('test', false)
            ->where('status', MemberVoucherStatus::Unused)
            ->where(fn (Builder $copy) => $copy->whereNull('expires_on')->orWhereDate('expires_on', '>=', BusinessDay::today()))
            ->groupBy('voucher_id')
            ->selectRaw('voucher_id, count(*) as held')
            ->toBase()
            ->pluck('held', 'voucher_id');
        $figures = [];

        foreach ($vouchers as $voucher) {
            $own = $performed[$voucher->id] ?? null;
            $direct = $voucher->isDirect();

            $figures[$voucher->id] = [
                'issued' => (int) ($own['issued'] ?? 0),
                'used' => (int) ($own['used'] ?? 0),
                'useRate' => $direct ? null : $own['useRate'] ?? null,
                'discount' => (int) ($own['discount'] ?? 0),
                'sales' => (int) ($own['sales'] ?? 0),
                'roi' => $own['roi'] ?? null,
                'users' => (int) ($own['users'] ?? 0),
                'new' => $own['who']['new'] ?? null,
                'wonBack' => $own['who']['wonBack'] ?? null,
                'regular' => $own['who']['regular'] ?? null,
                'back30' => $own['back30'] ?? null,
                'back60' => $own['back60'] ?? null,
                'pointsSpent' => (int) ($spent[$voucher->id] ?? 0),
                'outstanding' => match (true) {
                    $direct => null,
                    $voucher->isEnded() => 0,
                    default => (int) ($outstanding[$voucher->id] ?? 0),
                },
            ];
        }

        return $figures;
    }

    /**
     * Compare vouchers' list: the Tenant's Vouchers, but `$except` (the page's own) and the drafts, which have no
     * figures, the most used first.
     *
     * @return list<array<string, mixed>>
     */
    public static function compareWith(VoucherStages $stages, ?Voucher $except = null): array
    {
        $vouchers = self::query()
            ->where('status', '<>', VoucherStatus::Draft)
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except?->id))
            ->orderByDesc('used_count')->orderBy('name')->orderBy('id')
            ->get();
        $stageOf = $stages->of($vouchers);
        $who = app(VoucherEligibility::class)->names($vouchers);

        return $vouchers->map(fn (Voucher $voucher): array => self::row($voucher, $stageOf[$voucher->id], $who[$voucher->id]))->values()->all();
    }

    /**
     * The picked Vouchers (`$ids`, the URL's `compare`: IDs, comma separated) with their figures day by day over the
     * period, in the order picked, at most four. An ID that is not one of the Tenant's Vouchers, or is `$except`, is
     * dropped.
     *
     * @return list<array{id: int, name: string, series: array<string, list<int|float|null>>}>
     */
    public static function compared(?string $ids, ?Voucher $except, Period $period, VoucherPerformance $performance): array
    {
        $picked = collect(explode(',', (string) $ids))
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === $except?->id)
            ->unique()
            ->take(VoucherPerformance::COMPARED_AT_MOST)
            ->values();
        $vouchers = Voucher::query()->whereKey($picked)->get()->keyBy('id');

        return $picked
            ->map(fn (int $id): ?Voucher => $vouchers->get($id))
            ->filter()
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'series' => $performance->trend($voucher, $period)])
            ->values()
            ->all();
    }
}
