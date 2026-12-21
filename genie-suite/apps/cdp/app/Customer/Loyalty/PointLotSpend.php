<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;

/**
 * What one Points Ledger entry took from one lot, or gave back to it (slice 06b, D7): a spend, a take-back, an
 * adjustment or an expiry takes; a give-back returns, as a negative amount. For each lot, its `points` are the sum of
 * these and its `remaining`. Written only by the Points Ledger, and never changed.
 *
 * @property int $tenant_id
 * @property int $point_entry_id
 * @property int $point_lot_id
 * @property int $points
 * @property bool $inferred rebuilt by replaying the ledger, for an entry posted before slice 06b (D8)
 */
class PointLotSpend extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'inferred' => 'boolean',
        ];
    }
}
