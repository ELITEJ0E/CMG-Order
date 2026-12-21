<?php

namespace App\Cdp;

use App\Domain\Order\Commands\MemberCaptured;
use App\Domain\Order\Commands\OrderCommand;
use App\Domain\Order\Order;
use App\Domain\Order\OrderMember;
use App\Domain\Order\OrderStatus;
use App\Domain\Sync\CommandEnvelope;
use App\Models\MemberCapture;
use Illuminate\Support\Carbon;

/**
 * Offline captures' personal data (B11; member_captures), written and deleted in the order's own transaction: kept
 * while the order's member is the capture and the order may still reach the CDP, deleted as soon as it is not.
 * DeliverCdpEvents deletes it once the CDP has the completed order. The only place a MemberCaptured's phone is read.
 */
final class MemberCaptures
{
    /** After an accepted order command: keep the capture it took, or drop one the order no longer has. */
    public function follow(int $tenantId, ?Order $before, Order $after, OrderCommand $command, CommandEnvelope $envelope): void
    {
        if ($command instanceof MemberCaptured && self::captureOf($after)?->commandId === $envelope->commandId) {
            $this->keep($tenantId, $after->id, $command, $envelope);

            return;
        }

        $was = $before === null ? null : self::captureOf($before);
        if ($was !== null && self::captureOf($after)?->commandId !== $was->commandId) {
            $this->forget($tenantId, $after->id);
        }
    }

    /** After a merge: the target took the source's capture (the row moves with it), or the source's is dropped. */
    public function merged(int $tenantId, Order $fromBefore, Order $into): void
    {
        $capture = self::captureOf($fromBefore);
        if ($capture === null) {
            return;
        }

        if ($into->member?->commandId === $capture->commandId) {
            MemberCapture::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $tenantId, 'order_id' => $fromBefore->id])->update(['order_id' => $into->id]);
        } else {
            $this->forget($tenantId, $fromBefore->id);
        }
    }

    /** The capture of the order with the MemberCaptured's ID, if it is still kept. */
    public function find(int $tenantId, string $orderId, string $commandId): ?MemberCapture
    {
        return MemberCapture::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $tenantId, 'order_id' => $orderId, 'command_id' => $commandId])->first();
    }

    public function forget(int $tenantId, string $orderId): void
    {
        MemberCapture::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $tenantId, 'order_id' => $orderId])->delete();
    }

    /** The order's member when it is a capture the CDP may still get: not on an order cancelled, voided or merged away. */
    private static function captureOf(Order $order): ?OrderMember
    {
        $closed = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Voided, OrderStatus::Merged], true);

        return $order->member?->captured === true && ! $closed ? $order->member : null;
    }

    private function keep(int $tenantId, string $orderId, MemberCaptured $command, CommandEnvelope $envelope): void
    {
        $this->forget($tenantId, $orderId);

        (new MemberCapture)->forceFill([
            'order_id' => $orderId,
            'tenant_id' => $tenantId,
            'command_id' => $envelope->commandId,
            'phone' => $command->phone,
            'first_name' => $command->firstName,
            'email' => $command->email,
            'consent' => $command->consent,
            'asked_by' => $envelope->staffId,
            'captured_at' => Carbon::instance($envelope->occurredAt),
        ])->save();
    }
}
