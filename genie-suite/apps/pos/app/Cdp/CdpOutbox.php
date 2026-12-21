<?php

namespace App\Cdp;

use App\Domain\Cdp\PosEvents;
use App\Domain\Order\Order;
use App\Domain\Order\OrderContext;
use App\Domain\Refund\RefundKind;
use App\Domain\Sync\CommandEnvelope;
use App\Models\CdpOutboxRow;
use App\Outbox\OutboxStatus;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The events for the CDP (B11), queued in the order's own transaction after each accepted command, for a Tenant with
 * the CDP: built from the order as the command left it, not from the command. A sold order whose `OrderCompleted`
 * data differs from the last one queued for it (its fingerprint) queues a new one, at the order's revision; each new
 * refund of its lines queues an `OrderRefunded`. So completion, a member linked later, or a payment paid back after
 * completion all re-send `OrderCompleted`, and a reprint sends nothing. No `OrderVoided`: the POS voids only unpaid
 * orders, which never reached the CDP.
 */
final class CdpOutbox
{
    public const GIVE_UP_DAYS = 7;

    public function __construct(private readonly MemberCaptures $captures) {}

    public function record(int $tenantId, ?Order $before, Order $after, CommandEnvelope $envelope, OrderContext $context): void
    {
        if (! $after->status->isSold() || ! $context->membersOffered()) {
            return;
        }

        $queued = false;
        $data = PosEvents::orderCompleted($after, $context->charges());
        $fingerprint = self::fingerprint($data);
        $last = CdpOutboxRow::query()->withoutGlobalScope('tenant')
            ->where(['tenant_id' => $tenantId, 'order_id' => $after->id, 'event_type' => 'OrderCompleted'])
            ->orderByDesc('id')
            ->value('fingerprint');

        if ($last !== $fingerprint) {
            $capture = $after->member?->captured === true ? $after->member->commandId : null;

            if ($capture !== null && $last !== null && $this->captures->find($tenantId, $after->id, $capture) === null) {
                // The CDP made the member from an earlier version and the capture is gone: a version with no member
                // would unlink them, so the CDP keeps the one it has.
                Log::warning('Not re-sending OrderCompleted: its capture was delivered and forgotten', ['order_id' => $after->id, 'order_version' => $after->revision]);
            } else {
                $this->queue($tenantId, 'OrderCompleted', $after, $envelope->occurredAt, $data, $fingerprint);
                $queued = true;
            }
        }

        foreach ($after->refunds as $refund) {
            if ($refund->kind === RefundKind::Sale && $before?->refund($refund->id) === null) {
                $this->queue($tenantId, 'OrderRefunded', $after, $refund->refundedAt, PosEvents::orderRefunded($after, $refund), refundId: $refund->id);
                $queued = true;
            }
        }

        if ($queued) {
            DeliverCdpEvents::dispatch($tenantId)->afterCommit();
        }
    }

    /** @param  array<string, mixed>  $data */
    private function queue(int $tenantId, string $type, Order $order, DateTimeInterface $occurredAt, array $data, ?string $fingerprint = null, ?string $refundId = null): void
    {
        (new CdpOutboxRow)->forceFill([
            'tenant_id' => $tenantId,
            'event_id' => (string) Str::uuid7(),
            'event_type' => $type,
            'order_id' => $order->id,
            'order_version' => $order->revision,
            'refund_id' => $refundId,
            'occurred_at' => Carbon::instance($occurredAt),
            'payload' => $data,
            'fingerprint' => $fingerprint,
            'status' => OutboxStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => now(),
            'give_up_at' => now()->addDays(self::GIVE_UP_DAYS),
        ])->save();
    }

    /**
     * An OrderCompleted's data without its version, its keys sorted: the same sale gives the same fingerprint.
     *
     * @param  array<string, mixed>  $data
     */
    private static function fingerprint(array $data): string
    {
        unset($data['order_version']);

        return hash('sha256', json_encode(self::sorted($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }
}
