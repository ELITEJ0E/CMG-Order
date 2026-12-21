<?php

declare(strict_types=1);

use App\Domain\Bill\Charges;
use App\Domain\Cdp\PosEvents;
use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use Tests\Unit\Domain\Sync\SyncCases;

/*
 * An order as the CDP's v1 events tell it (B11): the mapping cases in cases.json beside this file, their figures
 * worked by hand. CdpContractTest holds the same expected data to the CDP's own schemas.
 */

/** @return array<string, mixed> */
function posEventCases(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/cases.json'), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, list<array<string, mixed>>> each case, by name */
function posEventCasesByName(): array
{
    $cases = posEventCases()['cases'];

    return array_combine(array_column($cases, 'name'), array_map(fn (array $case) => [$case], $cases));
}

function posEventCharges(): Charges
{
    $charges = posEventCases()['charges'];

    return new Charges(
        Rate::basisPoints($charges['service_charge_bp']),
        $charges['service_charge_on_takeaway'],
        Rate::basisPoints($charges['tax_bp']),
        $charges['tax_on_takeaway'],
    );
}

it('tells the CDP the sale as the case works it out', function (array $case) {
    expect(SyncCases::schemaErrors($case['order'], 'order.schema.json'))->toBe([]);

    expect(PosEvents::orderCompleted(OrderDocument::fromArray($case['order']), posEventCharges()))->toBe($case['completed']);
})->with(posEventCasesByName());

it('tells the CDP each refund of lines as the case works it out', function (array $case) {
    $order = OrderDocument::fromArray($case['order']);

    foreach ($case['refunded'] as $refunded) {
        expect(PosEvents::orderRefunded($order, $order->refund($refunded['refund_id'])))->toBe($refunded['data']);
    }
})->with(array_filter(posEventCasesByName(), fn (array $case) => isset($case[0]['refunded'])));

it('has no OrderCompleted for an order not sold, and no OrderRefunded for a payment paid back', function () {
    $open = posEventCases()['cases'][0]['order'];
    $open['status'] = 'open';
    $open['closed_at'] = null;
    $open['closed_business_date'] = null;

    expect(fn () => PosEvents::orderCompleted(OrderDocument::fromArray($open), posEventCharges()))->toThrow(LogicException::class);

    $paidBack = collect(posEventCases()['cases'])->firstWhere('name', 'a payment paid back after the sale: the payment holds less, and collected with it')['order'];
    $order = OrderDocument::fromArray($paidBack);

    expect(fn () => PosEvents::orderRefunded($order, $order->refunds[0]))->toThrow(LogicException::class);
});
