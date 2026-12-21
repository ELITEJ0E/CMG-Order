<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\OrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The order a Wallet is listed for, as far as the app knows it yet (slice 7, D11). Each part given is checked.
 */
final class WalletRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * @example OUT-12
             */
            'outlet_id' => ['nullable', 'string', 'max:100'],
            'order_type' => ['nullable', Rule::enum(OrderType::class)],
            /**
             * In sen: the bill before tax, after any points spent on it, for discount vouchers; what is left to pay
             * after tax, for cash vouchers.
             */
            'amount_due' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            /**
             * The bill's lines, for discounts on some menu items, and with each line's `qty` and `unit_price`, for a
             * line-level Voucher (`buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price`, `bundle`): without them,
             * its checks on the lines wait for the hold, and its `discount` is null.
             */
            'lines' => ['nullable', 'array', 'max:500'],
            ...HoldVoucherRequest::lineRules(),
            /** In sen, what POS promotions took off the bill. */
            'promotion_discount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    public function order(): Order
    {
        return new Order(
            $this->filled('outlet_id') ? $this->string('outlet_id')->toString() : null,
            $this->filled('order_type') ? OrderType::from($this->string('order_type')->toString()) : null,
            $this->filled('amount_due') ? $this->integer('amount_due') : null,
            HoldVoucherRequest::lines($this->input('lines')),
            $this->filled('promotion_discount') ? $this->integer('promotion_discount') : null,
        );
    }
}
