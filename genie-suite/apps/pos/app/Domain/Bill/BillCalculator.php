<?php

declare(strict_types=1);

namespace App\Domain\Bill;

use App\Domain\Money\Money;
use App\Domain\Order\Discount;
use App\Domain\Order\DiscountAppliedTwice;
use App\Domain\Order\DiscountNotEligible;
use App\Domain\Order\Line;
use App\Domain\Order\OrderType;
use App\Domain\Order\TooManyBillDiscounts;

/**
 * Works out an order's bill in ADR-041's order, in whole sen:
 *
 * 1. gross = Σ unit price × quantity, over the lines not voided;
 * 2. item discounts, each off one unit of its line; then the one bill discount, on what is left, shared over the
 *    lines in proportion to what each has left (largest remainder), so every line has its discount and its net;
 * 3. service charge = rate × the net of the lines it applies to (table service, and not takeaway);
 * 4. tax = rate × (the net of the lines it applies to + the service charge);
 * 5. total = net + service charge + tax.
 *
 * Each percentage is rounded half-up once, on the bill's figure, never per line. A CDP discount voucher (C3) would
 * come off after the POS discounts, as its own `voucher_discount`, shared over the lines the same way.
 */
final readonly class BillCalculator
{
    public function __construct(private Charges $charges) {}

    /**
     * @param  list<Line>  $lines
     * @param  list<Discount>  $discounts
     */
    public function calculate(OrderType $orderType, array $lines, array $discounts = []): Bill
    {
        $this->assertDiscountsAllowed($discounts);

        $charged = array_values(array_filter($lines, fn (Line $line) => $line->status->isCharged()));
        $lineDiscounts = array_map(fn () => Money::zero(), $charged);
        $applied = [];

        // A line pinned to one of the order's discounts is taken by it; an unpinned item discount takes a line of its
        // category that no other item discount has.
        $onOrder = array_map(fn (Discount $discount) => $discount->id, $discounts);
        $taken = array_keys(array_filter($charged, fn (Line $line) => in_array($line->discountId, $onOrder, true)));

        foreach ($discounts as $discount) {
            if ($discount->isBillLevel()) {
                continue;
            }

            $index = $this->targetLine($discount, $charged, $taken);
            if ($index === null) {
                $applied[$discount->id] = new AppliedDiscount($discount->id, Money::zero());

                continue;
            }
            $taken[] = $index;

            $line = $charged[$index];
            $left = $line->gross()->subtract($lineDiscounts[$index]);
            $value = $discount->valueOn($line->unitPrice)->min($left);
            $lineDiscounts[$index] = $lineDiscounts[$index]->add($value);
            $applied[$discount->id] = new AppliedDiscount($discount->id, $value, $line->id);
        }

        foreach ($discounts as $discount) {
            if (! $discount->isBillLevel()) {
                continue;
            }

            $left = array_map(fn (Line $line, Money $discounted) => $line->gross()->subtract($discounted)->sen, $charged, $lineDiscounts);
            $value = $discount->valueOn(Money::sen(array_sum($left)));
            if ($charged !== []) {
                foreach ($value->allocate($left) as $index => $share) {
                    $lineDiscounts[$index] = $lineDiscounts[$index]->add($share);
                }
            }
            $applied[$discount->id] = new AppliedDiscount($discount->id, $value);
        }

        $billLines = [];
        foreach ($charged as $index => $line) {
            $takeaway = $orderType->isTakeaway($line);
            $billLines[] = new BillLine(
                lineId: $line->id,
                gross: $line->gross(),
                discount: $lineDiscounts[$index],
                net: $line->gross()->subtract($lineDiscounts[$index]),
                serviceCharged: $orderType->hasTableService() && (! $takeaway || $this->charges->serviceChargeOnTakeaway),
                taxed: ! $takeaway || $this->charges->taxOnTakeaway,
            );
        }

        $serviceCharge = $this->netOf($billLines, fn (BillLine $line) => $line->serviceCharged)
            ->applyRate($this->charges->serviceChargeRate);
        $tax = $this->netOf($billLines, fn (BillLine $line) => $line->taxed)
            ->add($serviceCharge)
            ->applyRate($this->charges->taxRate);
        $net = $this->netOf($billLines, fn () => true);

        return new Bill(
            lines: $billLines,
            discounts: array_map(fn (Discount $discount) => $applied[$discount->id], $discounts),
            gross: Money::sum(array_map(fn (BillLine $line) => $line->gross, $billLines)),
            discount: Money::sum(array_map(fn (BillLine $line) => $line->discount, $billLines)),
            net: $net,
            serviceCharge: $serviceCharge,
            tax: $tax,
            total: $net->add($serviceCharge)->add($tax),
        );
    }

    /** @param  list<Discount>  $discounts */
    private function assertDiscountsAllowed(array $discounts): void
    {
        $seen = [];
        $billLevel = [];
        foreach ($discounts as $discount) {
            if (isset($seen[$discount->id])) {
                throw DiscountAppliedTwice::of($discount->id);
            }
            $seen[$discount->id] = true;

            if ($discount->isBillLevel()) {
                $billLevel[] = $discount->id;
            }
        }

        if (count($billLevel) > 1) {
            throw TooManyBillDiscounts::of($billLevel);
        }
    }

    /**
     * The line an item discount comes off: the line pinned to it, which must be of its category; otherwise the first
     * line of its category not yet taken. Null when there is none: the discount takes nothing, and stays on the order
     * for when a line of its category comes.
     *
     * @param  list<Line>  $lines
     * @param  list<int>  $taken
     */
    private function targetLine(Discount $discount, array $lines, array $taken): ?int
    {
        foreach ($lines as $index => $line) {
            if ($line->discountId === $discount->id) {
                if ($line->categoryId !== $discount->categoryId) {
                    throw DiscountNotEligible::forLine($discount, $line);
                }

                return $index;
            }
        }

        foreach ($lines as $index => $line) {
            if ($line->categoryId === $discount->categoryId && ! in_array($index, $taken, true)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  list<BillLine>  $lines
     * @param  callable(BillLine): bool  $applies
     */
    private function netOf(array $lines, callable $applies): Money
    {
        return Money::sum(array_map(fn (BillLine $line) => $line->net, array_values(array_filter($lines, $applies))));
    }
}
