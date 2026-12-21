<?php

declare(strict_types=1);

use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use App\Domain\Receipt\ReceiptContext;
use App\Domain\Receipt\ReceiptDocument;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Tests\Unit\Domain\Sync\SyncCases;

const RECEIPTS = __DIR__.'/../../../../resources/contracts/receipts';

/** @return array<string, list<array<string, mixed>>> each shared receipt case, by name */
function receiptCases(): array
{
    $fixture = json_decode((string) file_get_contents(RECEIPTS.'/cases/receipts.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_combine(array_column($fixture['cases'], 'name'), array_map(fn (array $case) => [$case], $fixture['cases']));
}

/** @param  array<string, mixed>  $context */
function receiptContext(array $context): ReceiptContext
{
    return new ReceiptContext(
        companyName: $context['company_name'],
        sstRegistrationNo: $context['sst_registration_no'],
        header: $context['receipt_header'],
        footer: $context['receipt_footer'],
        outletName: $context['outlet_name'],
        counterName: $context['counter_name'],
        timezone: new DateTimeZone($context['timezone']),
        serviceChargeRate: Rate::basisPoints($context['service_charge_bp']),
        taxRate: Rate::basisPoints($context['tax_bp']),
        receiptBaseUrl: $context['receipt_base_url'],
        staffNames: array_column($context['staff'], 'short_name', 'id'),
    );
}

/** @return list<string> what is wrong with `$value` as `$path` under resources/contracts says */
function contractErrors(mixed $value, string $path): array
{
    $validator = new Validator(max_errors: 10, stop_at_first_error: false);
    $validator->resolver()->registerPrefix('https://pos.genie.test/contracts/', RECEIPTS.'/../');
    $result = $validator->validate(json_decode(json_encode($value, JSON_THROW_ON_ERROR)), "https://pos.genie.test/contracts/{$path}");

    return $result->isValid() ? [] : array_keys((new ErrorFormatter)->format($result->error()));
}

it('makes the receipt each shared case expects', function (array $case) {
    $receipt = ReceiptDocument::of(OrderDocument::fromArray($case['order']), receiptContext($case['context']), $case['payment_id']);

    expect(SyncCases::canonical($receipt))->toBe(SyncCases::canonical($case['expected']));
})->with(receiptCases());

it('holds each case to the schemas: the order to the order document, the receipt to the receipt document', function (array $case) {
    expect(contractErrors($case['order'], 'sync/order.schema.json'))->toBe([])
        ->and(contractErrors($case['expected'], 'receipts/receipt.schema.json'))->toBe([]);
})->with(receiptCases());
