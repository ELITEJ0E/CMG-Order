<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use App\Customer\PublicHolidays;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A Member's Wallet (slice 7, D11): the Vouchers they can still use, soonest to expire first, each once with a count of
 * the Member's copies (slice 13f, D8). Given the order, each says whether it applies now, and why not: whether the
 * Member is among those it is for (VoucherEligibility), its terms, then its limits on use (HITL 31).
 *
 * A Direct to Wallet Voucher (ADR-049) is in the Wallet of every Member it is for while it is active, from its first
 * day and until its last, if it has one, whether or not they hold a copy: while it has copies left under its total cap,
 * or they hold one. It leaves the Wallet once its uses per Member in total are used up, as it can never apply again.
 */
final readonly class Wallet
{
    public function __construct(private VoucherSettings $settings, private VoucherUses $uses, private VoucherEligibility $eligibility, private PublicHolidays $holidays) {}

    /**
     * @return Collection<int, WalletEntry>
     */
    public function list(Member $member, Order $order, CarbonInterface $at): Collection
    {
        $copies = MemberVoucher::query()
            ->where('member_id', $member->id)
            ->where('status', MemberVoucherStatus::Unused)
            ->with('voucher')
            ->get()
            ->reject(fn (MemberVoucher $copy): bool => ! $copy->voucher->copyUsable($copy) || $copy->voucher->termsOf($copy)->expiredAt($at));
        $direct = $this->direct($member, $copies, $at);
        $withPromotions = $this->settings->withPromotions();

        $holds = Reservation::query()->open()->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->whereIn('member_voucher_id', $copies->modelKeys())
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn (Reservation $hold): int => $copies->firstWhere('id', $hold->member_voucher_id)->voucher_id);
        $byVoucher = $copies->groupBy('voucher_id');

        return $byVoucher->keys()->concat($direct->keys())->unique()
            ->map(function (int $voucherId) use ($member, $order, $at, $holds, $withPromotions, $byVoucher, $direct): ?WalletEntry {
                $copies = $byVoucher->get($voucherId, new Collection);
                $voucher = $direct->get($voucherId) ?? $copies->first()->voucher;
                // Copies issued on different days may have their own days (ADR-041): a usable one if there is one,
                // else the soonest to expire.
                $copies = $copies->sortBy(fn (MemberVoucher $copy): string => $copy->expires_on?->toDateString() ?? '9999-12-31')->values();
                // A Member who is not among those it is for now uses none but a test copy (HITL 63), as a hold. A direct
                // Voucher is in the Wallet of those it is for; one who left holds a copy still sees it, as not eligible,
                // like a catalogue Voucher's, and one who holds none does not see it.
                $eligible = $this->eligibility->allows($voucher, $member->id);
                $inWallet = $eligible && $direct->has($voucherId);
                $candidates = $eligible ? $copies : $copies->filter(fn (MemberVoucher $copy): bool => $copy->test)->values();

                if ($voucher->isDirect() && $copies->isEmpty() && ! $inWallet) {
                    return null;
                }

                $usable = $candidates->first(fn (MemberVoucher $copy): bool => $voucher->termsOf($copy)->notApplicable($order, $at, $this->holidays, $withPromotions) === null);
                $copy = $usable ?? $candidates->first() ?? $copies->first();
                $terms = $copy === null ? $voucher->terms() : $voucher->termsOf($copy);
                // Then, for bonus points, whether the order earns points (HITL 27), and its limits on use (HITL 31).
                $reason = ($candidates->isEmpty() && ! $inWallet ? NotApplicable::MemberNotEligible : null)
                    ?? $terms->notApplicable($order, $at, $this->holidays, $withPromotions)
                    ?? BonusPoints::notApplicable($voucher)
                    ?? $this->uses->notApplicable($voucher, $member->id, $order->outletId, $at);

                // A direct Voucher whose uses in total are used up can never apply again.
                if ($inWallet && $reason === NotApplicable::UseLimitReached && $voucher->uses_period === UsesPeriod::Total) {
                    return null;
                }

                return new WalletEntry(
                    voucher: $voucher,
                    copies: $copies->count(),
                    terms: $terms,
                    notApplicable: $reason,
                    // A line-level Voucher is worked out only on lines with their quantities and unit prices.
                    discount: $reason === null && $order->amountDue !== null && (! $terms->kind->takesOffLines() || $order->hasQuantities()) ? $terms->discount($order) : null,
                    holds: $holds->get($voucherId, new Collection)->values(),
                    direct: $voucher->isDirect(),
                );
            })
            ->filter()
            ->sortBy([
                // No last day (until paused) after every last day.
                fn (WalletEntry $a, WalletEntry $b): int => ($a->terms->validUntil?->toDateString() ?? '9999-12-31') <=> ($b->terms->validUntil?->toDateString() ?? '9999-12-31'),
                fn (WalletEntry $a, WalletEntry $b): int => [$a->voucher->name, $a->voucher->id] <=> [$b->voucher->name, $b->voucher->id],
            ])
            ->values();
    }

    /**
     * The Direct to Wallet Vouchers in the Member's Wallet now (ADR-049), by ID: active, their first day come and their
     * last not passed, with copies left under their total cap or one the Member holds. Whether the Member is among those
     * it is for is the caller's check (VoucherEligibility). A handful at most.
     *
     * @param  Collection<int, MemberVoucher>  $copies  the Member's unused copies the Wallet lists
     * @return Collection<int, Voucher>
     */
    private function direct(Member $member, Collection $copies, CarbonInterface $at): Collection
    {
        $today = BusinessDay::on($at)->toDateString();

        return Voucher::query()->live()
            ->where('distribution', Distribution::Wallet)
            ->where('status', VoucherStatus::Active)
            ->whereDate('valid_from', '<=', $today)
            ->where(fn ($days) => $days->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->orderBy('id')
            ->get()
            ->filter(fn (Voucher $voucher): bool => $copies->contains('voucher_id', $voucher->id) || $voucher->copiesLeft() !== 0)
            ->keyBy('id');
    }
}
