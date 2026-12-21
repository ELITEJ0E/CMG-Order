<?php

use App\Data\Sales\MixRowData;

test('a mix ranks rows largest first, with their share and change', function () {
    $rows = MixRowData::rank(
        [
            'card' => ['label' => 'Card', 'netSales' => 300.0],
            'cash' => ['label' => 'Cash', 'netSales' => 100.0],
            'ewallet' => ['label' => 'E-wallet', 'netSales' => 600.0],
        ],
        [
            'card' => ['label' => 'Card', 'netSales' => 200.0],
            'cash' => ['label' => 'Cash', 'netSales' => 0.0],
        ],
    );

    expect(array_map(fn (MixRowData $row) => $row->key, $rows))->toBe(['ewallet', 'card', 'cash'])
        ->and($rows[0]->sharePct)->toBe(60.0)
        ->and($rows[1]->sharePct)->toBe(30.0)
        ->and($rows[1]->changePct)->toBe(50.0)
        // New in the period, or nothing to grow from: no change.
        ->and($rows[0]->changePct)->toBeNull()
        ->and($rows[2]->changePct)->toBeNull();
});

test('a mix breaks ties by label and keeps numeric keys as strings', function () {
    $rows = MixRowData::rank(
        [
            12 => ['label' => 'Lunch', 'netSales' => 50.0],
            7 => ['label' => 'Breakfast', 'netSales' => 50.0],
        ],
        null,
    );

    expect(array_map(fn (MixRowData $row) => $row->key, $rows))->toBe(['7', '12'])
        ->and($rows[0]->changePct)->toBeNull();
});

test('a mix with no sales has zero shares', function () {
    $rows = MixRowData::rank(['store' => ['label' => 'Store', 'netSales' => 0.0]], null);

    expect($rows[0]->sharePct)->toBe(0.0);
});
