<?php

declare(strict_types=1);

use App\Domain\Bill\Charges;
use App\Domain\Einvoice\Buyer;
use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Einvoice\Consolidation;
use App\Domain\Einvoice\EinvoiceDocument;
use App\Domain\Einvoice\Supplier;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use App\Domain\Payment\Tender;

/*
 * An e-invoice as LHDN's MyInvois takes it (B14a, B14c): the golden cases in resources/contracts/einvoice/cases, each
 * an order (or a consolidated document's entries) and the document it makes, and the sums every document holds to its
 * bill.
 */

/** @return array<string, list<array<string, mixed>>> */
function einvoiceCases(): array
{
    $cases = [];
    foreach (glob(dirname(__DIR__, 4).'/resources/contracts/einvoice/cases/*.json') ?: [] as $file) {
        $cases[basename($file, '.json')] = [json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)];
    }

    return $cases;
}

/**
 * The document a case makes, by its `kind`: none is B14a's (an invoice to its buyer, or a refund note when it names a
 * refund); B14c's kinds name theirs.
 *
 * @param  array<string, mixed>  $case
 */
function einvoiceOf(array $case): array
{
    $charges = new Charges(
        Rate::basisPoints($case['charges']['service_charge_bp']),
        $case['charges']['service_charge_on_takeaway'],
        Rate::basisPoints($case['charges']['tax_bp']),
        $case['charges']['tax_on_takeaway'],
    );
    $supplier = Supplier::fromArray($case['supplier']);
    $issuedAt = new DateTimeImmutable($case['issued_at']);
    $kind = $case['kind'] ?? (isset($case['refund_id']) ? 'refund_note' : 'invoice');

    if (in_array($kind, ['consolidated_invoice', 'consolidated_refund_note'], true)) {
        $entries = array_map(einvoiceEntry(...), $case['entries']);
        $lines = Consolidation::lines($entries, $kind === 'consolidated_invoice' ? Consolidation::SALES : Consolidation::REFUNDS);
        $rounding = Money::sum(array_map(fn (ConsolidatedEntry $entry) => $entry->rounding, $entries));
        $tenders = array_merge(...array_map(fn (ConsolidatedEntry $entry) => $entry->tenders, $entries));

        return $kind === 'consolidated_invoice'
            ? EinvoiceDocument::consolidated($lines, $rounding, $tenders, $charges->taxRate, $supplier, $case['number'], $issuedAt, $case['period']['start'], $case['period']['end'])
            : EinvoiceDocument::consolidatedRefundNote($lines, $rounding, $tenders, $charges->taxRate, $supplier, $case['number'], $issuedAt, $case['period']['start'], $case['period']['end'], $case['invoice']['number'], $case['invoice']['uuid']);
    }

    $order = OrderDocument::fromArray($case['order']);
    $buyer = isset($case['buyer']) ? Buyer::fromArray($case['buyer']) : null;

    return match ($kind) {
        'invoice', 'general_public_invoice' => EinvoiceDocument::invoice($order, $charges, $supplier, $buyer, $case['number'], $issuedAt),
        'refund_note' => EinvoiceDocument::refundNote($order, $order->refund($case['refund_id']) ?? throw new LogicException("No refund {$case['refund_id']}."), $charges, $supplier, $buyer, $case['number'], $issuedAt, $case['invoice']['number'], $case['invoice']['uuid']),
        'credit_note' => EinvoiceDocument::creditNote($order, array_map(fn (string $id) => $order->refund($id) ?? throw new LogicException("No refund {$id}."), $case['noted']), $charges, $supplier, $buyer, $case['number'], $issuedAt, $case['invoice']['number'], $case['invoice']['uuid']),
    };
}

/** @param  array<string, mixed>  $entry  a consolidated case's entry */
function einvoiceEntry(array $entry): ConsolidatedEntry
{
    $bill = array_map(fn (int $sen) => Money::sen($sen), $entry['bill']);

    return new ConsolidatedEntry(
        $entry['business_date'], $entry['counter_id'], $entry['number'], $entry['display_number'],
        $bill['gross'], $bill['discount'], $bill['net'], $bill['service_charge'], $bill['tax'], $bill['total'],
        Money::sen($entry['rounding']), array_map(fn (string $tender) => Tender::from($tender), $entry['tenders']),
    );
}

/**
 * The bill a case's document stands for: the order's; a refund's; the order's less the refunds noted (a credit note:
 * with them it is the invoice); the entries' sums (a consolidated document).
 *
 * @param  array<string, mixed>  $case
 * @return array<string, int>
 */
function einvoiceBill(array $case): array
{
    $sum = function (array $bills): array {
        $total = [];
        foreach ($bills as $bill) {
            foreach ($bill as $field => $sen) {
                $total[$field] = ($total[$field] ?? 0) + $sen;
            }
        }

        return $total;
    };
    $refunds = collect($case['order']['refunds'] ?? [])->keyBy('id');

    return match ($case['kind'] ?? null) {
        'consolidated_invoice', 'consolidated_refund_note' => $sum(array_column($case['entries'], 'bill')),
        'credit_note' => array_map(
            fn (string $field) => $case['order']['bill'][$field] - ($sum(array_map(fn (string $id) => $refunds[$id]['bill'], $case['noted']))[$field] ?? 0),
            array_combine(array_keys($case['order']['bill']), array_keys($case['order']['bill'])),
        ),
        default => isset($case['refund_id']) ? $refunds[$case['refund_id']]['bill'] : $case['order']['bill'],
    };
}

/** @param  list<array<string, mixed>>  $amount */
function sen(array $amount): int
{
    return (int) round($amount[0]['_'] * 100);
}

it('makes the document each golden case expects', function (array $case) {
    expect(json_decode(EinvoiceDocument::encode(einvoiceOf($case)), true))->toEqual($case['expected']);
})->with(einvoiceCases());

it('holds the totals to the bill to the sen, and the lines to the totals', function (array $case) {
    $invoice = json_decode(EinvoiceDocument::encode(einvoiceOf($case)), true)['Invoice'][0];
    $totals = $invoice['LegalMonetaryTotal'][0];
    $bill = einvoiceBill($case);

    expect(sen($invoice['TaxTotal'][0]['TaxAmount']))->toBe($bill['tax'])
        ->and(sen($totals['TaxInclusiveAmount']))->toBe($bill['total'])
        ->and(sen($totals['TaxExclusiveAmount']))->toBe($bill['net'] + $bill['service_charge'])
        ->and(sen($totals['TaxExclusiveAmount']))->toBe(sen($totals['LineExtensionAmount']) - sen($totals['AllowanceTotalAmount']) + sen($totals['ChargeTotalAmount']))
        ->and(sen($totals['PayableAmount']))->toBe(sen($totals['TaxInclusiveAmount']) + sen($totals['PayableRoundingAmount']));

    $lines = $invoice['InvoiceLine'];
    expect(array_sum(array_map(fn (array $line) => sen($line['LineExtensionAmount']), $lines)))->toBe(sen($totals['LineExtensionAmount']))
        ->and(array_sum(array_map(fn (array $line) => sen($line['TaxTotal'][0]['TaxAmount']), $lines)))->toBe($bill['tax'])
        ->and(array_sum(array_map(fn (array $subtotal) => sen($subtotal['TaxableAmount']), $invoice['TaxTotal'][0]['TaxSubtotal'])))->toBe(sen($totals['TaxExclusiveAmount']))
        ->and(array_sum(array_map(fn (array $line) => array_sum(array_map(fn (array $subtotal) => sen($subtotal['TaxableAmount']), $line['TaxTotal'][0]['TaxSubtotal'])), $lines)))->toBe(sen($totals['TaxExclusiveAmount']));
})->with(einvoiceCases());

it('encodes the same bytes every time, amounts as two-decimal numbers, slashes and Unicode as they are', function () {
    $case = einvoiceCases()['dine-in'][0];
    $encoded = EinvoiceDocument::encode(einvoiceOf($case));

    expect(EinvoiceDocument::encode(einvoiceOf($case)))->toBe($encoded)
        ->and($encoded)->toContain('"TaxInclusiveAmount":[{"_":151.58,"currencyID":"MYR"}]')
        ->and($encoded)->toContain('"ChargeTotalAmount":[{"_":13.00,"currencyID":"MYR"}]')
        ->and($encoded)->toContain('"Percent":[{"_":6.00}]')
        ->and($encoded)->toContain('"PayableRoundingAmount":[{"_":0.02,"currencyID":"MYR"}]')
        ->and($encoded)->toContain('"_D":"urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"')
        ->and($encoded)->not->toContain('@@decimal')
        ->and(EinvoiceDocument::hash($encoded))->toMatch('/^[0-9a-f]{64}$/');
});

it('writes a negative rounding with its sign and a sen below ten padded', function () {
    $encoded = EinvoiceDocument::encode(einvoiceOf(einvoiceCases()['discounts'][0]));

    expect($encoded)->toContain('"PayableRoundingAmount":[{"_":-0.01,"currencyID":"MYR"}]')
        ->and($encoded)->toContain('"Amount":[{"_":3.56,"currencyID":"MYR"}]');
});

it('never makes an invoice of an order not sold', function () {
    $case = einvoiceCases()['takeaway'][0];
    $open = [...$case['order'], 'status' => 'open', 'closed_business_date' => null, 'closed_at' => null, 'closed_by' => null];

    expect(fn () => einvoiceOf([...$case, 'order' => $open]))->toThrow(LogicException::class);
});

it('writes General Public as the buyer of a document with none, and classifies a consolidated line 004', function () {
    $consolidated = json_decode(EinvoiceDocument::encode(einvoiceOf(einvoiceCases()['consolidated-day'][0])), true)['Invoice'][0];
    $generalPublic = json_decode(EinvoiceDocument::encode(einvoiceOf(einvoiceCases()['general-public'][0])), true)['Invoice'][0];
    $party = fn (array $invoice) => $invoice['AccountingCustomerParty'][0]['Party'][0];

    expect($party($generalPublic)['PartyIdentification'][0]['ID'][0])->toEqual(['_' => EinvoiceDocument::GENERAL_PUBLIC_TIN, 'schemeID' => 'TIN'])
        ->and($party($generalPublic)['PartyLegalEntity'][0]['RegistrationName'][0]['_'])->toBe(EinvoiceDocument::GENERAL_PUBLIC_NAME)
        ->and($party($consolidated))->toEqual($party($generalPublic))
        ->and($generalPublic['InvoiceLine'][0]['Item'][0]['CommodityClassification'][0]['ItemClassificationCode'][0]['_'])->toBe(EinvoiceDocument::CLASSIFICATION)
        ->and(collect($consolidated['InvoiceLine'])->pluck('Item.0.CommodityClassification.0.ItemClassificationCode.0._')->unique()->all())->toBe([EinvoiceDocument::CONSOLIDATED])
        ->and($consolidated['InvoicePeriod'][0]['Description'][0]['_'])->toBe(EinvoiceDocument::MONTHLY);
});

it('makes a credit note with no payment means, the cash rounding left, against its invoice', function () {
    $case = einvoiceCases()['credit-note-after-refund'][0];
    $note = json_decode(EinvoiceDocument::encode(einvoiceOf($case)), true)['Invoice'][0];
    $refund = collect($case['order']['refunds'])->firstWhere('id', $case['noted'][0]);
    $saleRounding = array_sum(array_column($case['order']['payments'], 'rounding'));

    expect($note)->not->toHaveKey('PaymentMeans')
        ->and($note['InvoiceTypeCode'][0]['_'])->toBe(EinvoiceDocument::CREDIT_NOTE)
        ->and($note['BillingReference'][0]['InvoiceDocumentReference'][0]['UUID'][0]['_'])->toBe($case['invoice']['uuid'])
        ->and(sen($note['LegalMonetaryTotal'][0]['PayableRoundingAmount']))->toBe($saleRounding - array_sum(array_column($refund['payments'], 'rounding')));
});

it('takes the refunds noted off what an invoice still stands for', function () {
    $case = einvoiceCases()['credit-note-after-refund'][0];
    $order = OrderDocument::fromArray($case['order']);
    $whole = EinvoiceDocument::creditable($order, []);

    expect($whole['bill']->total->sen)->toBe($case['order']['bill']['total'])
        ->and(EinvoiceDocument::creditable($order, [$order->refund($case['noted'][0])])['bill']->total->sen)->toBe($case['order']['bill']['total'] - collect($case['order']['refunds'])->firstWhere('id', $case['noted'][0])['bill']['total']);
});
