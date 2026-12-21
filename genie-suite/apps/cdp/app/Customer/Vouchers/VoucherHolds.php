<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\PublicHolidays;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Http\Api\ApiProblem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Using a Voucher on a mobile app order (slice 7, D10), as points-to-cash spends points (slice 13b). The order and its
 * bill are the app's backend's, so the CDP takes the amount due as it is given. A discount comes off the bill before
 * tax, one per order; cash vouchers pay what is left after tax, several per order (ADR-041). Bonus points take nothing
 * off: they are held as a discount is, for nothing, and the order earns them when it settles (HITL 27).
 *
 * 1. The Member chooses a Voucher, and the CDP picks which of their copies of it to hold (slice 13f; ADR-034): a free
 *    one by MemberVoucher's credit order, or when every copy is held on another order, the first of those, which that
 *    order lets go (D5). It is held as a reservation on the order, for HOLD_HOURS or until the time asked, if the
 *    Member is among those who can use it (VoucherEligibility), the Voucher's terms let it apply to the order now, and
 *    its limits on use let the Member use it (HITL 31). It takes
 *    the place of a discount held on the order already (D7), unless both are stackable: then it comes off what the
 *    other leaves of the bill, and of each line (B1). A discount on menu items, or a line-level Voucher, answers what
 *    it takes off each line, which the hold keeps; a line-level one also keeps the units it took of each line.
 *    Holding the same Voucher again on the order lets its holds there go first (D6: the app re-prices by holding
 *    again), unless the app asks for another use of a stackable line-level Voucher (V14): then they stay, and the new
 *    hold, on another copy, takes the next whole set of units from what they left (Order::taking). Each use counts
 *    toward the Member's uses, the outlet's daily cap and a direct Voucher's total cap, as any hold does.
 * 2. The order's `OrderCompleted` uses it (ApplyPosEvent). If it does not come in time, the hold lapses and the copy
 *    is free again; a completion that lists it later still uses it.
 *
 * A Direct to Wallet Voucher (ADR-049) is every eligible Member's while it is active, so the Member needs no copy to
 * hold it: once the checks pass, a free copy of theirs is held; else, while it has copies left under its total cap, the
 * CDP makes them one then; else the copy held on another order is let go there and held here, as for any Voucher. It is
 * held once per order, so a second hold on the order makes no copy, but another use of it (V14) does.
 */
final class VoucherHolds
{
    public const int HOLD_HOURS = 2;

    /** How far ahead a hold may be asked to last, as for points (PointsToCash). */
    public const int MAX_HOLD_HOURS = 72;

    public function __construct(private VoucherSettings $settings, private VoucherUses $uses, private VoucherEligibility $eligibility, private VoucherWallets $wallets, private PublicHolidays $holidays) {}

    /**
     * @param  bool  $anotherUse  keep the Voucher's holds on the order and add one (V14): only a stackable line-level
     *                            Voucher repeats
     *
     * @throws ApiProblem
     */
    public function hold(string $memberId, int $voucherId, string $orderId, Order $order, ?CarbonInterface $until = null, bool $anotherUse = false): Reservation
    {
        $member = Member::query()->find($memberId) ?? throw new ApiProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.');
        $withPromotions = $this->settings->withPromotions();

        try {
            return CustomerDatabase::transaction(function () use ($member, $voucherId, $orderId, $order, $until, $anotherUse, $withPromotions): Reservation {
                Reservation::ensureOrderOpen($orderId);
                // The Member's points are locked first, as everything that holds or confirms for an order locks them:
                // a deletion that releases the Member's holds (slice 14) then waits for this one, and so do the
                // Member's other holds, so the copy picked below is still free when it is held.
                MemberPoints::lockFor($member->id);
                $copies = self::copies($member->id, $voucherId);
                $voucher = $copies->first()?->voucher ?? Voucher::query()->find($voucherId);
                // A Direct to Wallet Voucher is the Member's without a copy (ADR-049); a draft is in no Wallet.
                $direct = $voucher !== null && $voucher->isDirect() && ! $voucher->isDraft();

                if ($voucher === null || ($copies->isEmpty() && ! $direct)) {
                    throw new ApiProblem(404, 'voucher_not_found', 'The Member holds no unused copy of this Voucher, and it is not a Direct to Wallet Voucher.');
                }

                // Only a stackable line-level Voucher is used more than once on an order: "10% off" twice is no deal.
                if ($anotherUse && ! $voucher->repeatsOnOrder()) {
                    throw new ApiProblem(422, 'voucher_not_repeatable', '`another_use` is for a `stackable` line-level Voucher only: this one is used once per order.');
                }

                // A daily cap per outlet counts every Member's holds there (HITL 31): two Members' holds at once must
                // be counted one after the other, or both pass it, and so must two copies made of a direct Voucher
                // under its total cap. The Voucher is locked after the Member's points and copies, as ExchangeReward
                // locks it after theirs.
                if ($voucher->daily_cap_per_outlet !== null || $direct) {
                    $voucher = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
                }

                // A direct Voucher is in Wallets only while it is active: paused, it is out of them until resumed.
                if ($direct && ! $voucher->copiesUsable()) {
                    throw $voucher->status === VoucherStatus::Paused && ! $voucher->isEnded()
                        ? new ApiProblem(409, 'voucher_paused', 'The Tenant paused this Direct to Wallet Voucher: it is out of Wallets until resumed.')
                        : new ApiProblem(409, 'voucher_ended', 'The Tenant ended this Voucher.');
                }

                // While the Voucher is active or paused: a draft's test copy, sent before a draft became an unfinished
                // save (ADR-041 §3), no longer.
                $copies = $copies->filter(fn (MemberVoucher $copy): bool => $voucher->copyUsable($copy))->values();

                if ($copies->isEmpty() && ! $direct) {
                    throw new ApiProblem(409, 'voucher_ended', 'The Tenant ended this Voucher.');
                }

                // Only the Members it is for, as they are now: a Member who has left its tiers or Segments since they
                // were given a copy cannot use it, but a test copy (HITL 63) lets staff try it all the same, and no
                // copy of a direct one is made for them. First, as nothing the customer changes on the order lets them.
                if (! $this->eligibility->allows($voucher, $member->id)) {
                    $copies = $copies->filter(fn (MemberVoucher $copy): bool => $copy->test)->values();
                    $direct = false;

                    if ($copies->isEmpty()) {
                        throw new ApiProblem(422, 'voucher_not_applicable', 'The Voucher does not apply to this order now: `reason` says why.', ['reason' => NotApplicable::MemberNotEligible->value]);
                    }
                }

                // A discount on menu items is worked out on their lines; bonus points on them, on the completion's. A
                // line-level Voucher on its lines' quantities and unit prices.
                if ($voucher->kind->takesOffLines() && ! $order->hasQuantities()) {
                    throw new ApiProblem(422, 'lines_required', 'The Voucher is worked out on the order\'s lines: send `lines`, each with its `line_id`, `qty` and `unit_price`.');
                }

                if ($voucher->menu_item_ids !== null && $voucher->kind === VoucherKind::Discount && $order->lines === null) {
                    throw new ApiProblem(422, 'lines_required', 'The Voucher is for some menu items: send the order\'s `lines`.');
                }

                // Copies issued on different days may have their own first and last days (ADR-041): only those the
                // terms let apply now can be held. A direct Voucher's new copy would have its own terms.
                $usable = $copies->filter(fn (MemberVoucher $copy): bool => $voucher->termsOf($copy)->notApplicable($order, now(), $this->holidays, $withPromotions) === null)->values();

                if ($usable->isEmpty() && ! ($direct && $voucher->terms()->notApplicable($order, now(), $this->holidays, $withPromotions) === null)) {
                    $reason = ($direct ? $voucher->terms() : $voucher->termsOf($copies->first()))->notApplicable($order, now(), $this->holidays, $withPromotions);

                    if ($reason === NotApplicable::Expired) {
                        throw new ApiProblem(409, 'voucher_expired', 'The Voucher\'s last valid day has passed.');
                    }

                    throw new ApiProblem(422, 'voucher_not_applicable', 'The Voucher does not apply to this order now: `reason` says why.', ['reason' => $reason?->value]);
                }

                // Bonus points only on an order that earns points (HITL 27).
                if (($reason = BonusPoints::notApplicable($voucher)) !== null) {
                    throw new ApiProblem(422, 'voucher_not_applicable', 'The Voucher does not apply to this order now: `reason` says why.', ['reason' => $reason->value]);
                }

                // Its limits on use (HITL 31): the Member's in the period, and the outlet's today.
                match ($this->uses->notApplicable($voucher, $member->id, $order->outletId, now(), $anotherUse ? $orderId : null)) {
                    NotApplicable::UseLimitReached => throw self::useLimitReached($voucher),
                    NotApplicable::OutletCapReached => throw new ApiProblem(409, 'voucher_outlet_cap_reached', 'This Voucher has been used, or is held, as many times as its daily cap allows at this outlet today.'),
                    default => null,
                };

                $kind = $voucher->isCash() ? ReservationKind::CashVoucher : ReservationKind::Voucher;
                $stacked = new Collection;
                $earlier = new Collection;

                // A discount held on the order goes first, so holding the same Voucher again (say, for a new amount
                // due) frees its copy to be picked again (D6). Another stays when both can be used with other
                // Vouchers (HITL 31), and so do the same Voucher's own when the app asks for another use of it (V14),
                // unless lapsed, or stored before V14 without the units its lines took (its units are not known: released, as a lapsed one is). Cash vouchers add up: several pay one order.
                if ($kind === ReservationKind::Voucher) {
                    $discounts = Reservation::query()->where('status', ReservationStatus::Held)->where('kind', ReservationKind::Voucher)->where('pos_order_id', $orderId)
                        ->with('memberVoucher.voucher')->lockForUpdate()->get();
                    $stacked = $discounts->filter(fn (Reservation $hold): bool => $voucher->stackable && $hold->memberVoucher->voucher_id !== $voucher->id && $hold->memberVoucher->voucher->stackable);
                    $earlier = $discounts->filter(fn (Reservation $hold): bool => $anotherUse && $hold->memberVoucher->voucher_id === $voucher->id && $hold->expires_at->isFuture() && self::keepsUnits($hold));
                    Reservation::query()->whereKey($discounts->diff($stacked)->diff($earlier)->modelKeys())
                        ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);
                }

                if (! $this->uses->makeRoom($voucher, $member->id, $orderId, now())) {
                    throw self::useLimitReached($voucher);
                }

                $held = Reservation::query()->open()->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
                    ->whereIn('member_voucher_id', $usable->modelKeys())
                    ->pluck('pos_order_id', 'member_voucher_id');
                // A direct Voucher held on this order already makes no second copy for it, but for another use (V14).
                $newCopy = $direct && ($anotherUse || ! $held->contains($orderId));
                $copy = $usable->first(fn (MemberVoucher $copy): bool => ! $held->has($copy->id))
                    ?? ($newCopy && $voucher->copiesLeft() !== 0 ? $this->wallets->addWalletCopy($voucher, $member->id) : null)
                    ?? $usable->first(fn (MemberVoucher $copy): bool => $held->get($copy->id) !== $orderId)
                    ?? throw ($newCopy
                        ? new ApiProblem(409, 'voucher_sold_out', 'The Direct to Wallet Voucher has made as many copies as its total cap allows, and the Member holds none of it to move to this order.')
                        : new ApiProblem(409, 'voucher_all_held_on_order', 'Every copy of this Voucher the Member can use is held on this order already.'));
                Reservation::query()->where('status', ReservationStatus::Held)->where('member_voucher_id', $copy->id)
                    ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);

                // Stacked on other discounts, it comes off what they leave of the bill and of each line (B1); another
                // use, off what its earlier uses leave too, without the units they took (V14). What they took from its
                // lines may leave it nothing to take: refused, and the releases above are undone. A Free item's further
                // use needs the minimum spend again, its free units not counted.
                $terms = $voucher->termsOf($copy);
                $taken = self::unitsTaken($earlier);
                $left = $order->less((int) $stacked->sum('discount') + (int) $earlier->sum('discount'), self::takenOffLines($stacked))->taking($taken);
                $off = $terms->offLeft($order, $left, $earlier->count() + 1, array_sum(array_column($taken, 'worth')));

                if ($off instanceof NotApplicable) {
                    throw new ApiProblem(422, 'voucher_not_applicable', 'The Voucher does not apply to this order now: `reason` says why.', ['reason' => $off->value]);
                }

                return Reservation::query()->create([
                    'kind' => $kind,
                    'member_id' => $member->id,
                    'member_voucher_id' => $copy->id,
                    'pos_order_id' => $orderId,
                    'outlet_id' => $order->outletId,
                    'discount' => $off->total,
                    'lines' => $off->heldLines(),
                    'currency' => 'MYR',
                    'status' => ReservationStatus::Held,
                    'expires_at' => $until ?? CarbonImmutable::now()->addHours(self::HOLD_HOURS),
                ])->setRelation('memberVoucher', $copy);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiProblem(409, 'voucher_already_held', 'Another Voucher was held on the order, or this one on another order, at the same moment: try again.');
        }
    }

    /**
     * Lets the Voucher go: the copy is free again. Safe to repeat.
     *
     * @throws ApiProblem when there is no such hold, or its order used the Voucher
     */
    public function release(string $reservationId): Reservation
    {
        return CustomerDatabase::transaction(function () use ($reservationId): Reservation {
            $reservation = (Str::isUuid($reservationId) ? Reservation::query()->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])->lockForUpdate()->find($reservationId) : null)
                ?? throw new ApiProblem(404, 'reservation_not_found', 'The Tenant has no such Voucher reservation.');

            if ($reservation->status === ReservationStatus::Confirmed) {
                throw new ApiProblem(409, 'reservation_spent', 'Its order was completed, and the Voucher was used.');
            }

            if ($reservation->status === ReservationStatus::Held) {
                $reservation->forceFill(['status' => ReservationStatus::Released, 'released_at' => now()])->save();
            }

            return $reservation;
        });
    }

    /**
     * What the holds took off each line, added up: line ID ⇒ sen. A hold off the bill as a whole took off none.
     *
     * @param  Collection<int, Reservation>  $holds
     * @return array<array-key, int>
     */
    private static function takenOffLines(Collection $holds): array
    {
        $taken = [];

        foreach ($holds as $hold) {
            foreach ($hold->lines ?? [] as $line) {
                $taken[$line['line_id']] = ($taken[$line['line_id']] ?? 0) + (int) $line['discount'];
            }
        }

        return $taken;
    }

    /**
     * The units the holds of a line-level Voucher took of each line, and what they were worth, added up: line ID ⇒
     * both. A hold that kept no units counts what it took off as their worth.
     *
     * @param  Collection<int, Reservation>  $holds
     * @return array<array-key, array{units: int, worth: int}>
     */
    private static function unitsTaken(Collection $holds): array
    {
        $taken = [];

        foreach ($holds as $hold) {
            foreach ($hold->lines ?? [] as $line) {
                $taken[$line['line_id']] = [
                    'units' => ($taken[$line['line_id']]['units'] ?? 0) + (int) ($line['units'] ?? 0),
                    'worth' => ($taken[$line['line_id']]['worth'] ?? 0) + (int) ($line['worth'] ?? $line['discount']),
                ];
            }
        }

        return $taken;
    }

    /** Whether a hold's lines say the units they took: one stored before V14 has `{line_id, discount}` only. */
    private static function keepsUnits(Reservation $hold): bool
    {
        foreach ($hold->lines ?? [] as $line) {
            if (! array_key_exists('units', $line)) {
                return false;
            }
        }

        return true;
    }

    private static function useLimitReached(Voucher $voucher): ApiProblem
    {
        return new ApiProblem(409, 'voucher_use_limit_reached', 'The Member has used this Voucher as many times as its terms allow in the period.', [
            'uses_per_member' => $voucher->uses_per_member,
            'uses_period' => $voucher->uses_period->value,
        ]);
    }

    /**
     * The Member's unused copies of the Voucher, locked, in the order a hold takes them: holds and confirmations of
     * them take their turns. None for a direct Voucher the Member has not held yet.
     *
     * @return Collection<int, MemberVoucher>
     */
    private static function copies(string $memberId, int $voucherId): Collection
    {
        return MemberVoucher::query()
            ->where('member_id', $memberId)
            ->where('voucher_id', $voucherId)
            ->where('status', MemberVoucherStatus::Unused)
            ->creditOrder()
            ->lockForUpdate()
            ->with('voucher')
            ->get();
    }
}
