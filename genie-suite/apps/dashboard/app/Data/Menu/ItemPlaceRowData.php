<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where one item sells (hi-fi v1.2 item slide-in, Outlet Mix): an outlet or
 * a region, the item's net sales there, that place's share of the item's net
 * sales, and its share of every item's, its size. The two apart are vs
 * Overall: how much better the item sells there than the place's size.
 */
#[TypeScript(location: ['Menu'])]
class ItemPlaceRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly float $netSales,
        public readonly float $sharePct,
        public readonly float $overallSharePct,
    ) {}

    /**
     * The places, largest first, from the item's net sales and every item's
     * net sales by place.
     *
     * @param  array<string, array{label: string, netSales: float}>  $item
     * @param  array<string, float>  $overall
     * @return list<self>
     */
    public static function rank(array $item, array $overall): array
    {
        $itemTotal = array_sum(array_column($item, 'netSales'));
        $overallTotal = array_sum($overall);

        uasort($item, fn (array $a, array $b) => [$b['netSales'], $a['label']] <=> [$a['netSales'], $b['label']]);

        return array_values(array_map(
            fn (string $key) => new self(
                key: $key,
                label: $item[$key]['label'],
                netSales: $item[$key]['netSales'],
                sharePct: $itemTotal > 0 ? ($item[$key]['netSales'] / $itemTotal) * 100 : 0.0,
                overallSharePct: $overallTotal > 0 ? (($overall[$key] ?? 0.0) / $overallTotal) * 100 : 0.0,
            ),
            array_map('strval', array_keys($item)),
        ));
    }
}
