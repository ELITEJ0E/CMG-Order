<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One SMS to one Member (or one test to a staff phone), with its status and what it cost (slice 9, B5 and D8).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $sms_message_id
 * @property string|null $member_id
 * @property string|null $sent_to
 * @property SmsDeliveryStatus $status
 * @property SkipReason|null $skip_reason
 * @property string|null $gateway
 * @property string|null $provider_message_id
 * @property string|null $failure
 * @property int|null $parts
 * @property string|null $rate
 * @property Carbon $queued_at
 * @property Carbon|null $held_until
 * @property Carbon|null $claimed_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $failed_at
 */
class SmsDelivery extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SmsDeliveryStatus::class,
            'skip_reason' => SkipReason::class,
            'parts' => 'integer',
            'queued_at' => 'datetime',
            'held_until' => 'datetime',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SmsMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class, 'sms_message_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
