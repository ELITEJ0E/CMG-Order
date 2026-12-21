<?php

use App\Services\Outlets\OutletRanking;

/**
 * An outlet row; `$sameStoreGrowth` null leaves it out of same-store growth.
 *
 * @return array{id: string, name: string, net: float, delta: float|null, marginPct: float|null, comparedNet: float|null}
 */
function rankedOutlet(string $id, ?float $sameStoreGrowth, ?float $delta, ?float $margin): array
{
    return [
        'id' => $id,
        'name' => strtoupper($id),
        'net' => 100.0 + ($sameStoreGrowth ?? 0.0),
        'delta' => $delta,
        'marginPct' => $margin,
        'comparedNet' => $sameStoreGrowth === null ? null : 100.0,
    ];
}

test('each measure keeps the best and the worst, highest first, and never repeats an outlet', function () {
    $outlets = array_map(
        fn (int $i) => rankedOutlet("o{$i}", (float) $i, $i * 100.0, 60.0 + $i),
        range(1, 12),
    );

    $ranking = OutletRanking::of($outlets, 5);
    $ids = fn (array $entries) => array_column(array_map(fn ($entry) => $entry->toArray(), $entries), 'id');

    expect($ranking['sameStoreGrowth']->count)->toBe(12)
        ->and($ids($ranking['sameStoreGrowth']->top))->toBe(['o12', 'o11', 'o10', 'o9', 'o8'])
        ->and($ids($ranking['sameStoreGrowth']->bottom))->toBe(['o5', 'o4', 'o3', 'o2', 'o1'])
        ->and($ranking['netSalesChange']->top[0]->value)->toBe(1200.0)
        ->and($ranking['grossMargin']->bottom[4]->value)->toBe(61.0);

    $few = OutletRanking::of(array_slice($outlets, 0, 7), 5);

    expect($ids($few['sameStoreGrowth']->top))->toBe(['o7', 'o6', 'o5', 'o4', 'o3'])
        ->and($ids($few['sameStoreGrowth']->bottom))->toBe(['o2', 'o1']);
});

test('an outlet without the figure is left out of that measure only', function () {
    $ranking = OutletRanking::of([
        rankedOutlet('new', null, null, 70.0),
        rankedOutlet('young', null, 50.0, null),
        rankedOutlet('old', -3.0, -20.0, 65.0),
    ]);

    expect($ranking['sameStoreGrowth']->count)->toBe(1)
        ->and($ranking['sameStoreGrowth']->top[0]->id)->toBe('old')
        ->and($ranking['netSalesChange']->count)->toBe(2)
        ->and($ranking['grossMargin']->count)->toBe(2)
        ->and($ranking['grossMargin']->top[0]->id)->toBe('new');
});
