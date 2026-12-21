<?php

namespace App\Customer\Referrals;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * The Tenant's referral rules as staff last saved them (D5), one row. Read them as ReferralTerms; the Change Log keeps
 * each change.
 *
 * @property int $id
 * @property int $tenant_id
 * @property bool $enabled
 * @property string|null $min_tier
 * @property int $min_order
 * @property int|null $within_days
 * @property array{kind: string, voucher_id: int|null, points: int|null}|null $referrer_reward
 * @property array{kind: string, voucher_id: int|null, points: int|null}|null $member_reward
 * @property int $yearly_cap
 * @property list<string> $checks
 * @property int $user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ReferralRules extends CustomerModel
{
    use BelongsToTenant;

    protected $table = 'referral_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'min_order' => 'integer',
            'within_days' => 'integer',
            'referrer_reward' => 'array',
            'member_reward' => 'array',
            'yearly_cap' => 'integer',
            'checks' => 'array',
        ];
    }
}
