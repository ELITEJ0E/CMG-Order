<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A saved version of the loyalty programme that will never start (HITL 39): staff cancelled it while it waited, or a
 * later save took its place. Rows are only ever added, as versions are.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $version
 * @property int $user_id
 * @property int|null $replaced_by the version whose save cancelled it; null when cancelled on its own
 * @property Carbon $cancelled_at
 */
class ProgrammeCancellation extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'loyalty_programme_cancellations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'replaced_by' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }
}
