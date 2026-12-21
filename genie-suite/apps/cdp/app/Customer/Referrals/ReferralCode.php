<?php

namespace App\Customer\Referrals;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A Member's own referral code (D5), made the first time the app asks for it and kept: the one they share.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property string $code eight characters, no 0, O, 1, I or L, so it reads aloud and types without mistakes
 * @property Carbon $created_at
 */
class ReferralCode extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'referral_codes';

    protected $guarded = ['id'];
}
