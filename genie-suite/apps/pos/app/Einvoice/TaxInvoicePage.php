<?php

namespace App\Einvoice;

use App\Domain\Einvoice\Address;
use App\Domain\Sync\Time;
use App\Models\Supplier;
use App\Models\TaxInvoice;

/**
 * The buyer's copy of a tax invoice or refund note (B14a), as the page `/i/{token}` and its email show it
 * (resources/contracts/receipts/tax-invoice-page.schema.json): read from the document submitted to LHDN, so the copy
 * says what LHDN has. The buyer's name, TIN and address; never their phone or email. Amounts in sen: the document's
 * two-place amounts times 100 (decoded as floats, exact at two places for any sale's size).
 */
final class TaxInvoicePage
{
    /** @return array<string, mixed> */
    public static function document(TaxInvoice $invoice): array
    {
        $supplier = Supplier::query()->withoutGlobalScope('tenant')->findOrFail($invoice->supplier_id);
        $buyer = $invoice->buyer();
        $ubl = $invoice->document === null ? null : json_decode($invoice->document, true, flags: JSON_THROW_ON_ERROR)['Invoice'][0];
        $of = $invoice->references_id === null ? null : TaxInvoice::query()->withoutGlobalScope('tenant')->whereKey($invoice->references_id)->value('number');

        return [
            'kind' => $invoice->kind->value,
            'number' => $invoice->number,
            'invoice_number' => $of,
            'status' => $invoice->status->value,
            'issued_at' => Time::nullable($invoice->issued_at),
            'validated_at' => Time::nullable($invoice->validated_at),
            'validation_url' => $invoice->validation_url,
            'currency' => 'MYR',
            'supplier' => [
                'name' => $supplier->name,
                'tin' => $supplier->tin,
                'sst_no' => $supplier->sst_no,
                'address' => self::address(Address::fromArray($supplier->address)),
                'phone' => $supplier->phone,
                'email' => $supplier->email,
            ],
            'buyer' => $buyer === null ? null : [
                'name' => $buyer->name,
                'tin' => $buyer->tin,
                'sst_no' => $buyer->sstNo,
                'address' => self::address($buyer->address),
            ],
            'lines' => $ubl === null ? [] : array_map(fn (array $line) => [
                'description' => $line['Item'][0]['Description'][0]['_'],
                'quantity' => (int) $line['InvoicedQuantity'][0]['_'],
                'unit_price' => self::sen($line['Price'][0]['PriceAmount'][0]['_']),
                'discount' => self::sen(array_sum(array_map(fn (array $allowance) => $allowance['Amount'][0]['_'], $line['AllowanceCharge'] ?? []))),
                'amount' => self::sen($line['LineExtensionAmount'][0]['_']),
            ], $ubl['InvoiceLine']),
            'adjustments' => $ubl === null ? [] : array_map(fn (array $adjustment) => [
                'reason' => $adjustment['AllowanceChargeReason'][0]['_'],
                'amount' => ($adjustment['ChargeIndicator'][0]['_'] ? 1 : -1) * self::sen($adjustment['Amount'][0]['_']),
            ], $ubl['AllowanceCharge'] ?? []),
            'totals' => $ubl === null ? null : self::totals($ubl),
        ];
    }

    /**
     * @param  array<string, mixed>  $ubl
     * @return array{subtotal: int, tax_exclusive: int, tax: int, tax_inclusive: int, rounding: int, payable: int}
     */
    private static function totals(array $ubl): array
    {
        $total = $ubl['LegalMonetaryTotal'][0];

        return [
            'subtotal' => self::sen($total['LineExtensionAmount'][0]['_']),
            'tax_exclusive' => self::sen($total['TaxExclusiveAmount'][0]['_']),
            'tax' => self::sen($ubl['TaxTotal'][0]['TaxAmount'][0]['_']),
            'tax_inclusive' => self::sen($total['TaxInclusiveAmount'][0]['_']),
            'rounding' => self::sen($total['PayableRoundingAmount'][0]['_'] ?? 0),
            'payable' => self::sen($total['PayableAmount'][0]['_']),
        ];
    }

    /** @return list<string> */
    private static function address(Address $address): array
    {
        return [...$address->lines(), trim("{$address->postcode} {$address->city}")];
    }

    private static function sen(int|float $amount): int
    {
        return (int) round($amount * 100);
    }
}
