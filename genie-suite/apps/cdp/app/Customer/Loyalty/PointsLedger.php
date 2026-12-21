<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use App\Customer\Offers\OfferIssue;
use App\Customer\Orders\PosOrder;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Customer\Vouchers\BonusPoints;
use App\Customer\Vouchers\VoucherSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The Points Ledger: the one writer of point entries, lots and balances. Every change locks the Member's
 * MemberPoints row first and runs inside the caller's Customer API transaction, so a Member's entries form one
 * sequence whose `balance_after` is always the running sum.
 *
 * - A credit first pays back a negative balance (D7); only what is left over becomes a lot.
 * - A debit takes from the lots that expire first, the order's own lot first for a reversal (R8). When the lots
 *   run out, the balance goes negative: only a reversal or a late confirmation can do that.
 * - Every debit and expiry records what it took from each lot, and a give-back what it returned (slice 06b, D7).
 */
final class PointsLedger
{
    public function __construct(private readonly MemberTiers $tiers) {}

    /**
     * Points for an amount at a rate: rounded down per order (D1).
     *
     * @param  int  $amount  in sen
     * @param  int  $earnRate  points per RM1 in millionths
     */
    public static function points(int $amount, int $earnRate): int
    {
        return intdiv($amount * $earnRate, 100 * 1_000_000);
    }

    /**
     * Brings each Member's points for the order in line with what it should have earned as it now stands (P2):
     * its Member earns on what was collected less what was refunded (and less what cash vouchers paid, unless the
     * Tenant lets those earn), at the rate of their first earning on it, with the bonus of the bonus points Vouchers
     * used on it (HITL 27), and anyone else, or a voided order, earns nothing (R7). A deleted Member never starts earning on an order (R15), but
     * what they earned before the deletion follows its order's changes. The order keeps the tier its Member first
     * earned at on it (slice 12d), null when its Member never earned on it. The order is locked and saved by the caller.
     */
    public function settleOrder(PosOrder $order): void
    {
        $earned = PointEntry::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->whereIn('kind', [PointKind::Earn, PointKind::OrderChange])
            ->groupBy('member_id')
            ->selectRaw('member_id, sum(points) as points, max(earn_rate) as earn_rate')
            ->get()
            ->keyBy('member_id');

        $earner = $order->voided_at === null ? $order->member_id : null;
        // What cash vouchers paid earns only when the Tenant says so (ADR-041).
        $cashVouchersEarn = app(VoucherSettings::class)->pointsOnCashVouchers();
        $tier = $order->member_id !== null && $earned->has($order->member_id) ? $order->tier : null;
        // Locked in one order, so two orders that move points between the same Members cannot deadlock.
        $memberIds = $earned->keys()->push($earner)->filter()->unique()->sort()->values();

        foreach ($memberIds as $memberId) {
            $account = MemberPoints::lockFor($memberId);
            $sofar = (int) ($earned[$memberId]->points ?? 0);
            $rate = isset($earned[$memberId]->earn_rate) ? (int) $earned[$memberId]->earn_rate : null;
            $programme = ProgrammeVersion::inForceAt($order->completed_at);
            $first = false;

            if ($memberId === $earner && $rate === null) {
                // An order completed while loyalty was off never earns (P1), nor one in a channel the programme did
                // not earn in then, or with earning on spend off (HITL 37), nor one reported after its Member was
                // deleted (R15).
                if (! $programme->enabled || ! $programme->earnsIn(LoyaltyChannel::ofOrder($order->channel)) || Member::onlyTrashed()->whereKey($memberId)->exists()) {
                    continue;
                }

                $earningTier = $this->tiers->tierOf($account, $programme, $order->pos_order_id);
                $rate = $programme->earnRate($earningTier);
                $tier = $earningTier->code;
                $first = true;
            }

            // With the flat bonus of the bonus points Vouchers it used (HITL 27), in the same figure.
            $should = $memberId === $earner
                ? self::points($earnable = $order->earnable($cashVouchersEarn), (int) $rate) + BonusPoints::extra($order, $memberId, $programme, $earnable)
                : 0;
            $difference = $should - $sofar;

            if ($difference > 0) {
                $this->credit(
                    $account,
                    $first ? PointKind::Earn : PointKind::OrderChange,
                    $difference,
                    ['pos_order_id' => $order->pos_order_id, 'earn_rate' => $first ? $rate : null],
                    $programme->expiresOn($order->business_date),
                );
            } elseif ($difference < 0) {
                $this->debit($account, PointKind::OrderChange, -$difference, ['pos_order_id' => $order->pos_order_id], $order->pos_order_id);
            }
        }

        $order->tier = $tier;
        $programme = ProgrammeVersion::current();

        if ($earner !== null && $programme->enabled) {
            $this->tiers->moveUp(MemberPoints::lockFor($earner), $programme);
        }
    }

    /**
     * What the ledger holds for the order, written on it for All Transactions (slice 12d, D12): the points it earned
     * less what its changes took back, the points spent on it less what was given back, and when its earned points
     * expire. Called after the order is settled; the caller saves it.
     */
    public function tally(PosOrder $order): void
    {
        $totals = PointEntry::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->selectRaw('coalesce(sum(points) filter (where kind in (?, ?)), 0) as earned', [PointKind::Earn->value, PointKind::OrderChange->value])
            ->selectRaw('-coalesce(sum(points) filter (where kind in (?, ?)), 0) as spent', [PointKind::Redeem->value, PointKind::GivenBack->value])
            ->first();
        $earned = (int) $totals?->getAttribute('earned');

        $order->forceFill([
            'points_earned' => $earned,
            'points_spent' => (int) $totals?->getAttribute('spent'),
            'points_expire_on' => $earned > 0 ? PointLot::query()->where('pos_order_id', $order->pos_order_id)->min('expires_on') : null,
        ]);
    }

    /**
     * Brings the points spent on the order through its points reservations in line with the order as it now stands
     * (slice 06b, D4): a void gives back all of them, and refunds the share of them that the order's refunds are of
     * what it collected, rounded down. One `given_back` entry posts the difference for each reservation, so a newer
     * completion that un-voids the order takes them again. The order is locked by the caller.
     */
    public function settleSpends(PosOrder $order): void
    {
        $reservations = Reservation::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->where('kind', ReservationKind::Points)
            ->where('status', ReservationStatus::Confirmed)
            ->orderBy('member_id')
            ->get();

        foreach ($reservations as $reservation) {
            $account = MemberPoints::lockFor($reservation->member_id);
            $spent = (int) $reservation->points;
            $should = match (true) {
                $order->voided_at !== null => $spent,
                $order->collected > 0 => intdiv($spent * $order->refunded, $order->collected),
                default => 0,
            };
            $sofar = (int) PointEntry::query()->where('reservation_id', $reservation->id)->where('kind', PointKind::GivenBack)->sum('points');
            $attributes = ['pos_order_id' => $order->pos_order_id, 'reservation_id' => $reservation->id];

            if ($should > $sofar) {
                $this->giveBack($account, $reservation, $should - $sofar, $attributes);
            } elseif ($should < $sofar) {
                $this->debit($account, PointKind::GivenBack, $sofar - $should, $attributes);
            }
        }
    }

    /**
     * Gives a profile offer's points (slice 13g, D12), which expire as earned points do (D13). The caller has locked
     * the account and checked the Member can earn them.
     */
    public function profile(MemberPoints $account, OfferIssue $issue): PointEntry
    {
        return $this->credit($account, PointKind::Profile, (int) $issue->points, ['offer_issue_id' => $issue->id], ProgrammeVersion::current()->expiresOn(BusinessDay::today()));
    }

    /**
     * Brings in the Member's balance from the system the Tenant used before (HITL 60): one `opening` entry and one
     * lot, expiring on the day given or by the programme's expiry from today. Once per Member, ever: the database
     * refuses a second opening entry. The caller has locked the account.
     */
    public function open(MemberPoints $account, int $points, int $memberImportId, int $userId, ?CarbonImmutable $expiresOn): PointEntry
    {
        return $this->credit(
            $account,
            PointKind::Opening,
            $points,
            ['member_import_id' => $memberImportId, 'user_id' => $userId],
            $expiresOn ?? ProgrammeVersion::current()->expiresOn(BusinessDay::today()),
        );
    }

    /**
     * Gives a referral's points (D5) to one side of it, which expire as earned points do. The caller has locked the
     * account.
     */
    public function referral(MemberPoints $account, int $points, int $referralId): PointEntry
    {
        return $this->credit($account, PointKind::Referral, $points, ['referral_id' => $referralId], ProgrammeVersion::current()->expiresOn(BusinessDay::today()));
    }

    /**
     * Takes a referral's points back (D5) when its qualifying order is voided or refunded below the minimum: from the
     * lots they are in, the balance going below zero if they were spent (D7). The caller has locked the account.
     */
    public function takeBackReferral(MemberPoints $account, int $points, int $referralId): PointEntry
    {
        return $this->debit($account, PointKind::Referral, $points, ['referral_id' => $referralId]);
    }

    /**
     * Spends a confirmed points reservation. A late confirmation is recorded even when the balance no longer
     * covers it (P3).
     */
    public function redeem(MemberPoints $account, Reservation $reservation): void
    {
        if ($reservation->kind !== ReservationKind::Points || $reservation->points === null) {
            return;
        }

        $this->debit($account, PointKind::Redeem, $reservation->points, ['pos_order_id' => $reservation->pos_order_id, 'reservation_id' => $reservation->id]);
    }

    /**
     * Spends points on a Reward (slice 13d, D4): a `redeem` entry linked to the copy of the Voucher it bought, which
     * every count of points spent then counts. The caller has checked the Member can spend them.
     */
    public function exchange(MemberPoints $account, int $points, string $memberVoucherId): PointEntry
    {
        return $this->debit($account, PointKind::Redeem, $points, ['member_voucher_id' => $memberVoucherId]);
    }

    /**
     * Staff add or take points, with a note. They can take no more than the Member could spend.
     *
     * @throws ValidationException when taking more than is available
     */
    public function adjust(string $memberId, int $points, User $by, string $note): PointEntry
    {
        $account = MemberPoints::lockFor($memberId);
        $attributes = ['user_id' => $by->id, 'note' => $note];

        if ($points > 0) {
            return $this->credit($account, PointKind::Adjust, $points, $attributes, ProgrammeVersion::current()->expiresOn(BusinessDay::today()));
        }

        $available = $this->available($account);

        if (-$points > $available) {
            throw ValidationException::withMessages(['points' => __('At most :points points can be taken: what the Member can spend now.', ['points' => $available])]);
        }

        return $this->debit($account, PointKind::Adjust, -$points, $attributes);
    }

    /**
     * Expires the Member's lots that are due by the day: one entry for all of them.
     */
    public function expire(MemberPoints $account, CarbonImmutable $today): int
    {
        $lots = PointLot::query()
            ->where('member_id', $account->member_id)
            ->where('expires_on', '<=', $today->toDateString())
            ->open()
            ->get();
        $points = (int) $lots->sum('remaining');

        if ($points === 0) {
            return 0;
        }

        $entry = $this->post($account, PointKind::Expire, -$points, []);

        foreach ($lots as $lot) {
            $this->take($entry, $lot, $lot->remaining);
        }

        return $points;
    }

    /**
     * Points held by the Member's open reservations.
     */
    public function held(string $memberId): int
    {
        return (int) Reservation::query()->open()->where('kind', ReservationKind::Points)->where('member_id', $memberId)->sum('points');
    }

    /**
     * What the Member can spend now: their balance less what open reservations hold, never below 0.
     */
    public function available(MemberPoints $account): int
    {
        return max(0, $account->balance - $this->held($account->member_id));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function credit(MemberPoints $account, PointKind $kind, int $points, array $attributes, ?CarbonImmutable $expiresOn): PointEntry
    {
        $entry = $this->post($account, $kind, $points, $attributes);
        $lot = min($points, max(0, $account->balance));

        if ($lot > 0) {
            PointLot::query()->create([
                'member_id' => $account->member_id,
                'point_entry_id' => $entry->id,
                'pos_order_id' => $attributes['pos_order_id'] ?? null,
                'points' => $lot,
                'remaining' => $lot,
                'expires_on' => $expiresOn?->toDateString(),
            ]);
        }

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function debit(MemberPoints $account, PointKind $kind, int $points, array $attributes, ?string $orderFirst = null): PointEntry
    {
        $entry = $this->post($account, $kind, -$points, $attributes);
        $lots = PointLot::query()
            ->where('member_id', $account->member_id)
            ->when($orderFirst, fn ($query, string $posOrderId) => $query->orderByRaw('pos_order_id is not distinct from ? desc', [$posOrderId]))
            ->open()
            ->get();
        $left = $points;

        foreach ($lots as $lot) {
            if ($left === 0) {
                break;
            }

            $take = min($left, $lot->remaining);
            $this->take($entry, $lot, $take);
            $left -= $take;
        }

        return $entry;
    }

    /**
     * Gives back points spent through the reservation (slice 06b). Like any credit, it first pays back a negative
     * balance (D7). The rest returns to the lots the reservation's entries took from and have not given back, those
     * that expire last first (D6), up to what each gave; what they cannot hold, spent while the balance went below
     * zero, becomes a new lot of the programme's term. Points back in a lot whose day has passed expire at once (D9).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function giveBack(MemberPoints $account, Reservation $reservation, int $points, array $attributes): void
    {
        $entry = $this->post($account, PointKind::GivenBack, $points, $attributes);
        $left = min($points, max(0, $account->balance));
        $taken = PointLotSpend::query()
            ->join('point_entries', 'point_entries.id', '=', 'point_lot_spends.point_entry_id')
            ->where('point_entries.reservation_id', $reservation->id)
            ->groupBy('point_lot_spends.point_lot_id')
            ->havingRaw('sum(point_lot_spends.points) > 0')
            ->selectRaw('point_lot_spends.point_lot_id, sum(point_lot_spends.points) as points')
            ->pluck('points', 'point_lot_id');
        $lots = PointLot::query()->whereKey($taken->keys())->orderByRaw('expires_on desc nulls first')->orderByDesc('id')->get();

        foreach ($lots as $lot) {
            if ($left === 0) {
                break;
            }

            $back = min($left, (int) $taken[$lot->id]);
            $this->take($entry, $lot, -$back);
            $left -= $back;
        }

        $today = BusinessDay::today();

        if ($left > 0) {
            PointLot::query()->create([
                'member_id' => $account->member_id,
                'point_entry_id' => $entry->id,
                'points' => $left,
                'remaining' => $left,
                'expires_on' => ProgrammeVersion::current()->expiresOn($today)?->toDateString(),
            ]);
        }

        $this->expire($account, $today);
    }

    /**
     * Takes points from the lot for the entry, or gives them back to it when negative, and records it (D7).
     */
    private function take(PointEntry $entry, PointLot $lot, int $points): void
    {
        $lot->forceFill(['remaining' => $lot->remaining - $points])->save();
        PointLotSpend::query()->create(['point_entry_id' => $entry->id, 'point_lot_id' => $lot->id, 'points' => $points]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function post(MemberPoints $account, PointKind $kind, int $points, array $attributes): PointEntry
    {
        $account->forceFill(['balance' => $account->balance + $points])->save();

        return PointEntry::query()->create([
            ...$attributes,
            'member_id' => $account->member_id,
            'kind' => $kind,
            'points' => $points,
            'balance_after' => $account->balance,
            'recorded_at' => now(),
        ]);
    }
}
