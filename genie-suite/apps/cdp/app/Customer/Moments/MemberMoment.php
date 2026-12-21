<?php

namespace App\Customer\Moments;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * One Member Moment (slice 10, D12). Never changed once written.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property MomentKind $kind
 * @property Carbon $occurred_on
 * @property string|null $detail what it was about, where its kind needs it: the tier a `tier_up` reached (K8a)
 * @property Carbon $created_at
 */
class MemberMoment extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => MomentKind::class,
            'occurred_on' => 'date',
        ];
    }
}
