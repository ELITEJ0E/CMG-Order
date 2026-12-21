<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\CdpEventStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An event owed to Genie's CDP, kept until the CDP answers for it
 * (App\Cdp\EventDelivery). `payload` is the event exactly as sent.
 */
#[Fillable([
    'event_id', 'order_id', 'tenant_id', 'event_type', 'payload', 'status', 'attempts', 'last_error', 'next_attempt_at', 'sent_at',
])]
class CdpEvent extends Model
{
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => CdpEventStatus::class,
            'attempts' => 'integer',
            'last_error' => 'array',
            'next_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }
}
