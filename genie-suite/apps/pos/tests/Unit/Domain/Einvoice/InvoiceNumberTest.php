<?php

declare(strict_types=1);

use App\Domain\Einvoice\InvoiceNumber;
use App\Domain\Einvoice\Series;

it('numbers each series per year, five digits padded', function () {
    expect(InvoiceNumber::format(Series::Invoice, 2026, 418))->toBe('INV-2026-00418')
        ->and(InvoiceNumber::format(Series::RefundNote, 2026, 3))->toBe('RN-2026-00003')
        ->and(InvoiceNumber::format(Series::CreditNote, 2027, 1))->toBe('CN-2027-00001');
});

it('grows past 99,999 and never wraps', function () {
    expect(InvoiceNumber::format(Series::Invoice, 2026, 99999))->toBe('INV-2026-99999')
        ->and(InvoiceNumber::format(Series::Invoice, 2026, 100000))->toBe('INV-2026-100000');
});

it('reads a number back', function () {
    $number = InvoiceNumber::parse('INV-2026-100000');

    expect($number->series)->toBe(Series::Invoice)
        ->and($number->year)->toBe(2026)
        ->and($number->count)->toBe(100000)
        ->and($number->toString())->toBe('INV-2026-100000')
        ->and(InvoiceNumber::parse('RN-2026-00003')->count)->toBe(3);
});

it('refuses what is not a number', function (string $number) {
    expect(fn () => InvoiceNumber::parse($number))->toThrow(InvalidArgumentException::class);
})->with(['INV-2026-0041', 'XX-2026-00001', 'INV-26-00001', 'INV-2026-00000', 'INV-2026-012345', 'inv-2026-00001', ' INV-2026-00001']);

it('counts from 1 in a four-digit year', function () {
    expect(fn () => InvoiceNumber::format(Series::Invoice, 2026, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => InvoiceNumber::format(Series::Invoice, 99, 1))->toThrow(InvalidArgumentException::class);
});
