<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An order a consolidated e-invoice covers (B14c): written by App\Einvoice\Consolidations when it builds the month's
 * document, released (`released_at`) when that document is cancelled, so the order goes into the next build. An order
 * is in one unreleased row at most. Written with the query builder, as the table has a composite key; deleted with its
 * invoice.
 *
 * @property string $tax_invoice_id
 * @property int $tenant_id
 * @property string $order_id
 * @property Carbon|null $released_at
 */
final class ConsolidatedOrder extends Model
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
