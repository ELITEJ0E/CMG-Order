<?php

declare(strict_types=1);

use App\Domain\Bill\Charges;
use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use App\Domain\Pipeline\PipelineDocuments;
use Tests\Support\PipelineContract;
use Tests\Unit\Domain\Sync\SyncCases;

/*
 * An order and a refund as the data pipeline loads them (B13): the CDP's mapping (B11's cases in ../Cdp/cases.json,
 * read in place) with the warehouse's fields beside it, and the voided orders in cases.json beside this file. Every
 * document is held to its schema in resources/contracts/pipeline.
 */

/**
 * A mapping file's cases, by name: B11's (`../Cdp/cases.json`) or this folder's.
 *
 * @return array<string, array{0: array<string, mixed>}>
 */
function pipelineCases(string $file): array
{
    $cases = json_decode((string) file_get_contents(__DIR__."/{$file}"), true, flags: JSON_THROW_ON_ERROR)['cases'];

    return array_combine(array_column($cases, 'name'), array_map(fn (array $case) => [$case], $cases));
}

/** The outlet's charges the mapping files are worked with (both files have the same). */
function pipelineCharges(): Charges
{
    $charges = json_decode((string) file_get_contents(__DIR__.'/cases.json'), true, flags: JSON_THROW_ON_ERROR)['charges'];

    return new Charges(
        Rate::basisPoints($charges['service_charge_bp']),
        $charges['service_charge_on_takeaway'],
        Rate::basisPoints($charges['tax_bp']),
        $charges['tax_on_takeaway'],
    );
}

it('loads each sale as the CDP hears of it, without the member, with when it was placed', function (array $case) {
    $completed = $case['completed'];
    $expected = [
        'pos_order_id' => $completed['pos_order_id'],
        'order_version' => $completed['order_version'],
        'outlet_id' => $completed['outlet_id'],
        'business_date' => $completed['business_date'],
        'placed_at' => $case['order']['opened_at'],
        'completed_at' => $completed['completed_at'],
        'voided_at' => null,
        'captured_offline' => $completed['captured_offline'],
        'channel' => $completed['channel'],
        'order_type' => $completed['order_type'],
        'lines' => $completed['lines'],
        'totals' => $completed['totals'],
        'payments' => $completed['payments'],
    ];

    $document = PipelineDocuments::order(OrderDocument::fromArray($case['order']), pipelineCharges());

    expect($document)->toBe($expected);
    PipelineContract::assertDocument('order', $document);
})->with(pipelineCases('../Cdp/cases.json'));

it('loads each refund of lines as the CDP hears of it, filed under its own day, with how it was paid back', function (array $case) {
    $order = OrderDocument::fromArray($case['order']);

    foreach ($case['refunded'] as $refunded) {
        $refund = $order->refund($refunded['refund_id']);
        $stored = collect($case['order']['refunds'])->firstWhere('id', $refunded['refund_id']);
        $document = PipelineDocuments::refund($order, $refund);

        expect($document)->toBe([
            'pos_order_id' => $refunded['data']['pos_order_id'],
            'refund_id' => $refunded['refund_id'],
            'outlet_id' => $case['order']['outlet_id'],
            'business_date' => $stored['business_date'],
            'refunded_at' => $stored['refunded_at'],
            'lines' => $refunded['data']['lines'],
            'refund_total' => $refunded['data']['refund_total'],
            'net' => $stored['bill']['net'],
            'payments' => array_map(fn (array $part) => ['method' => $part['tender'], 'amount' => $part['amount'] + $part['rounding']], $stored['payments']),
        ])->and($document)->not->toHaveKey('order_version');
        expect($document['net'])->toBe($stored['bill']['net'])
            ->and($document['refund_total'])->toBe($stored['bill']['total'] + array_sum(array_column($stored['payments'], 'rounding')))
            ->and($document['net'])->toBeLessThan($document['refund_total']);
        PipelineContract::assertDocument('refund', $document);
    }
})->with(array_filter(pipelineCases('../Cdp/cases.json'), fn (array $case) => isset($case[0]['refunded'])));

it('loads a voided order as never completed, unpaid, with its charged lines', function (array $case) {
    expect(SyncCases::schemaErrors($case['order'], 'order.schema.json'))->toBe([]);

    $document = PipelineDocuments::order(OrderDocument::fromArray($case['order']), pipelineCharges());

    expect($document)->toBe($case['expected']);
    PipelineContract::assertDocument('order', $document);
})->with(pipelineCases('cases.json'));

it('works a line\'s figures out the same under any charges, so documents built today match the sale', function () {
    $case = pipelineCases('../Cdp/cases.json')['a bill discount shared over the lines; a refund of one unit'][0];
    $order = OrderDocument::fromArray($case['order']);
    $other = new Charges(Rate::basisPoints(500), true, Rate::basisPoints(800), false);

    $lines = PipelineDocuments::order($order, pipelineCharges())['lines'];

    expect(PipelineDocuments::order($order, $other)['lines'])->toBe($lines)
        ->and(array_sum(array_column($lines, 'promotion_discount')))->toBeGreaterThan(0);
});

it('has no document for an order neither sold nor voided', function (string $status) {
    $order = pipelineCases('cases.json')['a dine-in voided before payment: its charged lines, no payments, nothing collected'][0]['order'];
    $order['status'] = $status;

    expect(fn () => PipelineDocuments::order(OrderDocument::fromArray($order), pipelineCharges()))->toThrow(LogicException::class);
})->with(['cancelled', 'merged']);
