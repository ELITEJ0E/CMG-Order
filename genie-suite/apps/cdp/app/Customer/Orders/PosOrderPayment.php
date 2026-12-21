<?php

namespace App\Customer\Orders;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;

/**
 * An Order Payment: one of the payments of a POS Order's latest completion, as sent (POS contract §4.2, v0.8). A
 * newer version replaces them; the earlier ones stay in their POS events. The CDP records them only: it does not
 * check that they add up to what the order collected, and a `loyalty` payment spends no points. A `cash_voucher`
 * payment is a CDP cash voucher, and names the reservation that held it (ADR-041, v0.9). No personal data.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $pos_order_id
 * @property int $order_version the order version it came with, so the warehouse keeps the current version's
 * @property int $position from 1, the payment's place in the order
 * @property PaymentMethod $method
 * @property string|null $provider as sent, null when it has none
 * @property int $amount in sen
 * @property string|null $reservation_id a cash voucher's, and only a cash voucher's
 */
class PosOrderPayment extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_version' => 'integer',
            'position' => 'integer',
            'method' => PaymentMethod::class,
            'amount' => 'integer',
        ];
    }
}
