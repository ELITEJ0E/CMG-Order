<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A tier's reward given to a Member (HITL 40): the copy of the Voucher it put in their Wallet, once in its time. Rows
 * are only ever added.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property TierRewardKind $kind
 * @property string $period `change:{id}` of the tier change for up, the year for birthday, the month for monthly
 * @property string $tier the tier code it was given at
 * @property int $voucher_id
 * @property string $member_voucher_id
 * @property Carbon $given_at
 */
class TierReward extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'tier_rewards';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => TierRewardKind::class,
            'given_at' => 'datetime',
        ];
    }
}
