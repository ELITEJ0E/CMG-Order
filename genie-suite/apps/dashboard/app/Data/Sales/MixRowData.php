<?php

namespace App\Data\Sales;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of a mix (IA v0.3 Channel, Order Type, Daypart, Payment Method and
 * Region Mix): its net sales, its share of the mix's total, and the change in
 * its net sales against the comparison period, null when there is none.
 */
#[TypeScript(location: ['Sales'])]
class MixRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly float $netSales,
        public readonly float $sharePct,
        public readonly ?float $changePct,
    ) {}

    /**
     * A mix's rows, largest first, from net sales keyed by row.
     *
     * @param  array<string, array{label: string, netSales: float}>  $current
     * @param  array<string, array{label: string, netSales: float}>|null  $previous  null when the period has no comparison
     * @return list<self>
     */
    public static function rank(array $current, ?array $previous): array
    {
        $total = array_sum(array_column($current, 'netSales'));

        uasort($current, fn (array $a, array $b) => [$b['netSales'], $a['label']] <=> [$a['netSales'], $b['label']]);

        return array_values(array_map(
            function (string $key) use ($current, $previous, $total) {
                $net = $current[$key]['netSales'];
                $before = $previous[$key]['netSales'] ?? null;

                return new self(
                    key: $key,
                    label: $current[$key]['label'],
                    netSales: $net,
                    sharePct: $total > 0 ? ($net / $total) * 100 : 0.0,
                    changePct: $before !== null && $before > 0 ? (($net - $before) / $before) * 100 : null,
                );
            },
            array_map('strval', array_keys($current)),
        ));
    }
}
