<?php

declare(strict_types=1);

namespace Genie\Shared\Cdp;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/**
 * What the API and the portal both write about a mini program order for Genie's
 * CDP (the POS contract's §4 envelope, the mini program contract's §3.4): the
 * events' IDs, and the follow-up events' payloads. The API records an order's
 * OrderCompleted (App\Cdp\OrderEvents); the portal records its OrderVoided and
 * OrderRefunded in `cdp_events`, which the API's `cdp:deliver` sends.
 *
 * Event IDs are derived (uuid5) from the order's ID (and a refund's, for each
 * refund), so recording one again never makes a second event: the CDP stores
 * each `event_id` once. The order's ID is used as `orders.uuid` holds it, as its
 * OrderCompleted sent it.
 */
final class PosEvents
{
    /** Names the event IDs derived from order IDs. Never change it: events recorded before keep their IDs. */
    public const NAMESPACE = '7d1c2f0a-3a4e-5b7c-9d2e-0f6a8b1c3e5d';

    /** The `producer` of every event the mini program sends. */
    public const PRODUCER = 'genie-mini-program';

    public const COMPLETED = 'OrderCompleted';

    public const VOIDED = 'OrderVoided';

    public const REFUNDED = 'OrderRefunded';

    /**
     * A void's `order_version`: after the completion (1), and a void only ever
     * comes before any refund. The CDP ignores a void not above the order's
     * version ("superseded").
     */
    public const VOID_VERSION = 2;

    /** The ID of the order's OrderCompleted. */
    public static function completedId(string $orderUuid): string
    {
        return self::id($orderUuid.'|completed');
    }

    /** The ID of the order's OrderVoided. */
    public static function voidedId(string $orderUuid): string
    {
        return self::id($orderUuid.'|voided');
    }

    /** The ID of one of the order's OrderRefunded: each refund (`order_refunds.uuid`) has its own. */
    public static function refundedId(string $orderUuid, string $refundUuid): string
    {
        return self::id($orderUuid.'|refunded|'.$refundUuid);
    }

    /**
     * The order's OrderVoided v1, whole: the order stops counting, its Member
     * loses what it earned and gets back the points it spent. `$at` is when it
     * was voided (the CDP keeps it as the order's `voided_at`).
     *
     * @return array<string, mixed>
     */
    public static function voided(string $tenant, string $orderUuid, int $version, DateTimeInterface $at): array
    {
        return self::envelope(self::voidedId($orderUuid), self::VOIDED, $tenant, $at, [
            'pos_order_id' => $orderUuid,
            'order_version' => $version,
        ]);
    }

    /**
     * One refund's OrderRefunded v1, whole. `$version` is the order's version
     * after it: 1 + the refund's number (the first refund is 2). `$lines` are
     * the refunded lines, `line_id` as OrderCompleted numbered them (empty for a
     * refund by amount); `$total` is this refund's amount in sen, which is all the
     * CDP counts (never more than is left of what the order collected). `$at` is
     * when it was refunded. The CDP never discards a refund as stale.
     *
     * @param  list<array{line_id: string, qty: int, amount: int}>  $lines
     * @return array<string, mixed>
     */
    public static function refunded(string $tenant, string $orderUuid, string $refundUuid, int $version, array $lines, int $total, DateTimeInterface $at): array
    {
        return self::envelope(self::refundedId($orderUuid, $refundUuid), self::REFUNDED, $tenant, $at, [
            'pos_order_id' => $orderUuid,
            'order_version' => $version,
            'lines' => $lines,
            'refund_total' => $total,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function envelope(string $id, string $type, string $tenant, DateTimeInterface $at, array $data): array
    {
        return [
            'event_id' => $id,
            'event_type' => $type,
            'event_version' => 1,
            'tenant_id' => $tenant,
            'occurred_at' => DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
            'producer' => self::PRODUCER,
            'data' => $data,
        ];
    }

    private static function id(string $name): string
    {
        return Uuid::uuid5(self::NAMESPACE, $name)->toString();
    }
}
