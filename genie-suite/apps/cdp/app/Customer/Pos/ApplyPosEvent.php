<?php

namespace App\Customer\Pos;

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Members\Channel;
use App\Customer\Members\JoinSource;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Members\SignUpMember;
use App\Customer\Members\SignUpOrigin;
use App\Customer\Moments\Rhythms;
use App\Customer\Orders\PaymentMethod;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Orders\PosOrderPayment;
use App\Customer\Orders\PosOrderRefund;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralStatus;
use App\Customer\Referrals\SettleReferral;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Applies a stored POS event to the current Tenant's data (contract §4.2 and §4.3). It runs inside the transaction
 * that marks the event processed, so a failure leaves nothing behind.
 *
 * Events for one order serialise on its row, and one whose `order_version` is not newer than the stored order's is
 * superseded: it changes nothing, and the newest version of an order wins, whatever order its events arrive in. A refund is the exception:
 * each one counts once, whenever it arrives, and leaves the version alone (slice 6, R9). A completion confirms the
 * reservations it used. After every change, the order's points follow what it should now earn (P2), and what it spent
 * follows what it should now have spent: a refund or void gives points and Voucher copies back (slice 06b), and a referral follows its friend's order (D5). Each producer changes only its own orders
 * (ADR-029). The Members' rhythms follow every completion and void (slice 10, D13).
 *
 * Nothing sent is thrown away (slice 12d): a completion's lines, payments, service charge and tax are kept on the order, and
 * each refund with its lines. The event itself stays, without an offline capture's personal data (D15).
 */
final class ApplyPosEvent
{
    public function __construct(private readonly SignUpMember $signUp, private readonly PointsLedger $ledger, private readonly Rhythms $rhythms) {}

    /**
     * @return int|null the order's version that superseded the event, or null when it was applied
     *
     * @throws PosEventFailed
     */
    public function handle(PosEvent $event): ?int
    {
        $producer = $event->producer();

        return match ($event->event_type) {
            'OrderCompleted' => $this->orderCompleted($event, $producer),
            'OrderVoided' => $this->orderVoided($event->data(), $producer, $event->occurred_at),
            'OrderRefunded' => $this->orderRefunded($event, $producer),
            default => throw new PosEventFailed('unsupported_event', "The CDP does not process {$event->event_type} events."),
        };
    }

    private function orderCompleted(PosEvent $event, Producer $producer): ?int
    {
        $data = $event->data();
        $order = $this->lockOrder($data['pos_order_id'], $producer);

        if ($order !== null && $order->order_version >= $data['order_version']) {
            // Superseded before it arrived, so an offline capture on it reached no Member.
            $event->forgetPersonalData(null);

            return $order->order_version;
        }

        $completedAt = CarbonImmutable::parse($data['completed_at']);
        $previousMemberId = $order?->member_id;

        $order = ($order ?? new PosOrder(['pos_order_id' => $data['pos_order_id']]))->fill([
            'member_id' => $this->member($data['member'], $data['outlet_id'], $completedAt)?->id,
            'order_version' => $data['order_version'],
            'outlet_id' => $data['outlet_id'],
            'business_date' => $data['business_date'],
            'completed_at' => $completedAt,
            'channel' => $data['channel'],
            'order_type' => $data['order_type'],
            'items' => array_sum(array_column($data['lines'], 'qty')),
            'gross' => $data['totals']['gross'],
            'promotion_discount' => $data['totals']['promotion_discount'] ?? 0,
            'voucher_discount' => $data['totals']['voucher_discount'] ?? 0,
            'service_charge' => $data['totals']['service_charge'] ?? null,
            'tax' => $data['totals']['tax'] ?? null,
            'collected' => $data['totals']['collected'],
            'currency' => $data['totals']['currency'],
            'captured_offline' => $data['captured_offline'],
            // A newer version completes the order again.
            'voided_at' => null,
        ]);
        $order->save();
        $this->keepLines($order, $data['lines']);
        $event->forgetPersonalData($order->member_id);

        $this->confirm($data['reservations'] ?? [], $order->pos_order_id);
        // After the reservations are confirmed, so a cash voucher's names one that is known to be this order's.
        $this->keepPayments($order, $data['payments'] ?? [], $data['reservations'] ?? []);
        // What its cash vouchers paid (ADR-041): the Tenant's settings say whether it earns points.
        $order->cash_voucher_paid = (int) Reservation::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->where('kind', ReservationKind::CashVoucher)
            ->where('status', ReservationStatus::Confirmed)
            ->sum('discount');
        $this->settle($order);
        $this->followRhythms($order->member_id, $previousMemberId);

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function orderVoided(array $data, Producer $producer, CarbonInterface $voidedAt): ?int
    {
        $order = $this->lockOrder($data['pos_order_id'], $producer)
            ?? throw new PosEventFailed('order_not_found', "No order {$data['pos_order_id']} has been completed.", retryable: true);

        if ($order->order_version >= $data['order_version']) {
            return $order->order_version;
        }

        $order->fill(['order_version' => $data['order_version'], 'voided_at' => $voidedAt])->save();
        $this->settle($order);
        $this->followRhythms($order->member_id);

        return null;
    }

    /**
     * The refund is kept with its lines, and counts for no more than is left of what the order collected.
     */
    private function orderRefunded(PosEvent $event, Producer $producer): null
    {
        $data = $event->data();
        $order = $this->lockOrder($data['pos_order_id'], $producer)
            ?? throw new PosEventFailed('order_not_found', "No order {$data['pos_order_id']} has been completed.", retryable: true);

        // Its version is left as it is: refunds count whatever order they arrive in, and must not make a completion
        // or void that comes after them look stale.
        $refunded = min($order->collected, $order->refunded + $data['refund_total']);

        $refund = PosOrderRefund::query()->create([
            'pos_order_id' => $order->pos_order_id,
            'event_id' => $event->event_id,
            'order_version' => $data['order_version'],
            'refund_total' => $data['refund_total'],
            'counted' => max(0, $refunded - $order->refunded),
            'refunded_at' => $event->occurred_at,
        ]);
        $refund->lines()->createMany(array_map(fn (array $line, int $index): array => [
            'position' => $index + 1,
            'line_id' => $line['line_id'],
            'qty' => $line['qty'],
            'amount' => $line['amount'],
        ], $data['lines'], array_keys($data['lines'])));

        $order->fill(['refunded' => $refunded])->save();
        $this->settle($order);
        // What the Member spent is net of refunds (slice 15).
        $this->followRhythms($order->member_id);

        return null;
    }

    /**
     * What the order earned and what it spent, brought in line with the order as it now stands, and written on it.
     */
    private function settle(PosOrder $order): void
    {
        $this->ledger->settleOrder($order);
        $this->ledger->settleSpends($order);
        $this->ledger->tally($order);
        $order->save();
        self::settleVouchers($order);
        self::settleReferral($order);
    }

    /**
     * A referral whose friend's order this is (D5) follows the order: queued on the Customer API's own queue, whose
     * job row commits with the order, so the reward is given, or taken back, once it has. Its own order only: another
     * Member's order on the same till changes nothing of theirs.
     */
    private static function settleReferral(PosOrder $order): void
    {
        if ($order->member_id === null) {
            return;
        }

        $referral = Referral::query()
            ->where('member_id', $order->member_id)
            ->whereIn('status', [ReferralStatus::Pending, ReferralStatus::Rewarded])
            ->first(['id', 'tenant_id', 'status', 'pos_order_id']);

        // A rewarded referral changes only with its own qualifying order.
        if ($referral !== null && ($referral->status === ReferralStatus::Pending || $referral->pos_order_id === $order->pos_order_id)) {
            SettleReferral::dispatch($referral->tenant_id, $referral->id);
        }
    }

    /**
     * The completion's lines replace the order's: the earlier version's stay in its event.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function keepLines(PosOrder $order, array $lines): void
    {
        PosOrderLine::query()->where('pos_order_id', $order->pos_order_id)->delete();
        PosOrderLine::query()->insert(array_map(fn (array $line, int $index): array => [
            'tenant_id' => $order->tenant_id,
            'pos_order_id' => $order->pos_order_id,
            'order_version' => $order->order_version,
            'position' => $index + 1,
            'line_id' => $line['line_id'],
            'item_id' => $line['item_id'],
            'category_id' => $line['category_id'] ?? null,
            'combo_id' => $line['combo_id'] ?? null,
            'qty' => $line['qty'],
            'unit_price' => $line['unit_price'],
            'promotion_discount' => $line['promotion_discount'] ?? 0,
            'voucher_discount' => $line['voucher_discount'] ?? 0,
            'net' => $line['net'],
        ], $lines, array_keys($lines)));
    }

    /**
     * The completion's payments replace the order's, as its lines do: a version that sends none leaves it with none.
     * A cash voucher's payment names a cash voucher reservation the order lists (ADR-041, v0.9); the schema has
     * already required it to name one.
     *
     * @param  list<array<string, mixed>>  $payments
     * @param  list<string>  $reservationIds  the order's, each confirmed for it
     *
     * @throws PosEventFailed
     */
    private function keepPayments(PosOrder $order, array $payments, array $reservationIds): void
    {
        foreach ($payments as $index => $payment) {
            if ($payment['method'] !== PaymentMethod::CashVoucher->value) {
                continue;
            }

            $id = $payment['reservation_id'];
            $isCashVoucher = in_array($id, $reservationIds, true)
                && Reservation::query()->whereKey($id)->where('kind', ReservationKind::CashVoucher)->exists();

            if (! $isCashVoucher) {
                throw new PosEventFailed('payment_not_a_cash_voucher', "Payment {$index} names {$id}, which is not a cash voucher reservation the order lists.", retryable: false);
            }
        }

        PosOrderPayment::query()->where('pos_order_id', $order->pos_order_id)->delete();
        PosOrderPayment::query()->insert(array_map(fn (array $payment, int $index): array => [
            'tenant_id' => $order->tenant_id,
            'pos_order_id' => $order->pos_order_id,
            'order_version' => $order->order_version,
            'position' => $index + 1,
            'method' => $payment['method'],
            'provider' => self::text($payment['provider'] ?? null),
            'amount' => $payment['amount'],
            'reservation_id' => $payment['reservation_id'] ?? null,
        ], $payments, array_keys($payments)));
    }

    /**
     * Confirms the reservations the completed order used: points are spent, and a Voucher is used (contract §4.2). One that expired or was
     * released is still confirmed, and marked late (P3, R10). One the CDP has not stored yet may still be in
     * flight, so the event is tried again. One held for another order is never confirmed by this one.
     *
     * @param  list<string>  $reservationIds
     */
    private function confirm(array $reservationIds, string $posOrderId): void
    {
        foreach (array_unique($reservationIds) as $id) {
            $reservation = Str::isUuid($id) ? Reservation::query()->find($id) : null;

            if ($reservation === null) {
                throw new PosEventFailed('reservation_not_found', "The Tenant has no reservation {$id}.", retryable: Str::isUuid($id));
            }

            if ($reservation->pos_order_id !== $posOrderId) {
                throw new PosEventFailed('reservation_not_for_order', "Reservation {$id} was held for another order.", retryable: false);
            }

            if ($reservation->status === ReservationStatus::Confirmed) {
                continue;
            }

            // The Member's points are locked before the reservation, as when points are reserved.
            $account = MemberPoints::lockFor($reservation->member_id);
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($id);

            if ($reservation->status === ReservationStatus::Confirmed) {
                continue;
            }

            $reservation->forceFill([
                'status' => ReservationStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_late' => $reservation->status !== ReservationStatus::Held || $reservation->expires_at->isPast(),
            ])->save();

            match ($reservation->kind) {
                ReservationKind::Points => $this->ledger->redeem($account, $reservation),
                ReservationKind::Voucher, ReservationKind::CashVoucher => self::useVoucher($reservation),
            };
        }
    }

    /**
     * The order used the copy of the Voucher (slice 7, D10): it leaves the Wallet, and any other order it is held on
     * lets it go. A copy another order used already stays as that order left it: this order was paid with the
     * discount all the same (P3).
     */
    private static function useVoucher(Reservation $reservation): void
    {
        $copy = MemberVoucher::query()->lockForUpdate()->findOrFail($reservation->member_voucher_id);

        if ($copy->status === MemberVoucherStatus::Unused) {
            $copy->forceFill(['status' => MemberVoucherStatus::Used, 'used_at' => now(), 'reservation_id' => $reservation->id])->save();
        }

        Reservation::query()->where('member_voucher_id', $copy->id)->where('status', ReservationStatus::Held)
            ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);
    }

    /**
     * A void or a full refund gives back the copies the order used (slice 06b, D10): unused in the Wallet again, and
     * the reservation records it, so no Campaign is credited with the order. A newer completion that un-voids the
     * order uses them again, unless another order has used one since: that one keeps it, and this order is credited
     * all the same, as its discount was given (P3). An order that collected nothing gives its copy back only on a void.
     */
    private static function settleVouchers(PosOrder $order): void
    {
        $back = $order->voided_at !== null || ($order->collected > 0 && $order->refunded >= $order->collected);
        $reservations = Reservation::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->where('status', ReservationStatus::Confirmed)
            ->where(fn ($query) => $back ? $query->whereNull('returned_at') : $query->whereNotNull('returned_at'))
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $reservation) {
            $copy = MemberVoucher::query()->lockForUpdate()->findOrFail($reservation->member_voucher_id);

            if ($back) {
                if ($copy->reservation_id === $reservation->id) {
                    $copy->forceFill(['status' => MemberVoucherStatus::Unused, 'used_at' => null, 'reservation_id' => null])->save();
                }

                $reservation->forceFill(['returned_at' => now()])->save();

                continue;
            }

            if ($copy->status === MemberVoucherStatus::Unused) {
                $copy->forceFill(['status' => MemberVoucherStatus::Used, 'used_at' => now(), 'reservation_id' => $reservation->id])->save();
            }

            $reservation->forceFill(['returned_at' => null])->save();
        }
    }

    /**
     * @throws PosEventFailed when the other producer reported the order
     */
    private function lockOrder(string $posOrderId, Producer $producer): ?PosOrder
    {
        $order = PosOrder::query()->where('pos_order_id', $posOrderId)->lockForUpdate()->first();

        if ($order !== null && ! $producer->owns($order->channel)) {
            throw new PosEventFailed('order_not_for_producer', "Order {$posOrderId} was reported by another producer.");
        }

        return $order;
    }

    /**
     * Who the order is for: the Member looked up online, the Member with the phone captured offline (signed up now
     * when there is none), or nobody for a Guest. A phone that is not a Malaysian mobile makes a Guest order, since a
     * cashier's typo must not lose the order. A Member deleted since the till looked them up (slice 14) keeps the
     * order, as their earlier orders are kept, but it earns nothing (R15).
     *
     * @param  array<string, mixed>|null  $member
     */
    private function member(?array $member, string $outletId, CarbonImmutable $completedAt): ?Member
    {
        if ($member === null) {
            return null;
        }

        if (isset($member['member_id'])) {
            return Member::withTrashed()->find($member['member_id'])
                ?? throw new PosEventFailed('member_not_found', "The Tenant has no Member {$member['member_id']}.");
        }

        $phone = MalaysianPhone::mobile($member['phone']);

        if ($phone === null) {
            return null;
        }

        $email = self::email($member['email'] ?? null);
        $granted = isset($member['consent']) ? array_values(array_filter(
            Channel::askedAt(JoinSource::Pos),
            // Email consent stands without an address, as everywhere (R4): nothing is emailed until there is one.
            fn (Channel $channel): bool => $member['consent'][$channel->value] === true,
        )) : null;

        return $this->signUp->handle(
            $phone,
            ['first_name' => self::text($member['first_name'] ?? null), 'email' => $email],
            $granted,
            SignUpOrigin::pos($outletId, $member['asked_by']['pos_staff_id'] ?? null),
            $completedAt,
        )->member;
    }

    /**
     * Each Member the order is or was for has their rhythm recomputed, which writes their `first_visit` Moment on
     * their first day visited (slice 10, D12, D13).
     */
    private function followRhythms(?string ...$memberIds): void
    {
        foreach (array_unique(array_filter($memberIds)) as $memberId) {
            $this->rhythms->follow($memberId);
        }
    }

    private static function email(?string $email): ?string
    {
        $email = self::text($email);

        return $email !== null && Validator::make(['email' => $email], ['email' => 'email'])->passes() ? $email : null;
    }

    /**
     * Trimmed, or null when blank. The schema has capped its length.
     */
    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
