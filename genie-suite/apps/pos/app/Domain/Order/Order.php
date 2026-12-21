<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Kitchen\KitchenStatus;
use App\Domain\Money\Money;
use App\Domain\Payment\Payment;
use App\Domain\Receipt\ReceiptRequest;
use App\Domain\Refund\Refund;
use App\Domain\Sync\Flag;
use DateTimeImmutable;
use LogicException;

/**
 * An order as the commands left it (OrderReducer): the same on the device that made it, on the server, and on every
 * other device of the outlet once it has read the change feed. Its document form is OrderDocument.
 *
 * - The order is named by the ID its device made, and numbered by the device's counter (OrderNumber) within the
 *   business day it was opened on (`businessDate`, B7). `closedBusinessDate` is the day it was completed, cancelled
 *   or voided on: the day whose Z-report counts it.
 * - `bill` is the device's: what the ticket showed and the customer paid. `serverBill` is the server's working of the
 *   same lines with the outlet's charges, to check it; a difference is flagged, never put right.
 * - `discounts` are the catalogue discounts applied to it, as sold (B6); an item discount pinned to a line is also on
 *   the line (`OrderLine::$discountId`).
 * - `payments` are final once taken (B6): while the order holds one (`holdsPayment()`: a payment with something left
 *   after its refunds), the lines, the discounts and the split no longer change. A payment paid back in whole at the
 *   checkout (B10) no longer holds it.
 * - `split` is the bill split (B10): its mode and its parts, each part's amount fixed when it was set. It changes until
 *   the order holds a payment, then it is locked as the lines are; any change to the bill drops it. A payment may name
 *   its part (`Payment::$partId`).
 * - `member` is the member it earns for (B11), linked or captured by command, or null: never a phone, a name or an
 *   email. It may be linked after payment until the order's closing business day closes.
 * - `taxInvoice` is the full tax invoice asked for on it (B14a): the request only, one per order, never the buyer. The
 *   server numbers and submits the invoice; its state is the feed's `tax_invoice` record, not part of the order.
 * - `trainingSessionId` names the training session a practice order was rung in (B15). Practice orders stay on the
 *   tablet, which keeps them in the same shape (B15r): on the server it is always null, and `OrderStore::save` refuses
 *   to keep an order that has one.
 * - `refunds` are what was paid back since, each final once made (B8): units of its lines with their share of the
 *   bill, or a payment it did not need or that was paid back at the checkout (B10). Each is filed under the business
 *   day it was made on.
 * - `cancelReason` and `voidReason` are the reason it was cancelled or voided (B8: an unpaid order the kitchen has).
 * - `receiptToken` names its e-receipt (`/r/{token}`), made by the device when it completed the order; a payment of a
 *   split order has its own (`Payment::$receiptToken`, B10). `receipts` are the receipts asked for since, of the order
 *   or of one of its payments.
 * - A dine-in order is at a table (B9): `tableId`, its `guests`, and when it was seated. Its lines go to the kitchen in
 *   `rounds`, which only append; a takeaway's too, sent with its payment (B12a). Each round has its kitchen status,
 *   moved forward by any device at the outlet; Ready serves its lines. `billPrintedAt` and `billPrintedBy` are the
 *   table's Bill state: set by Print bill, cleared by any change to the bill. The table's own state is derived, never
 *   stored: free with no open dine-in order on it, billed when every open order on it has its bill printed, seated
 *   otherwise.
 * - `mergedInto` is the order a merged-away order's lines and rounds went to (status `merged`).
 * - `flags` are what the till did that the server disagrees with; the commands were applied all the same.
 * - Times are the device's clock (`occurred_at`): opened, last held, closed (cancelled, voided or completed, by `closedBy`),
 *   and the last change. `revision` counts the commands applied to it.
 */
final readonly class Order
{
    /**
     * @param  list<OrderLine>  $lines
     * @param  list<OrderDiscount>  $discounts
     * @param  list<Payment>  $payments
     * @param  list<ReceiptRequest>  $receipts
     * @param  list<Refund>  $refunds
     * @param  list<Round>  $rounds
     * @param  list<Flag>  $flags
     */
    public function __construct(
        public string $id,
        public string $outletId,
        public string $counterId,
        public string $deviceId,
        public OrderType $type,
        public int $number,
        public string $displayNumber,
        public string $businessDate,
        public ?string $closedBusinessDate,
        public OrderStatus $status,
        public string $note,
        public array $lines,
        public array $discounts,
        public array $payments,
        public BillTotals $bill,
        public BillTotals $serverBill,
        public array $flags,
        public ?string $cancelReason,
        public ?string $voidReason,
        public ?string $receiptToken,
        public array $receipts,
        public array $refunds,
        public ?OrderSplit $split,
        public ?OrderMember $member,
        public ?OrderTaxInvoice $taxInvoice,
        public ?string $trainingSessionId,
        public ?string $tableId,
        public ?int $guests,
        public ?DateTimeImmutable $seatedAt,
        public array $rounds,
        public ?DateTimeImmutable $billPrintedAt,
        public ?string $billPrintedBy,
        public ?string $mergedInto,
        public string $openedBy,
        public DateTimeImmutable $openedAt,
        public ?DateTimeImmutable $heldAt,
        public ?DateTimeImmutable $closedAt,
        public ?string $closedBy,
        public DateTimeImmutable $changedAt,
        public int $revision,
    ) {}

    /** Whether it is a practice order of a training session (B15): never on the server (B15r). */
    public function isTraining(): bool
    {
        return $this->trainingSessionId !== null;
    }

    public function line(string $id): ?OrderLine
    {
        foreach ($this->lines as $line) {
            if ($line->id === $id) {
                return $line;
            }
        }

        return null;
    }

    public function round(string $id): ?Round
    {
        foreach ($this->rounds as $round) {
            if ($round->id === $id) {
                return $round;
            }
        }

        return null;
    }

    /**
     * Whether the kitchen still has some of it (B12a): a round not yet collected, on an order not cancelled, voided or
     * merged. A paid takeaway stays in the kitchen until its round is collected.
     */
    public function inKitchen(): bool
    {
        if (in_array($this->status, [OrderStatus::Cancelled, OrderStatus::Voided, OrderStatus::Merged], true)) {
            return false;
        }

        foreach ($this->rounds as $round) {
            if ($round->status !== KitchenStatus::Collected) {
                return true;
            }
        }

        return false;
    }

    public function discount(string $discountId): ?OrderDiscount
    {
        foreach ($this->discounts as $discount) {
            if ($discount->discountId === $discountId) {
                return $discount;
            }
        }

        return null;
    }

    public function payment(string $id): ?Payment
    {
        foreach ($this->payments as $payment) {
            if ($payment->id === $id) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * Whether the order holds money: a payment with something left after its refunds. While it does, its lines,
     * discounts and split are fixed (B6, B10); a payment paid back in whole at the checkout no longer holds it.
     */
    public function holdsPayment(): bool
    {
        foreach ($this->payments as $payment) {
            if ($this->leftToRefund($payment)->isPositive()) {
                return true;
            }
        }

        return false;
    }

    /** What the payments settle of the bill: their amounts, without cash rounding. */
    public function settled(): Money
    {
        return Money::sum(array_map(fn (Payment $payment) => $payment->amount, $this->payments));
    }

    /** What the money held settles: the payments' amounts less what was paid back of them, without cash rounding. */
    public function settledNet(): Money
    {
        return $this->settled()->subtract($this->refunded());
    }

    /** What the payments naming the split part have paid of it: their amounts, each less what it paid back. */
    public function partPaid(string $partId): Money
    {
        return Money::sum(array_map(
            fn (Payment $payment) => $this->leftToRefund($payment),
            array_filter($this->payments, fn (Payment $payment) => $payment->partId === $partId),
        ));
    }

    /** The cash rounding of the order's payments, added up. */
    public function rounding(): Money
    {
        return Money::sum(array_map(fn (Payment $payment) => $payment->rounding, $this->payments));
    }

    /** What changed hands: each payment's amount and its rounding. */
    public function collected(): Money
    {
        return Money::sum(array_map(fn (Payment $payment) => $payment->collected(), $this->payments));
    }

    public function refund(string $id): ?Refund
    {
        foreach ($this->refunds as $refund) {
            if ($refund->id === $id) {
                return $refund;
            }
        }

        return null;
    }

    /** The units of the line refunded so far. */
    public function refundedUnits(string $lineId): int
    {
        return array_sum(array_map(fn (Refund $refund) => $refund->quantityOf($lineId), $this->refunds));
    }

    /** What the payment has paid back so far: the sen of its amount, without cash rounding. */
    public function refundedFrom(string $paymentId): Money
    {
        return Money::sum(array_map(fn (Refund $refund) => $refund->amountFrom($paymentId), $this->refunds));
    }

    /** What the payment has not yet paid back, of its amount. */
    public function leftToRefund(Payment $payment): Money
    {
        return $payment->amount->subtract($this->refundedFrom($payment->id));
    }

    /** What the refunds paid back: their amounts and cash rounding. */
    public function paidBack(): Money
    {
        return Money::sum(array_map(fn (Refund $refund) => $refund->paidBack(), $this->refunds));
    }

    /** The sen of the order's money its refunds settled, without cash rounding. */
    public function refunded(): Money
    {
        return Money::sum(array_map(fn (Refund $refund) => $refund->amount(), $this->refunds));
    }

    /**
     * Whether an added line merges into a like unsent one. Not while the order holds a payment (B6) or has a split
     * (B10): they point at the bill as it was. (No line command is taken while it holds a payment anyway.)
     */
    public function mergesLines(): bool
    {
        return ! $this->holdsPayment() && $this->split === null;
    }

    /**
     * This order with the named properties changed, as `$order->with(status: OrderStatus::Held)`.
     */
    public function with(mixed ...$changes): self
    {
        $properties = get_object_vars($this);

        foreach ($changes as $name => $value) {
            if (! array_key_exists((string) $name, $properties)) {
                throw new LogicException("An order has no {$name}.");
            }
            $properties[$name] = $value;
        }

        return new self(...$properties);
    }
}
