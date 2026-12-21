<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\CdpEventStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Portal-side view of an event an order owes Genie's CDP (`cdp_events`, owned by
 * the API, whose `cdp:deliver` sends it). `payload` is the event exactly as sent.
 * The portal never calls the CDP: it shows these rows, and records new ones.
 */
class CdpEvent extends Model
{
    public const COMPLETED = 'OrderCompleted';

    protected $table = 'cdp_events';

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
