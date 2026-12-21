<?php

namespace App\Services\Operations;

use App\Services\Breakdown\BreakdownDimension;

/**
 * The operations measures with a page of their own (hi-fi v0.1 `prep-time`,
 * `serve-time`, `delivery-time`, `fulfillment-rate`, `cancellation-rate`,
 * `refund-rate`), by their address under /operations.
 */
enum OperationsMeasure: string
{
    case PrepTime = 'prep-time';
    case ServeTime = 'serve-time';
    case DeliveryTime = 'delivery-time';
    case FulfillmentRate = 'fulfillment-rate';
    case CancellationRate = 'cancellation-rate';
    case RefundRate = 'refund-rate';

    /** The measure's id in `OperationsKpis` and the frontend's measure registry. */
    public function metricId(): string
    {
        return match ($this) {
            self::PrepTime => 'prepTime',
            self::ServeTime => 'serveTime',
            self::DeliveryTime => 'deliveryTime',
            self::FulfillmentRate => 'fulfillmentRate',
            self::CancellationRate => 'cancellationRate',
            self::RefundRate => 'refundRate',
        };
    }

    /** The order lifecycle mart's column prefix for a time (`prep` for `prep_seconds_sum`); null for a rate. */
    public function lifecycleColumn(): ?string
    {
        return match ($this) {
            self::PrepTime => 'prep',
            self::ServeTime => 'serve',
            self::DeliveryTime => 'delivery',
            default => null,
        };
    }

    /** The order statuses a rate counts; null for a time and for fulfillment, which counts completed orders. */
    public function statuses(): ?array
    {
        return match ($this) {
            self::CancellationRate => ['voided', 'cancelled'],
            self::RefundRate => ['refunded'],
            default => null,
        };
    }

    public function higherIsBetter(): bool
    {
        return $this === self::FulfillmentRate;
    }

    /**
     * The breakdown's segments, as hi-fi v1.2 tabs them. A delivery is always
     * the delivery order type.
     *
     * @return list<BreakdownDimension>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::DeliveryTime => [BreakdownDimension::Outlet, BreakdownDimension::Channel],
            default => [BreakdownDimension::Outlet, BreakdownDimension::Channel, BreakdownDimension::OrderType],
        };
    }
}
