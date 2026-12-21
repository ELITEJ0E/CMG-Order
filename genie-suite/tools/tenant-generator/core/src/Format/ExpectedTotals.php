<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * expected.json's rows, summed from orders: one per Outlet and business day of the period, completed orders
 * only (voided ones are counted apart), in date order and then outlet_ref order. Days without orders are zero rows.
 * customer_orders counts the completed orders that carry a customer_ref.
 */
final class ExpectedTotals
{
    private const SUMS = ['gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected'];

    /** @var array<string, array<string, int|string>> "outlet_ref|date" → row, in output order */
    private array $rows = [];

    /**
     * @param  list<string>  $outletRefs
     * @param  list<string>  $dates  Y-m-d, ascending
     */
    public function __construct(array $outletRefs, array $dates, private readonly string $currency)
    {
        sort($outletRefs, SORT_STRING);
        foreach ($dates as $date) {
            foreach ($outletRefs as $outletRef) {
                $this->rows["{$outletRef}|{$date}"] = [
                    'outlet_ref' => $outletRef,
                    'business_date' => $date,
                    'orders' => 0,
                    'voided' => 0,
                    'customer_orders' => 0,
                    'gross' => 0,
                    'discount' => 0,
                    'net' => 0,
                    'service_charge' => 0,
                    'tax' => 0,
                    'rounding' => 0,
                    'collected' => 0,
                    'currency' => $currency,
                ];
            }
        }
    }

    /**
     * Counts one order. Returns false, counting nothing, when its outlet or business day is outside the period.
     *
     * @param  array<string, mixed>  $order  as an orders.jsonl line
     */
    public function add(array $order): bool
    {
        $key = "{$order['outlet_ref']}|{$order['business_date']}";
        if (! isset($this->rows[$key])) {
            return false;
        }

        if ($order['status'] === Schema::STATUS_VOIDED) {
            $this->rows[$key]['voided']++;

            return true;
        }

        $this->rows[$key]['orders']++;
        if ($order['customer_ref'] !== null) {
            $this->rows[$key]['customer_orders']++;
        }
        foreach (self::SUMS as $sum) {
            $this->rows[$key][$sum] += $order['totals'][$sum];
        }

        return true;
    }

    /** @return array{format_version: string, days: list<array<string, int|string>>} */
    public function document(): array
    {
        return ['format_version' => FormatVersion::CURRENT, 'days' => array_values($this->rows)];
    }

    public function currency(): string
    {
        return $this->currency;
    }
}
