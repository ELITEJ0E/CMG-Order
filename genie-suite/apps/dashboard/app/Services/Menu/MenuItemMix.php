<?php

namespace App\Services\Menu;

use App\Data\Menu\ItemMixData;
use App\Data\Menu\ItemPlaceRowData;
use App\Data\Sales\MixRowData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Outlets\OutletDirectory;
use App\Services\Sales\SalesMixLens;
use Illuminate\Database\Eloquent\Builder;

/**
 * One item's net sales split by outlet, region, order type, channel and
 * daypart (hi-fi v1.2 Item Details and its slide-in, HITL 44), from the menu
 * marts. Outlets and regions stand against every item's net sales there, so
 * where the item sells better than the place's size shows; the rest change
 * against the comparison period, as the Sales page's mixes do, with the same
 * dayparts (`SalesMixLens`).
 */
class MenuItemMix
{
    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly OutletDirectory $outletDirectory,
    ) {}

    public function for(DashboardFilters $filters, string $code): ItemMixData
    {
        $item = $this->byOutlet($filters, $code);
        $overall = $this->byOutlet($filters, null);
        $outlets = $this->outletDirectory->for($filters, array_keys($overall));

        return new ItemMixData(
            outlets: ItemPlaceRowData::rank(
                self::labelled($item, fn (string $id) => $outlets[$id]['name'] ?? $id),
                $overall,
            ),
            regions: ItemPlaceRowData::rank(
                self::labelled($this->inRegions($item, $outlets), fn (string $region) => $region),
                $this->inRegions($overall, $outlets),
            ),
            orderTypes: $this->mix($filters, $code, SalesMixLens::OrderType),
            channels: $this->mix($filters, $code, SalesMixLens::Channel),
            dayparts: $this->mix($filters, $code, SalesMixLens::Daypart),
        );
    }

    /**
     * Net sales by key, each with its name.
     *
     * @param  array<string, float>  $netSales
     * @param  callable(string): string  $label
     * @return array<string, array{label: string, netSales: float}>
     */
    private static function labelled(array $netSales, callable $label): array
    {
        $rows = [];

        foreach ($netSales as $key => $value) {
            $rows[(string) $key] = ['label' => $label((string) $key), 'netSales' => $value];
        }

        return $rows;
    }

    /**
     * @return list<MixRowData>
     */
    private function mix(DashboardFilters $filters, string $code, SalesMixLens $lens): array
    {
        $comparison = $filters->comparison();

        return MixRowData::rank(
            $this->netSales($filters, $code, $lens),
            $comparison === null ? null : $this->netSales($comparison, $code, $lens),
        );
    }

    /**
     * @return array<string, array{label: string, netSales: float}>
     */
    private function netSales(DashboardFilters $filters, string $code, SalesMixLens $lens): array
    {
        $key = $lens->keyExpression();
        $label = $lens->labelExpression() ?? 'NULL';

        // A daypart is a span of hours: only the hourly mart has them.
        return $this->source($filters, $lens === SalesMixLens::Daypart ? Mart::HourlyMenu : MartFamily::Menu)
            ->where('product_id', $code)
            ->selectRaw("{$key} as mix_key, {$label} as mix_label, COALESCE(SUM(gross_amount), 0) as net_sales")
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

    /**
     * Net sales by outlet: the item's, or every item's when no code is given.
     *
     * @return array<string, float>
     */
    private function byOutlet(DashboardFilters $filters, ?string $code): array
    {
        return $this->source($filters, MartFamily::Menu)
            ->when($code !== null, fn (Builder $query) => $query->where('product_id', $code))
            ->selectRaw('outlet_id, COALESCE(SUM(gross_amount), 0) as net_sales')
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->filter(fn (object $row) => (float) $row->net_sales > 0)
            ->mapWithKeys(fn (object $row) => [(string) $row->outlet_id => (float) $row->net_sales])
            ->all();
    }

    /**
     * Net sales by outlet summed by the region each outlet reports under.
     *
     * @param  array<string, float>  $byOutlet
     * @param  array<string, array{region: string}>  $outlets
     * @return array<string, float>
     */
    private function inRegions(array $byOutlet, array $outlets): array
    {
        $regions = [];

        foreach ($byOutlet as $id => $netSales) {
            $region = $outlets[(string) $id]['region'] ?? OutletDirectory::UNASSIGNED_REGION;
            $regions[$region] = ($regions[$region] ?? 0.0) + $netSales;
        }

        return $regions;
    }

    private function source(DashboardFilters $filters, Mart|MartFamily $mart): Builder
    {
        return $this->martQuery->builder($mart, $filters);
    }
}
