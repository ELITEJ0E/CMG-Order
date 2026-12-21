<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Customer\Messaging\SkipReason;
use App\Messaging\Whatsapp\WhatsappFailure;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One WhatsApp to one Member (K2b), with its status, why it failed, and what it cost once delivered.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $whatsapp_message_id
 * @property string|null $member_id
 * @property string|null $sent_to a test's phone, its last digits only
 * @property WhatsappDeliveryStatus $status
 * @property SkipReason|null $skip_reason
 * @property WhatsappFailure|null $failure_reason
 * @property string|null $failure
 * @property bool $handed_on to the send's next channel (ADR-046)
 * @property string|null $gateway
 * @property string|null $provider_message_id
 * @property string|null $rate sen, counted once delivered
 * @property Carbon $queued_at
 * @property Carbon|null $held_until
 * @property Carbon|null $claimed_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $failed_at
 * @property-read WhatsappMessage $message
 * @property-read Member|null $member
 */
class WhatsappDelivery extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => WhatsappDeliveryStatus::class,
            'skip_reason' => SkipReason::class,
            'failure_reason' => WhatsappFailure::class,
            'handed_on' => 'boolean',
            'queued_at' => 'datetime',
            'held_until' => 'datetime',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WhatsappMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
