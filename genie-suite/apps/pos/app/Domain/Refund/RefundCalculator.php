<?php

declare(strict_types=1);

namespace App\Domain\Refund;

use App\Domain\Bill\Bill;
use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Payment\Payment;
use App\Domain\Split\Check;
use App\Domain\Split\LineShare;
use App\Domain\Split\SplitCalculator;

/**
 * The server's working of a refund (B8): its share of the bill, and how its total goes back to the order's payments.
 * The rules the shared cases hold (resources/contracts/sync/cases/refunds.json), on the server and in the Android
 * app's copy alike.
 */
final class RefundCalculator
{
    private const string REFUNDED = 'refunded';

    private const string KEPT = 'kept';

    /**
     * A refund's figures: the share of the bill of every unit refunded with it, less the share of the units refunded
     * before it. A share is B2's split by item (`SplitCalculator::byItem`) into a check of the refunded units and one
     * of the kept, each line weighted by its units, so a refund carries its lines' discounts and its share of the
     * service charge and SST by largest remainder, as a split check would. With every unit refunded the share is the
     * bill as the customer paid it (`$sold`), and with none it is zero: so an order's refunds add up to its bill
     * exactly, however it is refunded in parts.
     *
     * @param  Bill  $bill  the server's working of the order's lines and discounts
     * @param  BillTotals  $sold  the order's bill as the device sold it
     * @param  array<string, int>  $quantities  each charged line's units, by line ID
     * @param  array<string, int>  $before  the units of each line refunded before this refund
     * @param  array<string, int>  $after  the units of each line refunded with this refund included
     */
    public static function sale(Bill $bill, BillTotals $sold, array $quantities, array $before, array $after): BillTotals
    {
        $through = self::share($bill, $sold, $quantities, $after)->toArray();
        $earlier = self::share($bill, $sold, $quantities, $before)->toArray();

        return BillTotals::fromArray(array_combine(BillTotals::FIELDS, array_map(
            fn (string $field) => $through[$field] - $earlier[$field],
            BillTotals::FIELDS,
        )));
    }

    /**
     * How a refund's total goes back: to the cash payments first, then to the others, each group in the order they
     * were taken, each payment at most what it has not yet paid back. A whole refund so gives each payment back what
     * it paid; a part refund goes back in cash where it can, at the till at once, with no card refund to settle.
     * Payments given nothing are left out.
     *
     * @param  list<Payment>  $payments  the order's payments, in the order taken
     * @param  array<string, Money>  $left  what each payment has not yet paid back, by payment ID
     * @return array<string, Money> the amount for each payment, by payment ID, in the order paid back
     */
    public static function tenders(Money $total, array $payments, array $left): array
    {
        $cashFirst = [
            ...array_filter($payments, fn (Payment $payment) => $payment->tender->isCash()),
            ...array_filter($payments, fn (Payment $payment) => ! $payment->tender->isCash()),
        ];

        $amounts = [];
        $owed = $total;
        foreach ($cashFirst as $payment) {
            if (! $owed->isPositive()) {
                break;
            }

            $amount = $owed->min($left[$payment->id] ?? $payment->amount);
            if ($amount->isPositive()) {
                $amounts[$payment->id] = $amount;
                $owed = $owed->subtract($amount);
            }
        }

        return $amounts;
    }

    /**
     * The `refunded` check's figures for the units refunded.
     *
     * @param  array<string, int>  $quantities
     * @param  array<string, int>  $refunded
     */
    private static function share(Bill $bill, BillTotals $sold, array $quantities, array $refunded): BillTotals
    {
        $units = array_sum($quantities);
        $refundedUnits = array_sum(array_map(fn (string $lineId) => $refunded[$lineId] ?? 0, array_keys($quantities)));

        if ($refundedUnits === 0) {
            return BillTotals::zero();
        }
        if ($refundedUnits === $units) {
            return $sold;
        }

        $shares = [];
        foreach ($bill->lines as $line) {
            $quantity = $quantities[$line->lineId];
            $back = $refunded[$line->lineId] ?? 0;

            if ($back > 0) {
                $shares[] = new LineShare($line->lineId, self::REFUNDED, $back);
            }
            if ($quantity - $back > 0) {
                $shares[] = new LineShare($line->lineId, self::KEPT, $quantity - $back);
            }
        }

        $check = SplitCalculator::byItem($bill, [self::REFUNDED, self::KEPT], $shares)[0];

        return self::totals($check);
    }

    private static function totals(Check $check): BillTotals
    {
        return new BillTotals($check->gross, $check->discount, $check->net, $check->serviceCharge, $check->tax, $check->total);
    }
}
