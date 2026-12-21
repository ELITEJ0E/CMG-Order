<?php

namespace App\Services\Sales;

use App\Data\Sales\MixRowData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\MartQuery;

/**
 * Net sales split by channel, order type, daypart or payment method (IA v0.3
 * Sales and Outlet Details mixes), largest first, each with its share and its
 * change against the comparison period.
 */
class SalesMix
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @return list<MixRowData>
     */
    public function for(DashboardFilters $filters, SalesMixLens $lens): array
    {
        $comparison = $filters->comparison();

        return MixRowData::rank(
            $this->netSales($filters, $lens),
            $comparison === null ? null : $this->netSales($comparison, $lens),
        );
    }

    /**
     * @return array<string, array{label: string, netSales: float}>
     */
    private function netSales(DashboardFilters $filters, SalesMixLens $lens): array
    {
        $key = $lens->keyExpression();
        $label = $lens->labelExpression() ?? 'NULL';

        return $this->martQuery->builder($lens->mart(), $filters)
            ->selectRaw("{$key} as mix_key, {$label} as mix_label, COALESCE(SUM(net_sales), 0) as net_sales")
            ->groupByRaw($key)
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [
                (string) $row->mix_key => [
                    'label' => $lens->label((string) $row->mix_key, $row->mix_label === null ? null : (string) $row->mix_label),
                    'netSales' => (float) $row->net_sales,
                ],
            ])
            ->all();
    }
}
