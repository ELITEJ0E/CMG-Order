<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A Member moved from one tier to another. Rows are only ever added.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property string|null $from_tier
 * @property string $to_tier
 * @property TierChangeReason $reason
 * @property int|null $user_id for reason `staff`: who changed it
 * @property string|null $note for reason `staff`: why
 * @property Carbon $recorded_at
 */
class TierChange extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'member_tier_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reason' => TierChangeReason::class,
            'recorded_at' => 'datetime',
        ];
    }
}
