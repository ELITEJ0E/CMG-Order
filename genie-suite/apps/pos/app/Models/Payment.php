<?php

namespace App\Models;

use App\Domain\Payment\Tender;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A payment on an order as the device took it, projected from the order's document (App\Sync\OrderStore) for the
 * drawer and reports. Final once taken: rows are only added; a refund (B8) is its own record.
 *
 * @property string $order_id
 * @property string $id unique within its order (UUIDv7, made by the device)
 * @property int $tenant_id
 * @property Tender $tender
 * @property int $amount sen of the bill it settles
 * @property int $rounding cash's 5-sen rounding on the amount
 * @property int|null $received cash received
 * @property int|null $change cash given back
 * @property bool $offline taken with the terminal or the provider unreachable
 * @property string|null $reason why it was taken offline
 * @property string|null $provider the card type or e-wallet: a tender option's code (B4b), or free text from before
 * @property string|null $provider_name the tender option's name as the till showed it
 * @property string|null $approval_code
 * @property string|null $trace_number
 * @property string|null $reference
 * @property string $staff_id
 * @property Carbon $taken_at
 * @property Carbon $business_date the business day it was taken on
 * @property string $counter_id the counter of the device that took it
 * @property string|null $drawer_session_id the drawer session cash went in
 * @property int $change_number the number of the outlet's change that took it: which Z-report counts it
 * @property string|null $part_id the split part it pays (B10)
 * @property string|null $receipt_token its own e-receipt, /r/{token} (B10): unique across Tenants
 */
final class Payment extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    /** Keyed by (order_id, id): written only by App\Sync\OrderStore. */
    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'tender' => Tender::class,
            'amount' => 'integer',
            'rounding' => 'integer',
            'received' => 'integer',
            'change' => 'integer',
            'offline' => 'boolean',
            'taken_at' => 'datetime',
            'business_date' => 'date',
            'change_number' => 'integer',
        ];
    }
}
