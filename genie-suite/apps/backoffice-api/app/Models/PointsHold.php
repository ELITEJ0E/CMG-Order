<?php

declare(strict_types=1);

namespace App\Models;

use App\Cdp\PointsHoldStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Points Genie's CDP holds on a mini program order (one reservation), until the
 * order's OrderCompleted spends them or they are released (App\Orders\OrderPoints).
 * Money is in sen.
 */
#[Fillable([
    'business_id', 'order_id', 'order_uuid', 'tenant_id', 'member_id', 'reservation_id', 'points', 'discount', 'amount_due',
    'held_until', 'status', 'release_reason', 'attempts', 'last_error', 'next_attempt_at', 'released_at',
])]
class PointsHold extends Model
{
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'discount' => 'integer',
            'amount_due' => 'integer',
            'held_until' => 'immutable_datetime',
            'status' => PointsHoldStatus::class,
            'attempts' => 'integer',
            'last_error' => 'array',
            'next_attempt_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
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
