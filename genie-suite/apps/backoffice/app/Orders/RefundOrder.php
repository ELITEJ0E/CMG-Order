<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\OrderRefundLine;
use App\Models\User;
use App\Support\Sen;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff record a refund of a paid order, in full or in part: money they gave
 * back themselves (`method` manual; Genie moves none). By items (each line's
 * share, App\Orders\RefundShares) or by an amount. `orders.refunded` grows by
 * it, and the order is `refunded` once that reaches its total. When the order
 * was reported, the refund's OrderRefunded is recorded for the CDP in the same
 * transaction (FollowUpEvents): the Member keeps the points only on what the
 * customer kept, and gets back that share of the points they spent.
 */
final class RefundOrder
{
    public function __construct(private readonly FollowUpEvents $events)
    {
    }

    /**
     * @param  string  $refundId  the refund's ID (the form's `refund_id`): the same ID twice records one refund
     * @param  array<int, int>  $lines  by items: order line ID => units to refund (at least one); empty: by amount
     * @param  int|null  $amount  by items, the amount staff confirmed (null: none); by amount, the amount, in sen
     *
     * @throws RefundRecorded a refund with this ID exists; nothing was written
     * @throws OrderChanged the order is no longer refundable; nothing was written
     * @throws RefundNotConfirmed by items, the refund comes to another amount than `$amount`; nothing was written
     * @throws ValidationException more than is left, or nothing; nothing was written
     */
    public function handle(Order $order, User $by, string $refundId, array $lines, ?int $amount, string $reason): OrderRefund
    {
        try {
            return DB::transaction(fn (): OrderRefund => $this->record($order, $by, $refundId, $lines, $amount, $reason));
        } catch (UniqueConstraintViolationException) {
            // Recorded meanwhile, by the same form posted twice at once (`uuid` is unique).
            $recorded = OrderRefund::withTrashed()->where('uuid', $refundId)->first();
            throw new RefundRecorded($recorded !== null && $recorded->order_id !== $order->id);
        }
    }

    /** @param  array<int, int>  $lines */
    private function record(Order $order, User $by, string $refundId, array $lines, ?int $amount, string $reason): OrderRefund
    {
        $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
        $recorded = OrderRefund::withTrashed()->where('uuid', $refundId)->first();
        if ($recorded !== null) {
            throw new RefundRecorded($recorded->order_id !== $order->id);
        }
        if (! $order->canRefund()) {
            throw OrderChanged::now($order);
        }
        $order->load(['business', 'lines.refundLines']);
        $currency = $order->business?->currency;

        if ($lines !== []) {
            $this->checkLines($order, $lines);
            $total = RefundShares::amountFor($order, $lines);
            if ($total < 1) {
                throw ValidationException::withMessages(['lines' => 'These items come to '.Sen::format(0, $currency).': nothing to refund.']);
            }
            if ($amount !== $total) {
                throw new RefundNotConfirmed($total);
            }
        } else {
            $total = (int) $amount;
            if ($total < 1) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount above '.Sen::format(0, $currency).'.']);
            }
            if ($total > $order->left()) {
                throw ValidationException::withMessages(['amount' => 'At most '.Sen::format($order->left(), $currency).' is left to refund.']);
            }
        }

        $now = CarbonImmutable::now()->startOfSecond();
        // The order's version after it: 1 (the completion) + the refund's number (the first refund is 2).
        $number = $order->refunds()->withTrashed()->count() + 1;
        $version = 1 + $number;

        $refund = OrderRefund::query()->forceCreate([
            'order_id' => $order->id,
            'uuid' => $refundId,
            'amount' => $total,
            'reason' => $reason,
            'method' => OrderRefund::MANUAL,
            'refunded_by' => $by->id,
            'refunded_at' => $now,
        ]);

        $eventLines = [];
        foreach ($order->lines->values() as $i => $line) {
            $qty = $lines[$line->id] ?? 0;
            if ($qty < 1) {
                continue;
            }
            $share = RefundShares::share($line, $qty, $order);
            OrderRefundLine::query()->forceCreate(['order_refund_id' => $refund->id, 'order_line_id' => $line->id, 'qty' => $qty, 'amount' => $share]);
            // `line_id` as OrderCompleted numbered the lines: their position, by ID.
            $eventLines[] = ['line_id' => (string) ($i + 1), 'qty' => $qty, 'amount' => $share];
        }

        $refunded = $order->refunded + $total;
        $order->forceFill(['refunded' => $refunded] + ($refunded >= $order->total ? ['status' => OrderStatus::Refunded] : []))->save();

        $this->events->record($order, fn (string $tenant) => PosEvents::refunded(
            $tenant, $order->uuid, $refundId, $version, $eventLines, $total, $now,
        ));

        return $refund;
    }

    /**
     * Each line is the order's, and at most what is left of it.
     *
     * @param  array<int, int>  $lines
     */
    private function checkLines(Order $order, array $lines): void
    {
        $left = RefundShares::left($order);
        $errors = [];
        foreach ($lines as $lineId => $qty) {
            if (! array_key_exists($lineId, $left)) {
                $errors['lines'] = "Choose from this order's items.";
            } elseif ($qty > $left[$lineId]) {
                $errors["lines.{$lineId}"] = $left[$lineId] === 0 ? 'Nothing of it is left to refund.' : "Only {$left[$lineId]} left to refund.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
