<?php

namespace App\Customer\Referrals;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * An invite the app says a Member sent from Refer a Friend (D5): counted only, for Invites Sent. Who it went to is not
 * the CDP's to keep: the friend has not agreed to anything.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property string|null $channel how the app shared it: `whatsapp`, `sms`, `copy` or `other`
 * @property Carbon $sent_on the Malaysian day it was sent
 * @property Carbon $sent_at
 */
class ReferralInvite extends CustomerModel
{
    use BelongsToTenant;

    public const array CHANNELS = ['whatsapp', 'sms', 'copy', 'other'];

    public $timestamps = false;

    protected $table = 'referral_invites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_on' => 'date', 'sent_at' => 'datetime'];
    }
}
