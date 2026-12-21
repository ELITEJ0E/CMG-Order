<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sale refund a consolidated refund note covers (B14c): written by App\Einvoice\Consolidations with the month's
 * notes. A refund is in one unreleased row at most; `released_at` is for a note cancelled, which B14c does not do (an
 * invoice with notes is not cancelled). Written with the query builder, as the table has a composite key; deleted with
 * its note.
 *
 * @property string $tax_invoice_id
 * @property int $tenant_id
 * @property string $order_id
 * @property string $refund_id
 * @property Carbon|null $released_at
 */
final class ConsolidatedRefund extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<TaxInvoice, $this> */
    public function taxInvoice(): BelongsTo
    {
        return $this->belongsTo(TaxInvoice::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
