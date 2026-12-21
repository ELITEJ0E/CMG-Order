<?php

namespace App\Customer\Push;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Customer\Messaging\SkipReason;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One push to one Member, on all their active phones (or one test to a Test Phone's Member), with its status (slice 9c, D10).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $push_message_id
 * @property string|null $member_id
 * @property string|null $sent_to
 * @property PushDeliveryStatus $status
 * @property SkipReason|null $skip_reason
 * @property int|null $devices
 * @property int|null $accepted
 * @property string|null $failure
 * @property bool $fallback_sms
 * @property Carbon $queued_at
 * @property Carbon|null $held_until
 * @property Carbon|null $claimed_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $failed_at
 */
class PushDelivery extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => PushDeliveryStatus::class,
            'skip_reason' => SkipReason::class,
            'devices' => 'integer',
            'accepted' => 'integer',
            'fallback_sms' => 'boolean',
            'queued_at' => 'datetime',
            'held_until' => 'datetime',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PushMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(PushMessage::class, 'push_message_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
