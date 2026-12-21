<?php

namespace App\Models;

use App\Outbox\OutboxStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An event for the CDP (B11), queued in the same transaction as the order it tells of (App\Cdp\CdpOutbox) and sent by
 * App\Cdp\DeliverCdpEvents. Its payload holds no personal data: a capture is merged in only when it is sent. Kept 30
 * days once delivered or rejected.
 *
 * @property int $id the delivery order
 * @property int $tenant_id
 * @property string $event_id
 * @property string $event_type OrderCompleted, OrderRefunded
 * @property string $order_id
 * @property int $order_version
 * @property string|null $refund_id
 * @property Carbon $occurred_at
 * @property array<string, mixed> $payload the event's data
 * @property string|null $fingerprint
 * @property OutboxStatus $status
 * @property int $attempts
 * @property Carbon $next_attempt_at
 * @property Carbon $give_up_at 7 days after it was queued, or put back by `pos:cdp-outbox-retry`
 * @property string|null $last_error
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at when it was queued
 * @property Carbon $updated_at
 */
final class CdpOutboxRow extends Model
{
    use BelongsToTenant, MassPrunable;

    public const KEEP_DAYS = 30;

    protected $table = 'cdp_outbox';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'order_version' => 'integer',
            'occurred_at' => 'datetime',
            'payload' => 'array',
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'give_up_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')
            ->whereIn('status', [OutboxStatus::Delivered, OutboxStatus::Rejected])
            ->where('updated_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
