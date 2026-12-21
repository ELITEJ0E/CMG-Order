<?php

namespace App\Models;

use App\Receipts\ReceiptEmailStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An email receipt asked for at the till (ReceiptRequested), and its address, kept only until the mail is sent or
 * has failed for good (PDPA): the address is encrypted at rest and never in the order's document, its change feed or
 * the stored command.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $order_id
 * @property string $command_id the ReceiptRequested that asked for it
 * @property string|null $payment_id the payment whose receipt it is (B10); null for the order's own
 * @property string|null $address null once sent or failed
 * @property ReceiptEmailStatus $status
 * @property Carbon|null $sent_at
 * @property Carbon|null $failed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Order $order
 */
final class ReceiptEmail extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $hidden = ['address'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'address' => 'encrypted',
            'status' => ReceiptEmailStatus::class,
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
