<?php

declare(strict_types=1);

use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Einvoice\ConsolidatedLine;
use App\Domain\Einvoice\Consolidation;
use App\Domain\Money\Money;
use App\Domain\Payment\Tender;

/*
 * How a consolidated e-invoice lays out its receipts (B14c): a line per counter per day, its receipts as runs of
 * consecutive numbers, cut at 300 characters on a run's boundary, its figures the receipts' sums to the sen.
 */

function consolidatedEntry(string $date, string $counter, int $number, int $net = 1000, int $tax = 60, int $serviceCharge = 0, int $discount = 0): ConsolidatedEntry
{
    return new ConsolidatedEntry(
        businessDate: $date,
        counterId: $counter,
        number: $number,
        displayNumber: sprintf('%s-%04d', $counter, $number),
        gross: Money::sen($net + $discount),
        discount: Money::sen($discount),
        net: Money::sen($net),
        serviceCharge: Money::sen($serviceCharge),
        tax: Money::sen($tax),
        total: Money::sen($net + $serviceCharge + $tax),
        rounding: Money::zero(),
        tenders: [Tender::Card],
    );
}

it('makes runs of consecutive numbers, a gap where a receipt is not in', function () {
    $lines = Consolidation::lines(array_map(fn (int $n) => consolidatedEntry('2026-11-03', 'T1', $n), [3, 1, 2, 5, 7, 8]), Consolidation::SALES);

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->description)->toBe('Receipts 2026-11-03: T1-0001–T1-0003, T1-0005, T1-0007–T1-0008')
        ->and($lines[0]->net->sen)->toBe(6000)
        ->and($lines[0]->tax->sen)->toBe(360);
});

it('makes a line per day, then per counter in the order of their first receipt', function () {
    $lines = Consolidation::lines([
        consolidatedEntry('2026-11-04', 'T1', 1),
        consolidatedEntry('2026-11-03', 'T2', 1),
        consolidatedEntry('2026-11-03', 'T1', 9),
    ], Consolidation::SALES);

    expect(array_map(fn (ConsolidatedLine $line) => $line->description, $lines))->toBe([
        'Receipts 2026-11-03: T1-0009',
        'Receipts 2026-11-03: T2-0001',
        'Receipts 2026-11-04: T1-0001',
    ])->and(array_map(fn (ConsolidatedLine $line) => $line->businessDate, $lines))->toBe(['2026-11-03', '2026-11-03', '2026-11-04']);
});

it('cuts a description at 300 characters on a run\'s boundary, every receipt in exactly one line', function () {
    $entries = array_map(fn (int $n) => consolidatedEntry('2026-11-03', 'T1', $n), range(1, 199, 2));
    $lines = Consolidation::lines($entries, Consolidation::SALES);
    $named = array_merge(...array_map(fn (ConsolidatedLine $line) => explode(', ', substr($line->description, strlen('Receipts 2026-11-03: '))), $lines));

    expect(count($lines))->toBeGreaterThan(1)
        ->and(max(array_map(fn (ConsolidatedLine $line) => mb_strlen($line->description), $lines)))->toBeLessThanOrEqual(Consolidation::MAX_DESCRIPTION)
        ->and($named)->toBe(array_map(fn (ConsolidatedEntry $entry) => $entry->displayNumber, $entries))
        ->and(Money::sum(array_map(fn (ConsolidatedLine $line) => $line->net, $lines))->sen)->toBe(100 * 1000);
});

it('counts the same receipt twice as one number with both amounts', function () {
    $lines = Consolidation::lines([
        consolidatedEntry('2026-11-28', 'T1', 421, net: 1290, tax: 77),
        consolidatedEntry('2026-11-28', 'T1', 421, net: 2180, tax: 131),
        consolidatedEntry('2026-11-28', 'T1', 422, net: 1180, tax: 71),
    ], Consolidation::REFUNDS);

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->description)->toBe('Refunds of receipts 2026-11-28: T1-0421–T1-0422')
        ->and($lines[0]->net->sen)->toBe(4650)
        ->and($lines[0]->tax->sen)->toBe(279);
});

it('sums each figure to the sen, the taxed and untaxed receipts\' bases apart', function () {
    $lines = Consolidation::lines([
        consolidatedEntry('2026-11-03', 'T1', 1, net: 2124, tax: 140, serviceCharge: 212, discount: 236),
        consolidatedEntry('2026-11-03', 'T1', 2, net: 990, tax: 0),
    ], Consolidation::SALES);

    expect($lines[0])
        ->gross->sen->toBe(2360 + 990)
        ->discount->sen->toBe(236)
        ->net->sen->toBe(2124 + 990)
        ->serviceCharge->sen->toBe(212)
        ->tax->sen->toBe(140)
        ->taxable->sen->toBe(2124 + 212)
        ->untaxed->sen->toBe(990);
});
