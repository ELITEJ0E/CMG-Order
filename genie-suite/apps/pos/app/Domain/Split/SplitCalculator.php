<?php

declare(strict_types=1);

namespace App\Domain\Split;

use App\Domain\Bill\Bill;
use App\Domain\Money\Money;

/**
 * Splits a bill three ways: equally, by amount, or by item into checks. Every split adds up to exactly what it
 * splits. Each part paid in cash is rounded to 5 sen on its own (`CashRounding`), when it is paid.
 */
final class SplitCalculator
{
    public const int MIN_PARTS = 2;

    public const int MAX_EQUAL_PARTS = 6;

    /**
     * `$parts` equal parts of `$total`: each the even share rounded down to the sen, the last taking the sen left.
     *
     * @return list<Money>
     */
    public static function equally(Money $total, int $parts): array
    {
        if ($parts < self::MIN_PARTS || $parts > self::MAX_EQUAL_PARTS) {
            throw InvalidSplit::because(SplitError::PartsOutOfRange, 'Split equally takes '.self::MIN_PARTS.' to '.self::MAX_EQUAL_PARTS." parts, got {$parts}.");
        }
        $total->assertNotNegative('A total to split');

        $each = Money::sen(intdiv($total->sen, $parts));
        $split = array_fill(0, $parts - 1, $each);
        $split[] = $total->subtract($each->multiply($parts - 1));

        return $split;
    }

    /**
     * The parts typed by amount, once they are checked: each above zero, together exactly the total.
     *
     * @param  list<Money>  $amounts
     * @return list<Money>
     */
    public static function byAmount(Money $total, array $amounts): array
    {
        if (count($amounts) < self::MIN_PARTS) {
            throw InvalidSplit::because(SplitError::PartsOutOfRange, 'A split by amount has at least '.self::MIN_PARTS.' parts, got '.count($amounts).'.');
        }

        foreach ($amounts as $amount) {
            if (! $amount->isPositive()) {
                throw InvalidSplit::because(SplitError::AmountNotPositive, "Each part is more than zero, got {$amount->sen} sen.");
            }
        }

        $sum = Money::sum($amounts);
        if (! $sum->equals($total)) {
            throw InvalidSplit::because(SplitError::AmountsMismatch, "The parts add up to {$sum->sen} sen, not the total of {$total->sen} sen.");
        }

        return array_values($amounts);
    }

    /**
     * The bill split into checks by its lines. Each line's discount and net go to its checks by their shares' weights
     * (largest remainder), so an item discount follows its item and a bill discount is shared in proportion to each
     * check's subtotal. The bill's service charge is then shared by each check's service-charged net, and its tax by
     * each check's taxed net plus its service charge, again by largest remainder: each check's charge and tax are
     * within a sen of its own rate times its own base, and the checks add up to the bill's service charge, tax and
     * total exactly.
     *
     * @param  list<string>  $checkIds  in the order the checks are shown
     * @param  list<LineShare>  $shares
     * @return list<Check>
     */
    public static function byItem(Bill $bill, array $checkIds, array $shares): array
    {
        $weights = self::weightsByLine($bill, $checkIds, $shares);

        $empty = array_fill_keys($checkIds, Money::zero());
        $lines = array_fill_keys($checkIds, []);
        $gross = $discount = $net = $serviceChargeBase = $taxBase = $empty;

        foreach ($bill->lines as $line) {
            $lineWeights = $weights[$line->lineId];
            $discounts = $line->discount->allocate($lineWeights);
            $nets = $line->net->allocate($lineWeights);

            foreach ($lineWeights as $checkId => $weight) {
                if ($weight === 0) {
                    continue;
                }

                // A numeric check id ("1") comes back from an array key as an int.
                $checkId = (string) $checkId;
                $share = new CheckLine($line->lineId, $discounts[$checkId]->add($nets[$checkId]), $discounts[$checkId], $nets[$checkId]);
                $lines[$checkId][] = $share;
                $gross[$checkId] = $gross[$checkId]->add($share->gross);
                $discount[$checkId] = $discount[$checkId]->add($share->discount);
                $net[$checkId] = $net[$checkId]->add($share->net);
                if ($line->serviceCharged) {
                    $serviceChargeBase[$checkId] = $serviceChargeBase[$checkId]->add($share->net);
                }
                if ($line->taxed) {
                    $taxBase[$checkId] = $taxBase[$checkId]->add($share->net);
                }
            }
        }

        $serviceCharges = $bill->serviceCharge->allocate(array_map(fn (Money $base) => $base->sen, $serviceChargeBase));
        $taxes = $bill->tax->allocate(array_map(
            fn (Money $base, Money $serviceCharge) => $base->add($serviceCharge)->sen,
            $taxBase,
            $serviceCharges,
        ));
        $taxes = array_combine($checkIds, $taxes);

        return array_map(fn (string $checkId) => new Check(
            id: $checkId,
            lines: $lines[$checkId],
            gross: $gross[$checkId],
            discount: $discount[$checkId],
            net: $net[$checkId],
            serviceCharge: $serviceCharges[$checkId],
            tax: $taxes[$checkId],
            total: $net[$checkId]->add($serviceCharges[$checkId])->add($taxes[$checkId]),
        ), $checkIds);
    }

    /**
     * Each bill line's weights by check (every check named, in the checks' order, zero where it has no share),
     * once the shares are checked.
     *
     * @param  list<string>  $checkIds
     * @param  list<LineShare>  $shares
     * @return array<string, array<string, int>>
     */
    private static function weightsByLine(Bill $bill, array $checkIds, array $shares): array
    {
        if (count($checkIds) < self::MIN_PARTS) {
            throw InvalidSplit::because(SplitError::PartsOutOfRange, 'A split by item has at least '.self::MIN_PARTS.' checks, got '.count($checkIds).'.');
        }
        if (count(array_unique($checkIds)) !== count($checkIds)) {
            throw InvalidSplit::because(SplitError::DuplicateCheck, 'Each check is named once.');
        }

        $noShares = array_fill_keys($checkIds, 0);
        $weights = [];
        foreach ($bill->lines as $line) {
            $weights[$line->lineId] = $noShares;
        }

        $held = $noShares;
        foreach ($shares as $share) {
            if (! isset($weights[$share->lineId])) {
                throw InvalidSplit::because(SplitError::UnknownLine, "Line {$share->lineId} is not on the bill.");
            }
            if (! array_key_exists($share->checkId, $noShares)) {
                throw InvalidSplit::because(SplitError::UnknownCheck, "Check {$share->checkId} is not one of this split's checks.");
            }
            if ($share->weight < 1) {
                throw InvalidSplit::because(SplitError::InvalidShareWeight, "A share's weight is at least 1, got {$share->weight}.");
            }

            $weights[$share->lineId][$share->checkId] += $share->weight;
            $held[$share->checkId]++;
        }

        foreach ($weights as $lineId => $lineWeights) {
            if (array_sum($lineWeights) === 0) {
                throw InvalidSplit::because(SplitError::LineNotOnACheck, "Line {$lineId} is on no check.");
            }
        }
        foreach ($held as $checkId => $count) {
            if ($count === 0) {
                throw InvalidSplit::because(SplitError::EmptyCheck, "Check {$checkId} holds no line.");
            }
        }

        return $weights;
    }
}
