<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\BillTotals;
use App\Domain\Order\DiscountLevel;
use App\Domain\Order\DiscountTerms;
use App\Domain\Sync\PayloadReader;

/**
 * A catalogue discount applied to an open order before payment, as the device's catalogue had it: its ID, code, name
 * and terms (a percentage with an optional cap, or a flat amount; off the bill, or off one item of a category), and
 * for an item discount the line it goes on (or null: the first line of its category no other item discount has). The
 * bill the device showed after.
 *
 * Its eligibility is checked against the server's catalogue now and flagged, never refused: the days it is offered on,
 * whether it is still active, its terms, and the manager's approval it needs (`requires_permission`), which comes in
 * the envelope's `approval`.
 */
final readonly class DiscountApplied implements OrderCommand
{
    public function __construct(
        public string $orderId,
        public string $discountId,
        public string $code,
        public string $name,
        public DiscountTerms $terms,
        public ?string $lineId,
        public BillTotals $bill,
    ) {}

    public static function type(): string
    {
        return 'DiscountApplied';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $discountId = $reader->uuid('discount_id');
        $code = $reader->string('code', 20, 1);
        $name = $reader->string('name', 100, 1);
        $level = DiscountLevel::from($reader->oneOf('level', array_map(fn (DiscountLevel $level) => $level->value, DiscountLevel::cases())));
        $percent = $reader->isNull('percent_bp') ? null : $reader->int('percent_bp', 1, 10_000);
        $amount = $reader->isNull('amount') ? null : $reader->sen('amount');
        $cap = $reader->isNull('cap') ? null : $reader->sen('cap');
        $categoryId = $reader->isNull('category_id') ? null : $reader->uuid('category_id');
        $lineId = $reader->isNull('line_id') ? null : $reader->uuid7('line_id');
        $bill = Read::bill($reader);

        if (($percent === null) === ($amount === null)) {
            $reader->problem('percent_bp', 'give a percentage or an amount, not both');
        }
        if ($cap !== null && $percent === null) {
            $reader->problem('cap', 'caps a percentage only: must be null');
        }
        if ($level === DiscountLevel::Item && $categoryId === null && $reader->has('category_id')) {
            $reader->problem('category_id', 'an item discount names its category');
        }
        if ($level === DiscountLevel::Bill && $categoryId !== null) {
            $reader->problem('category_id', 'a bill discount has no category: must be null');
        }
        if ($level === DiscountLevel::Bill && $lineId !== null) {
            $reader->problem('line_id', 'a bill discount goes on no line: must be null');
        }
        $reader->finish();

        $terms = new DiscountTerms(
            level: $level,
            rate: $percent === null ? null : Rate::basisPoints($percent),
            amount: $amount === null ? null : Money::sen($amount),
            cap: $cap === null ? null : Money::sen($cap),
            categoryId: $categoryId,
        );

        return new self($orderId, $discountId, $code, $name, $terms, $lineId, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}
