<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Order\SoldOption;
use App\Domain\Payment\Tender;
use App\Domain\Refund\RefundPart;
use App\Domain\Sync\PayloadReader;

/**
 * The parts several order commands share, read from their payloads: the bill the device showed, a line's options as
 * sold, a refund's parts, and the limits on them.
 */
final class Read
{
    public const MAX_QUANTITY = 999;

    public const MAX_OPTIONS = 50;

    public const MAX_OPTION_QUANTITY = 99;

    public const MAX_LINE_NOTE = 200;

    public const MAX_ORDER_NOTE = 500;

    /** The most guests at a table (B9). */
    public const MAX_GUESTS = 99;

    /** The most lines one command names (a round, a takeaway flip, a removal). */
    public const MAX_LINE_IDS = 100;

    /** The device's bill after the command: each figure in sen. Read whole, or not at all when it has problems. */
    public static function bill(PayloadReader $payload): BillTotals
    {
        $bill = $payload->object('bill');
        $figures = array_map(fn (string $field) => $bill?->sen($field) ?? 0, array_combine(BillTotals::FIELDS, BillTotals::FIELDS));

        return BillTotals::fromArray($figures);
    }

    /**
     * A refund's parts (`payments`): each against a payment of the order, named once.
     *
     * @return list<RefundPart>
     */
    public static function refundParts(PayloadReader $payload, int $max): array
    {
        $parts = [];

        foreach ($payload->objects('payments', 1, $max) as $index => $reader) {
            $part = self::refundPart($reader);
            if (in_array($part->paymentId, array_map(fn (RefundPart $each) => $each->paymentId, $parts), true)) {
                $payload->problem("payments.{$index}.payment_id", 'is listed twice: one part for each payment');
            }
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * A part of a refund paid back against one payment: `payment_id`, `tender`, `amount` and `rounding`, the fields of
     * `$reader`'s object. Only cash is rounded.
     */
    public static function refundPart(PayloadReader $reader): RefundPart
    {
        $paymentId = $reader->uuid7('payment_id');
        $tender = Tender::from($reader->oneOf('tender', Tender::values()));
        $amount = $reader->int('amount', 1, 1_000_000_000);
        $rounding = $reader->int('rounding', -2, 2);

        if (! $tender->isCash() && $rounding !== 0) {
            $reader->problem('rounding', 'only cash is rounded: must be 0');
        }

        return new RefundPart($paymentId, $tender, Money::sen($amount), Money::sen($rounding));
    }

    /**
     * A line's options as sold, each group and option at most once.
     *
     * @return list<SoldOption>
     */
    public static function options(PayloadReader $line): array
    {
        $options = [];
        $seen = [];

        foreach ($line->objects('options', 0, self::MAX_OPTIONS) as $index => $option) {
            $groupId = $option->uuid('group_id');
            $optionId = $option->uuid('option_id');
            $name = $option->string('name', 100, 1);
            $price = $option->sen('price');
            $quantity = $option->int('quantity', 1, self::MAX_OPTION_QUANTITY);

            if (isset($seen["{$groupId} {$optionId}"])) {
                $line->problem("options.{$index}", 'repeats an option: give it once, with its quantity');
            }
            $seen["{$groupId} {$optionId}"] = true;
            $options[] = new SoldOption($groupId, $optionId, $name, Money::sen($price), max(1, $quantity));
        }

        return $options;
    }
}
