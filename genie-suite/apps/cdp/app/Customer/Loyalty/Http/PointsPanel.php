<?php

namespace App\Customer\Loyalty\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\MemberStanding;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Orders\PosOrder;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use Illuminate\Database\Query\Builder;

/**
 * The Points tab on a Member's profile (prototype v1.1 `member.html`): how their balance was arrived at (slice 15, D15),
 * each staff adjustment on its own line; what they used their points and Vouchers on; and their Points Ledger, newest
 * first.
 */
final class PointsPanel
{
    /** The panel lists this many of the latest entries, and of the latest uses, with the total. */
    private const ENTRIES_SHOWN = 50;

    /**
     * @return array<string, mixed>
     */
    public static function for(string $memberId): array
    {
        $standing = MemberStanding::of($memberId);
        $programme = ProgrammeVersion::current();
        $entries = PointEntry::query()->where('member_id', $memberId)->with(['user', 'reservation', 'offerIssue:id,source_name'])->latest('id')->limit(self::ENTRIES_SHOWN)->get();

        return [
            'enabled' => $standing->enabled,
            'balance' => $standing->balance,
            'held' => $standing->held,
            'available' => $standing->available(),
            'tier' => $standing->tier === null ? null : ['code' => $standing->tier->code, 'name' => $standing->tier->name],
            // Points per RM1 at their tier now, in millionths: the base rate times the tier's multiplier.
            'earnRate' => $standing->tier === null ? null : ProgrammeVersion::current()->earnRate($standing->tier),
            'tierReviewOn' => $standing->tierReviewOn?->toDateString(),
            // Change Tier (HITL 62): the programme's tiers, lowest first, and the one the Member's qualifying points reach now.
            'tiers' => $standing->enabled ? array_map(fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name], ProgrammeVersion::current()->tierList()) : [],
            'tierByPoints' => $standing->tierByPoints?->code,
            'nextTier' => $standing->nextTier === null ? null : ['name' => $standing->nextTier->name, 'pointsToGo' => $standing->pointsToNextTier],
            'expiring' => $standing->expiring,
            'reconciliation' => self::reconciliation($memberId),
            'adjustments' => self::adjustments($memberId),
            'expiryMonths' => $programme->expiry_months,
            // Adjust Points' reasons, as the request accepts them.
            'adjustReasons' => AdjustPointsRequest::REASONS,
            // Where they can spend the points they hold as cash off a bill (v1.1's "and can spend them as cash in ..."):
            // none when the programme does not let them, or they hold too few.
            'spendAsCashIn' => $standing->enabled && $programme->points_to_cash && $standing->balance >= $programme->minimum_units * $programme->redemption_points
                ? array_values($programme->spend_channels) : [],
            'uses' => self::uses($memberId),
            'entries' => [
                'total' => $entries->count() < self::ENTRIES_SHOWN ? $entries->count() : PointEntry::query()->where('member_id', $memberId)->count(),
                'latest' => $entries->map(fn (PointEntry $entry): array => [
                    'id' => $entry->id,
                    'kind' => $entry->kind->value,
                    'points' => $entry->points,
                    'balanceAfter' => $entry->balance_after,
                    'posOrderId' => $entry->pos_order_id,
                    'note' => $entry->note,
                    'by' => $entry->user?->name,
                    // The Campaign or Automation whose points offer gave them (slice 13g, D23).
                    'offer' => $entry->offerIssue?->source_name,
                    'late' => $entry->reservation?->confirmed_late ?? false,
                    'recordedAt' => $entry->recorded_at->toIso8601String(),
                ])->all(),
            ],
        ];
    }

    /**
     * Every entry of the Points Ledger, added up by what it was: the lines add up to the balance, as the entries do.
     * Points spent on an order come back when it is refunded or voided (`given_back`); points earned on it are taken
     * back (`order_change`).
     *
     * @return array{earned: int, earnedOrders: int, bonuses: int, referrals: int, adjusted: int, opening: int, spentOnRewards: int, spentOnOrders: int, givenBack: int, takenBack: int, expired: int, balance: int}
     */
    private static function reconciliation(string $memberId): array
    {
        $sums = PointEntry::query()
            ->where('member_id', $memberId)
            ->selectRaw('kind, member_voucher_id is not null as reward, sum(points) as points')
            ->groupByRaw('kind, member_voucher_id is not null')
            ->toBase()
            ->get();
        $sum = fn (PointKind $kind, ?bool $reward = null): int => (int) $sums
            ->filter(fn (object $row): bool => $row->kind === $kind->value && ($reward === null || (bool) $row->reward === $reward))
            ->sum('points');

        return [
            'earned' => $sum(PointKind::Earn),
            // v1.1's "Earned on N Orders".
            'earnedOrders' => PointEntry::query()->where('member_id', $memberId)->where('kind', PointKind::Earn)->distinct()->count('pos_order_id'),
            'bonuses' => $sum(PointKind::Profile),
            // A referral's points (D5), less any a void or refund took back.
            'referrals' => $sum(PointKind::Referral),
            'adjusted' => $sum(PointKind::Adjust),
            'opening' => $sum(PointKind::Opening),
            'spentOnRewards' => $sum(PointKind::Redeem, reward: true),
            'spentOnOrders' => $sum(PointKind::Redeem, reward: false),
            'givenBack' => $sum(PointKind::GivenBack),
            'takenBack' => $sum(PointKind::OrderChange),
            'expired' => $sum(PointKind::Expire),
            'balance' => (int) $sums->sum('points'),
        ];
    }

    /**
     * Each staff adjustment, oldest first, for its own line in the Points Ledger (v1.1 "Adjusted by <by>: <reason>").
     *
     * @return list<array{id: int, points: int, by: string|null, note: string|null, recordedAt: string}>
     */
    private static function adjustments(string $memberId): array
    {
        return PointEntry::query()
            ->where('member_id', $memberId)
            ->where('kind', PointKind::Adjust)
            ->with('user')
            ->oldest('recorded_at')->oldest('id')
            ->get()
            ->map(fn (PointEntry $entry): array => [
                'id' => $entry->id,
                'points' => $entry->points,
                'by' => $entry->user?->name,
                'note' => $entry->note,
                'recordedAt' => $entry->recorded_at->toIso8601String(),
            ])->values()->all();
    }

    /**
     * What the Member used their points and Vouchers on, newest first (v1.1 "Points and Vouchers Used"): points taken
     * off a bill as cash (`cash`, with the money off), points exchanged for a Reward in the app (`reward`, ExchangeReward),
     * and a Voucher given to them and used on an order (`voucher`, no points). Where is the order's channel; an exchange
     * is made in the app.
     *
     * @return array{total: int, latest: list<array{id: string, kind: string, what: string|null, cashOff: int|null, date: string, channel: string|null, points: int}>}
     */
    private static function uses(string $memberId): array
    {
        $spends = PointEntry::query()->where('member_id', $memberId)->where('kind', PointKind::Redeem);
        // A copy bought with points is listed once, as its exchange.
        $vouchers = MemberVoucher::query()
            ->where('member_id', $memberId)
            ->where('status', MemberVoucherStatus::Used)
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('point_entries')->whereColumn('point_entries.member_voucher_id', 'member_vouchers.id'));

        $entries = (clone $spends)
            ->with(['reservation', 'memberVoucher.voucher:id,name', 'memberVoucher.offerIssue:id,source_name'])
            ->latest('recorded_at')->latest('id')
            ->limit(self::ENTRIES_SHOWN)
            ->get();
        $copies = (clone $vouchers)->with(['voucher:id,name'])->latest('used_at')->limit(self::ENTRIES_SHOWN)->get();
        $orderOfCopy = Reservation::query()->whereKey($copies->pluck('reservation_id')->filter()->all())->pluck('pos_order_id', 'id');
        $channels = PosOrder::query()
            ->whereIn('pos_order_id', $entries->pluck('pos_order_id')->filter()->merge($orderOfCopy->values())->unique()->values()->all())
            ->pluck('channel', 'pos_order_id');

        $rows = $entries->map(fn (PointEntry $entry): array => $entry->member_voucher_id === null ? [
            'id' => "points-{$entry->id}",
            'kind' => 'cash',
            'what' => null,
            'cashOff' => $entry->reservation?->discount,
            'date' => BusinessDay::on($entry->recorded_at)->toDateString(),
            'channel' => $entry->pos_order_id === null ? null : $channels->get($entry->pos_order_id),
            'points' => -$entry->points,
            'at' => $entry->recorded_at->getTimestamp(),
        ] : [
            'id' => "points-{$entry->id}",
            'kind' => 'reward',
            'what' => $entry->memberVoucher?->offerIssue?->source_name ?? $entry->memberVoucher?->voucher->name,
            'cashOff' => null,
            'date' => BusinessDay::on($entry->recorded_at)->toDateString(),
            'channel' => 'app',
            'points' => -$entry->points,
            'at' => $entry->recorded_at->getTimestamp(),
        ])->concat($copies->map(function (MemberVoucher $copy) use ($orderOfCopy, $channels): array {
            $order = $copy->reservation_id === null ? null : $orderOfCopy->get($copy->reservation_id);
            $usedAt = $copy->used_at ?? $copy->issued_at;

            return [
                'id' => "voucher-{$copy->id}",
                'kind' => 'voucher',
                'what' => $copy->voucher->name,
                'cashOff' => null,
                'date' => BusinessDay::on($usedAt)->toDateString(),
                'channel' => $order === null ? null : $channels->get($order),
                'points' => 0,
                'at' => $usedAt->getTimestamp(),
            ];
        }))->sortByDesc('at')->take(self::ENTRIES_SHOWN);

        $total = $entries->count() < self::ENTRIES_SHOWN && $copies->count() < self::ENTRIES_SHOWN
            ? $entries->count() + $copies->count()
            : $spends->count() + $vouchers->count();

        return [
            'total' => $total,
            'latest' => $rows->map(fn (array $row): array => array_diff_key($row, ['at' => true]))->values()->all(),
        ];
    }
}
