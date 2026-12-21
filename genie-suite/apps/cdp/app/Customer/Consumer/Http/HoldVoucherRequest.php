<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\OrderLine;
use App\Customer\Vouchers\OrderType;
use App\Customer\Vouchers\VoucherHolds;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Voucher a signed-in Member chooses to use on a mobile app order, whose bill is the app's backend's (slice 7).
 */
final class HoldVoucherRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The `sub` of the customer's Member Token. */
            'member_id' => ['required', 'uuid'],
            /**
             * A Voucher in the Member's Wallet: the CDP picks which of their copies of it to hold, or for a `direct`
             * one with no free copy, makes one.
             */
            'voucher_id' => ['required', 'integer', 'min:1'],
            /** The app's ID for the order, the same as its `OrderCompleted`'s `pos_order_id`. */
            'order_id' => ['required', 'uuid'],
            /**
             * @example OUT-12
             */
            'outlet_id' => ['required', 'string', 'max:100'],
            'order_type' => ['required', Rule::enum(OrderType::class)],
            /**
             * In sen. For a discount voucher: the order's bill before tax, after any points spent on it, which the
             * minimum spend is checked against and the discount cannot exceed. For a cash voucher: what is left to pay
             * after tax and the other payments, which it pays at most.
             */
            'amount_due' => ['required', 'integer', 'min:0', 'max:100000000'],
            /**
             * The bill's lines: required for a discount on some menu items, and for a line-level Voucher (`buy_1_free_1`,
             * `buy_x_get_y`, `free_item`, `member_price`, `bundle`), whose lines must each have `qty` and `unit_price`
             * too. The reservation answers what comes off each line by its `line_id`.
             */
            'lines' => ['nullable', 'array', 'max:500'],
            ...self::lineRules(),
            /**
             * In sen, what POS promotions took off the bill: a discount voucher may not go with a promotion, as the
             * Tenant's settings say.
             */
            'promotion_discount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            /**
             * Another use of the Voucher on the order: true keeps its holds there and adds one, on another copy, which
             * takes the next set of units from what they left. Only for a `stackable` line-level Voucher. Left out
             * (or false), holding the Voucher again on the order lets its holds there go and holds it once, as when the
             * order changed.
             */
            'another_use' => ['nullable', 'boolean'],
            /**
             * Until when to hold the Voucher, at most 72 hours ahead. Two hours from now when left out.
             */
            'hold_until' => ['nullable', 'date', 'after:now', 'before_or_equal:'.now()->addHours(VoucherHolds::MAX_HOLD_HOURS)->toIso8601String()],
        ];
    }

    public function order(): Order
    {
        return new Order(
            $this->string('outlet_id')->toString(),
            OrderType::from($this->string('order_type')->toString()),
            $this->integer('amount_due'),
            self::lines($this->input('lines')),
            $this->filled('promotion_discount') ? $this->integer('promotion_discount') : null,
        );
    }

    /**
     * The rules of each of the order's lines, the Wallet's as a hold's.
     *
     * @return array<string, mixed>
     */
    public static function lineRules(): array
    {
        return [
            /** The app's key for the line, unique on the order: the answer per line names it. */
            'lines.*.line_id' => ['required', 'string', 'max:100', 'distinct'],
            'lines.*.item_id' => ['required', 'string', 'max:100'],
            /** The units on the line. A line-level Voucher needs it. */
            'lines.*.qty' => ['nullable', 'integer', 'min:1', 'max:1000'],
            /** In sen, one unit's price before promotions. A line-level Voucher needs it. */
            'lines.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            /** In sen, what the line costs: its units at their price, after promotions. */
            'lines.*.net' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * @return list<OrderLine>|null
     */
    public static function lines(mixed $lines): ?array
    {
        return is_array($lines)
            ? array_values(array_map(fn (array $line): OrderLine => new OrderLine(
                (string) $line['line_id'],
                (string) $line['item_id'],
                (int) $line['net'],
                isset($line['qty']) ? (int) $line['qty'] : null,
                isset($line['unit_price']) ? (int) $line['unit_price'] : null,
            ), $lines))
            : null;
    }

    public function holdUntil(): ?CarbonImmutable
    {
        return $this->filled('hold_until') ? CarbonImmutable::parse($this->string('hold_until')->toString())->utc() : null;
    }
}
