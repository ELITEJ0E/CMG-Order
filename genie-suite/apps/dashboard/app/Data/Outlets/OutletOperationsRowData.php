<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One outlet's operations for the period: a row of the Outlets table's
 * Operations view, and of Operations' Outlets by Time and Fulfillment's
 * Outlets by Rate. The measures are named by their registry ids
 * (resources/js/data/metrics.ts); a null measure has no orders behind it.
 *
 * Times are in seconds. The three rates are counts over orders placed
 * (completed, cancelled and refunded), so they add up to 100%. Days not
 * reported counts the days of the period, up to the latest day the feed
 * holds, on which the outlet was operating and sent no sales.
 */
#[TypeScript(location: ['Outlets'])]
class OutletOperationsRowData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $region,
        /** Completed orders, as on the Sales view. */
        public readonly int $orders,
        public readonly int $placedOrders,
        public readonly ?float $prepTime,
        public readonly int $prepOrders,
        public readonly ?float $serveTime,
        public readonly int $serveOrders,
        public readonly ?float $deliveryTime,
        public readonly int $deliveryOrders,
        public readonly ?float $fulfillmentRate,
        public readonly ?float $cancellationRate,
        public readonly ?float $refundRate,
        public readonly int $daysNotReported,
    ) {}
}
