<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * One alert that a Voucher reached its cap (ADR-041): at most one per Voucher per Malaysian day.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $voucher_id
 * @property Carbon $alerted_on
 * @property int $skipped the Members the Automation left out when it was sent
 * @property Carbon $created_at
 */
class VoucherCapAlert extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['alerted_on' => 'date', 'created_at' => 'datetime'];
    }
}
