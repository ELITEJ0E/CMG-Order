<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Bill\Bill;
use App\Domain\Bill\BillCalculator;
use App\Domain\Bill\BillLine;
use App\Domain\Bill\Charges;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\BillTotals;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDiscount;
use App\Domain\Order\OrderLine;
use App\Domain\Order\SoldOption;
use App\Domain\Payment\Payment;
use App\Domain\Payment\Tender;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/**
 * An e-invoice as LHDN's MyInvois takes it (B14a, B14c): UBL 2.1 in LHDN's JSON form, document version 1.0 (unsigned; B14b
 * signs 1.1). Every element is a list of objects whose `_` is the value; amounts are `Decimal`s, written by `encode()`
 * as two-decimal numbers. The mapping, each point an [LHDN: check] listed in resources/contracts/einvoice/README.md:
 *
 * - An **invoice** (type 01) is the order as sold: the device's `bill` stands (ADR-050), never `serverBill`. One
 *   `InvoiceLine` per charged line: its quantity, unit price (item and options), its item discount as the line's
 *   allowance, its line extension the gross less that discount. The bill discount is the document's allowance (what
 *   the lines' extensions come to beyond the bill's net), the service charge its charge. The tax is the bill's to the
 *   sen, service tax (`02`) at the outlet's rate on the taxed lines' net plus the service charge; lines the tax does
 *   not apply to are `06` (not applicable). Each taxed line's tax and taxable amount are its share by largest
 *   remainder of the document's, weighted by its net on the server's working of the bill (B11's way for the CDP).
 *   Cash rounding is `PayableRoundingAmount`; `PaymentMeans` the tenders paid with.
 * - A **refund note** (type 04) is one sale refund of an invoiced order (B8), referencing the invoice's number and
 *   LHDN UUID: the refunded units, their extensions the refund's net shared by their gross (its discounts folded into
 *   the lines), its service charge and tax as the refund's `bill` has them, its cash rounding, the tenders paid back by.
 * - With no buyer (B14c), the buyer is General Public: a sale above RM 10,000 nobody asked an invoice for, and its
 *   refund notes.
 * - A **credit note** (type 02, B14c) is what an invoice still stands for once its refund notes are taken off.
 * - A **consolidated invoice** (type 01) and a **consolidated refund note** (type 04, B14c) are an outlet's month of
 *   sales, or refunds of them, nobody asked an invoice for: one line per counter per day per run of receipts
 *   (`Consolidation`), each line's tax its receipts' own, General Public as the buyer, the month as `InvoicePeriod`.
 *
 * Pure, server-only: the device never builds one, so it is not in pos_rules.
 */
final class EinvoiceDocument
{
    public const string VERSION = '1.0';

    public const string INVOICE = '01';

    public const string CREDIT_NOTE = '02';

    public const string REFUND_NOTE = '04';

    /** LHDN's classification for what a restaurant sells [LHDN: check]: `022` others. */
    public const string CLASSIFICATION = '022';

    /** LHDN's classification for every line of a consolidated e-invoice and its refund note [LHDN: check 15]. */
    public const string CONSOLIDATED = '004';

    /** The buyer of a consolidated or general-public e-invoice [LHDN: check 14]: LHDN's general public TIN. */
    public const string GENERAL_PUBLIC_TIN = 'EI00000000010';

    public const string GENERAL_PUBLIC_NAME = 'General Public';

    /** A consolidated e-invoice's billing period description [LHDN: check 18]. */
    public const string MONTHLY = 'Monthly';

    private const string SERVICE_TAX = '02';

    private const string NOT_APPLICABLE = '06';

    private const string NONE = 'NA';

    /**
     * The order's invoice: to its buyer, or with none to General Public (B14c, a sale above RM 10,000 with no buyer).
     *
     * @return array<string, mixed>
     */
    public static function invoice(Order $order, Charges $charges, Supplier $supplier, ?Buyer $buyer, string $number, DateTimeImmutable $issuedAt): array
    {
        if (! $order->status->isSold()) {
            throw new LogicException("Order {$order->id} is not sold: it has no invoice yet.");
        }
        $server = self::serverBill($order, $charges);
        $taxed = self::taxedLines($server, $charges, $order->bill->tax);
        $lines = [];
        foreach ($order->lines as $line) {
            $figures = $server->line($line->id);
            if (! $line->status->isCharged() || $figures === null) {
                continue;
            }
            $itemDiscounts = self::itemDiscounts($order, $server, $line->id);
            $discount = Money::sum(array_column($itemDiscounts, 'amount'));
            $lines[] = [
                'description' => self::description($line),
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice(),
                'gross' => $figures->gross,
                'allowance' => $discount,
                'allowance_reason' => implode(', ', array_column($itemDiscounts, 'name')),
                'extension' => $figures->gross->subtract($discount),
                'taxed' => in_array($line->id, $taxed, true),
                'base' => $figures->net,
            ];
        }

        $billDiscounts = array_values(array_filter($order->discounts, fn (OrderDiscount $discount) => $discount->isBillLevel()));

        return self::document(
            typeCode: self::INVOICE,
            number: $number,
            issuedAt: $issuedAt,
            supplier: $supplier,
            buyer: $buyer,
            reference: null,
            lines: $lines,
            net: $order->bill->net,
            serviceCharge: $order->bill->serviceCharge,
            tax: $order->bill->tax,
            total: $order->bill->total,
            rounding: self::saleRounding($order),
            taxRate: $charges->taxRate,
            discountReason: $billDiscounts === [] ? 'Discount' : implode(', ', array_map(fn (OrderDiscount $discount) => $discount->name, $billDiscounts)),
            tenders: array_map(fn (Payment $payment) => $payment->tender, self::salePayments($order)),
        );
    }

    /**
     * A refund note for one sale refund of the order, against its invoice (General Public's when `$buyer` is null).
     *
     * @return array<string, mixed>
     */
    public static function refundNote(Order $order, Refund $refund, Charges $charges, Supplier $supplier, ?Buyer $buyer, string $number, DateTimeImmutable $issuedAt, string $invoiceNumber, string $invoiceUuid): array
    {
        if ($refund->kind !== RefundKind::Sale || $refund->bill === null) {
            throw new LogicException("Refund {$refund->id} pays back a payment: it refunds nothing the invoice sold.");
        }

        $server = self::serverBill($order, $charges);
        $taxed = self::taxedLines($server, $charges, $refund->bill->tax);
        $refunded = [];
        foreach ($refund->lines as $refundedLine) {
            $line = $order->line($refundedLine->lineId) ?? throw new LogicException("Order {$order->id} has no line {$refundedLine->lineId}.");
            $refunded[] = [$line, $refundedLine->quantity, $line->unitPrice()->multiply($refundedLine->quantity)];
        }
        $weights = array_map(fn (array $row) => $row[2]->sen, $refunded);
        $extensions = $refunded === [] ? [] : (array_sum($weights) === 0 ? array_map(fn () => Money::zero(), $weights) : $refund->bill->net->allocate($weights));

        $lines = [];
        foreach ($refunded as $index => [$line, $quantity, $gross]) {
            $extension = $extensions[$index];
            $lines[] = [
                'description' => self::description($line),
                'quantity' => $quantity,
                'unit_price' => $line->unitPrice(),
                'gross' => $gross,
                'allowance' => $gross->subtract($extension)->max(Money::zero()),
                'allowance_reason' => 'Discount',
                'extension' => $extension,
                'taxed' => in_array($line->id, $taxed, true),
                'base' => $extension,
            ];
        }

        return self::document(
            typeCode: self::REFUND_NOTE,
            number: $number,
            issuedAt: $issuedAt,
            supplier: $supplier,
            buyer: $buyer,
            reference: ['number' => $invoiceNumber, 'uuid' => $invoiceUuid],
            lines: $lines,
            net: $refund->bill->net,
            serviceCharge: $refund->bill->serviceCharge,
            tax: $refund->bill->tax,
            total: $refund->bill->total,
            rounding: $refund->rounding(),
            taxRate: $charges->taxRate,
            discountReason: 'Discount',
            tenders: array_map(fn (RefundPart $part) => $part->tender, $refund->parts),
        );
    }

    /**
     * A credit note (type 02, B14c) for what the invoice still stands for, after 72 hours when it can no longer be
     * cancelled [LHDN: check 25, 26]: the order's units not refunded by the refund notes against the invoice
     * (`$noted`), their extensions the remaining net shared by their gross as a refund note's; the order's bill less
     * those refunds' bills; the sale's cash rounding less theirs; no payment means (no money moved).
     *
     * @param  list<Refund>  $noted  the sale refunds with a refund note against the invoice
     * @return array<string, mixed>
     */
    public static function creditNote(Order $order, array $noted, Charges $charges, Supplier $supplier, ?Buyer $buyer, string $number, DateTimeImmutable $issuedAt, string $invoiceNumber, string $invoiceUuid): array
    {
        $left = self::creditable($order, $noted);
        if ($left['units'] === [] || ! $left['bill']->total->isPositive()) {
            throw new LogicException("Order {$order->id} has nothing left to credit.");
        }

        $server = self::serverBill($order, $charges);
        $taxed = self::taxedLines($server, $charges, $left['bill']->tax);
        $weights = array_map(fn (array $row) => $row[2]->sen, $left['units']);
        $extensions = array_sum($weights) === 0 ? array_map(fn () => Money::zero(), $weights) : $left['bill']->net->allocate($weights);

        $lines = [];
        foreach ($left['units'] as $index => [$line, $quantity, $gross]) {
            $extension = $extensions[$index];
            $lines[] = [
                'description' => self::description($line),
                'quantity' => $quantity,
                'unit_price' => $line->unitPrice(),
                'gross' => $gross,
                'allowance' => $gross->subtract($extension)->max(Money::zero()),
                'allowance_reason' => 'Discount',
                'extension' => $extension,
                'taxed' => in_array($line->id, $taxed, true),
                'base' => $extension,
            ];
        }

        return self::document(
            typeCode: self::CREDIT_NOTE,
            number: $number,
            issuedAt: $issuedAt,
            supplier: $supplier,
            buyer: $buyer,
            reference: ['number' => $invoiceNumber, 'uuid' => $invoiceUuid],
            lines: $lines,
            net: $left['bill']->net,
            serviceCharge: $left['bill']->serviceCharge,
            tax: $left['bill']->tax,
            total: $left['bill']->total,
            rounding: $left['rounding'],
            taxRate: $charges->taxRate,
            discountReason: 'Discount',
            tenders: [],
        );
    }

    /**
     * What an invoice of the order still stands for once the refunds noted against it are taken off (B14c): the units
     * left of each charged line, as [line, quantity, gross]; the bill left; the cash rounding left.
     *
     * @param  list<Refund>  $noted
     * @return array{units: list<array{0: OrderLine, 1: int, 2: Money}>, bill: BillTotals, rounding: Money}
     */
    public static function creditable(Order $order, array $noted): array
    {
        $refunded = [];
        $figures = array_fill_keys(BillTotals::FIELDS, 0);
        foreach ($order->bill->toArray() as $field => $sen) {
            $figures[$field] = $sen;
        }
        $rounding = self::saleRounding($order);
        foreach ($noted as $refund) {
            foreach ($refund->lines as $refundedLine) {
                $refunded[$refundedLine->lineId] = ($refunded[$refundedLine->lineId] ?? 0) + $refundedLine->quantity;
            }
            foreach (($refund->bill ?? BillTotals::zero())->toArray() as $field => $sen) {
                $figures[$field] -= $sen;
            }
            $rounding = $rounding->subtract($refund->rounding());
        }

        $units = [];
        foreach ($order->lines as $line) {
            $quantity = $line->quantity - ($refunded[$line->id] ?? 0);
            if ($line->status->isCharged() && $quantity > 0) {
                $units[] = [$line, $quantity, $line->unitPrice()->multiply($quantity)];
            }
        }

        return ['units' => $units, 'bill' => BillTotals::fromArray($figures), 'rounding' => $rounding];
    }

    /**
     * An outlet's consolidated e-invoice for a month (type 01, B14c) [LHDN: check 13–21]: to General Public, its lines
     * the runs of receipts (Consolidation::lines), each quantity 1 with its sums: gross as the price, the discounts
     * as its allowance, the net as its extension, its tax and taxable amount the receipts' own (not shared out). The
     * service charge is the document's charge, with no bill allowance; the sales' cash rounding; every tender used;
     * the month as its `InvoicePeriod`.
     *
     * @param  list<ConsolidatedLine>  $lines
     * @param  list<Tender>  $tenders
     * @return array<string, mixed>
     */
    public static function consolidated(array $lines, Money $rounding, array $tenders, Rate $taxRate, Supplier $supplier, string $number, DateTimeImmutable $issuedAt, string $periodStart, string $periodEnd): array
    {
        return self::consolidatedDocument(self::INVOICE, null, $lines, $rounding, $tenders, $taxRate, $supplier, $number, $issuedAt, $periodStart, $periodEnd);
    }

    /**
     * A consolidated refund note (type 04, B14c) [LHDN: check 22]: refunds of sales in one consolidated e-invoice,
     * laid out as its lines, referencing it.
     *
     * @param  list<ConsolidatedLine>  $lines
     * @param  list<Tender>  $tenders
     * @return array<string, mixed>
     */
    public static function consolidatedRefundNote(array $lines, Money $rounding, array $tenders, Rate $taxRate, Supplier $supplier, string $number, DateTimeImmutable $issuedAt, string $periodStart, string $periodEnd, string $invoiceNumber, string $invoiceUuid): array
    {
        return self::consolidatedDocument(self::REFUND_NOTE, ['number' => $invoiceNumber, 'uuid' => $invoiceUuid], $lines, $rounding, $tenders, $taxRate, $supplier, $number, $issuedAt, $periodStart, $periodEnd);
    }

    /** @return list<Payment> the payments of the sale: not those taken after another device completed the order */
    public static function salePayments(Order $order): array
    {
        $late = array_map(
            fn (Flag $flag) => $flag->detail['payment_id'] ?? null,
            array_filter($order->flags, fn (Flag $flag) => $flag->code === FlagCode::PaymentAfterCompletion),
        );

        return array_values(array_filter($order->payments, fn (Payment $payment) => ! in_array($payment->id, $late, true)));
    }

    /** The sale payments' cash rounding, less what was paid back of it with a payment (B10's checkout refunds). */
    public static function saleRounding(Order $order): Money
    {
        $sales = self::salePayments($order);
        $ids = array_map(fn (Payment $payment) => $payment->id, $sales);
        $paidBack = [];
        foreach ($order->refunds as $refund) {
            if ($refund->kind === RefundKind::Payment) {
                foreach ($refund->parts as $part) {
                    if (in_array($part->paymentId, $ids, true)) {
                        $paidBack[] = $part->rounding;
                    }
                }
            }
        }

        return Money::sum(array_map(fn (Payment $payment) => $payment->rounding, $sales))->subtract(Money::sum($paidBack));
    }

    /**
     * The exact bytes hashed and submitted: unescaped slashes and Unicode, each `Decimal` a two-decimal number.
     *
     * @param  array<string, mixed>  $document
     */
    public static function encode(array $document): string
    {
        $json = json_encode($document, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return (string) preg_replace_callback(Decimal::MARKER, fn (array $match) => Decimal::write((int) $match[1]), $json);
    }

    /** The SHA-256 of the encoded document, in hex: the submission's `documentHash` [LHDN: check]. */
    public static function hash(string $encoded): string
    {
        return hash('sha256', $encoded);
    }

    /**
     * A line's `tax`, `taxable` and `untaxed`, given on every line (the consolidated documents), are its own: the
     * document's service-tax subtotal is their sum and its not-applicable one the untaxed sum, nothing shared out.
     * Absent (the order's documents), the document's tax and taxable amount are shared out over the taxed lines.
     *
     * @param  array{number: string, uuid: string}|null  $reference
     * @param  list<array{description: string, quantity: int, unit_price: Money, gross: Money, allowance: Money, allowance_reason: string, extension: Money, taxed: bool, base: Money, tax?: Money, taxable?: Money, untaxed?: Money, classification?: string}>  $lines
     * @param  list<Tender>  $tenders
     * @param  array{start: string, end: string, description: string}|null  $period
     * @return array<string, mixed>
     */
    private static function document(
        string $typeCode,
        string $number,
        DateTimeImmutable $issuedAt,
        Supplier $supplier,
        ?Buyer $buyer,
        ?array $reference,
        array $lines,
        Money $net,
        Money $serviceCharge,
        Money $tax,
        Money $total,
        Money $rounding,
        Rate $taxRate,
        string $discountReason,
        array $tenders,
        ?array $period = null,
    ): array {
        $taxExclusive = $net->add($serviceCharge);
        $given = $lines !== [] && array_key_exists('tax', $lines[0]);
        if ($given) {
            // Each line's own tax and taxable amount (a consolidated document's sums).
            $taxShares = array_map(fn (array $line) => $line['tax'], $lines);
            $taxableShares = array_map(fn (array $line) => $line['taxable'], $lines);
            $taxable = Money::sum($taxableShares);
            $untaxedBase = Money::sum(array_map(fn (array $line) => $line['untaxed'], $lines));
        } else {
            $untaxedBase = Money::sum(array_map(fn (array $line) => $line['base'], array_values(array_filter($lines, fn (array $line) => ! $line['taxed']))));
            $untaxedBase = $untaxedBase->min($taxExclusive)->max(Money::zero());
            $taxable = $taxExclusive->subtract($untaxedBase);

            // The taxed lines' shares of the document's tax and taxable amount, by their net.
            $weights = array_map(fn (array $line) => $line['taxed'] ? max($line['base']->sen, 0) : 0, $lines);
            if ($weights !== [] && array_sum($weights) === 0) {
                $weights = array_map(fn (array $line) => $line['taxed'] ? max($line['gross']->sen, 0) : 0, $lines);
            }
            $canShare = $weights !== [] && array_sum($weights) > 0;
            $taxShares = $canShare ? $tax->allocate($weights) : array_map(fn () => Money::zero(), $lines);
            $taxableShares = $canShare ? $taxable->allocate($weights) : array_map(fn () => Money::zero(), $lines);
        }

        $invoiceLines = [];
        foreach ($lines as $index => $line) {
            $invoiceLine = [
                'ID' => self::value((string) ($index + 1)),
                'InvoicedQuantity' => [['_' => $line['quantity'], 'unitCode' => 'C62']],
                'LineExtensionAmount' => self::amount($line['extension']),
            ];
            if ($line['allowance']->isPositive()) {
                $invoiceLine['AllowanceCharge'] = [self::allowanceCharge(false, $line['allowance_reason'] === '' ? 'Discount' : $line['allowance_reason'], $line['allowance'])];
            }
            if ($given) {
                $lineSubtotals = [];
                if ($taxableShares[$index]->isPositive() || ! $taxShares[$index]->isZero()) {
                    $lineSubtotals[] = self::taxSubtotal($taxableShares[$index], $taxShares[$index], $taxRate, self::SERVICE_TAX);
                }
                if ($line['untaxed']->isPositive() || $lineSubtotals === []) {
                    $lineSubtotals[] = self::taxSubtotal($line['untaxed'], Money::zero(), Rate::zero(), self::NOT_APPLICABLE);
                }
                $invoiceLine['TaxTotal'] = [['TaxAmount' => self::amount($taxShares[$index]), 'TaxSubtotal' => $lineSubtotals]];
            } else {
                $invoiceLine['TaxTotal'] = [[
                    'TaxAmount' => self::amount($line['taxed'] ? $taxShares[$index] : Money::zero()),
                    'TaxSubtotal' => [$line['taxed']
                        ? self::taxSubtotal($taxableShares[$index], $taxShares[$index], $taxRate, self::SERVICE_TAX)
                        : self::taxSubtotal($line['base'], Money::zero(), Rate::zero(), self::NOT_APPLICABLE)],
                ]];
            }
            $invoiceLine['Item'] = [[
                'CommodityClassification' => [['ItemClassificationCode' => [['_' => $line['classification'] ?? self::CLASSIFICATION, 'listID' => 'CLASS']]]],
                'Description' => self::value($line['description']),
            ]];
            $invoiceLine['Price'] = [['PriceAmount' => self::amount($line['unit_price'])]];
            $invoiceLine['ItemPriceExtension'] = [['Amount' => self::amount($line['gross'])]];
            $invoiceLines[] = $invoiceLine;
        }

        $extensions = Money::sum(array_map(fn (array $line) => $line['extension'], $lines));
        // What the lines come to beyond the bill's net is the bill discount; short of it (a bill the device worked
        // otherwise), a charge, so the totals are the bill's to the sen.
        $billAllowance = $extensions->subtract($net);
        $allowances = [];
        if ($billAllowance->isPositive()) {
            $allowances[] = self::allowanceCharge(false, $discountReason, $billAllowance);
        }
        if ($billAllowance->isNegative()) {
            $allowances[] = self::allowanceCharge(true, 'Bill adjustment', $billAllowance->negate());
        }
        if ($serviceCharge->isPositive()) {
            $allowances[] = self::allowanceCharge(true, 'Service charge', $serviceCharge);
        }

        // Service tax on the taxed lines and the service charge, and the rest not applicable; with no taxed line
        // (an outlet charging no SST), the whole of it not applicable.
        $anyTaxed = $given ? $taxable->isPositive() || ! $tax->isZero() : in_array(true, array_column($lines, 'taxed'), true);
        $subtotals = $anyTaxed
            ? [self::taxSubtotal($taxable, $tax, $taxRate, self::SERVICE_TAX)]
            : [self::taxSubtotal($taxExclusive, Money::zero(), Rate::zero(), self::NOT_APPLICABLE)];
        if ($anyTaxed && $untaxedBase->isPositive()) {
            $subtotals[] = self::taxSubtotal($untaxedBase, Money::zero(), Rate::zero(), self::NOT_APPLICABLE);
        }

        $utc = $issuedAt->setTimezone(new DateTimeZone('UTC'));
        $invoice = [
            'ID' => self::value($number),
            'IssueDate' => self::value($utc->format('Y-m-d')),
            'IssueTime' => self::value($utc->format('H:i:s').'Z'),
            'InvoiceTypeCode' => [['_' => $typeCode, 'listVersionID' => self::VERSION]],
            'DocumentCurrencyCode' => self::value(Money::CURRENCY),
            'TaxCurrencyCode' => self::value(Money::CURRENCY),
        ];
        if ($period !== null) {
            $invoice['InvoicePeriod'] = [[
                'StartDate' => self::value($period['start']),
                'EndDate' => self::value($period['end']),
                'Description' => self::value($period['description']),
            ]];
        }
        if ($reference !== null) {
            $invoice['BillingReference'] = [['InvoiceDocumentReference' => [[
                'ID' => self::value($reference['number']),
                'UUID' => self::value($reference['uuid']),
            ]]]];
        }
        $invoice['AccountingSupplierParty'] = [['Party' => [self::supplierParty($supplier)]]];
        $invoice['AccountingCustomerParty'] = [['Party' => [self::buyerParty($buyer)]]];
        $means = array_values(array_unique(array_map(fn (Tender $tender) => self::paymentMeans($tender), $tenders)));
        if ($means !== []) {
            $invoice['PaymentMeans'] = array_map(fn (string $code) => ['PaymentMeansCode' => self::value($code)], $means);
        }
        if ($allowances !== []) {
            $invoice['AllowanceCharge'] = $allowances;
        }
        $invoice['TaxTotal'] = [['TaxAmount' => self::amount($tax), 'TaxSubtotal' => $subtotals]];
        $invoice['LegalMonetaryTotal'] = [[
            'LineExtensionAmount' => self::amount($extensions),
            'TaxExclusiveAmount' => self::amount($taxExclusive),
            'TaxInclusiveAmount' => self::amount($total),
            'AllowanceTotalAmount' => self::amount($billAllowance->max(Money::zero())),
            'ChargeTotalAmount' => self::amount($serviceCharge->add($billAllowance->negate()->max(Money::zero()))),
            'PayableRoundingAmount' => self::amount($rounding),
            'PayableAmount' => self::amount($total->add($rounding)),
        ]];
        $invoice['InvoiceLine'] = $invoiceLines;

        return [
            '_D' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
            '_A' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
            '_B' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
            'Invoice' => [$invoice],
        ];
    }

    /**
     * @param  array{number: string, uuid: string}|null  $reference
     * @param  list<ConsolidatedLine>  $lines
     * @param  list<Tender>  $tenders
     * @return array<string, mixed>
     */
    private static function consolidatedDocument(string $typeCode, ?array $reference, array $lines, Money $rounding, array $tenders, Rate $taxRate, Supplier $supplier, string $number, DateTimeImmutable $issuedAt, string $periodStart, string $periodEnd): array
    {
        if ($lines === []) {
            throw new LogicException('A consolidated document needs at least one receipt.');
        }
        $sum = fn (string $field) => Money::sum(array_map(fn (ConsolidatedLine $line) => $line->{$field}, $lines));

        return self::document(
            typeCode: $typeCode,
            number: $number,
            issuedAt: $issuedAt,
            supplier: $supplier,
            buyer: null,
            reference: $reference,
            lines: array_map(fn (ConsolidatedLine $line) => [
                'description' => $line->description,
                'quantity' => 1,
                'unit_price' => $line->gross,
                'gross' => $line->gross,
                'allowance' => $line->discount,
                'allowance_reason' => 'Discount',
                'extension' => $line->net,
                'taxed' => ! $line->tax->isZero(),
                'base' => $line->net,
                'tax' => $line->tax,
                'taxable' => $line->taxable,
                'untaxed' => $line->untaxed,
                'classification' => self::CONSOLIDATED,
            ], $lines),
            net: $sum('net'),
            serviceCharge: $sum('serviceCharge'),
            tax: $sum('tax'),
            total: $sum('net')->add($sum('serviceCharge'))->add($sum('tax')),
            rounding: $rounding,
            taxRate: $taxRate,
            discountReason: 'Discount',
            tenders: $tenders,
            period: ['start' => $periodStart, 'end' => $periodEnd, 'description' => self::MONTHLY],
        );
    }

    private static function serverBill(Order $order, Charges $charges): Bill
    {
        return (new BillCalculator($charges))->calculate(
            $order->type,
            array_map(fn (OrderLine $line) => $line->toLine(), $order->lines),
            array_map(fn (OrderDiscount $discount) => $discount->toDiscount(), $order->discounts),
        );
    }

    /**
     * The lines the tax applies to: none when the outlet charges none; every line when the device's bill has tax the
     * server's working puts on no line (a bill that differs), so the tax still lands on a line.
     *
     * @return list<string> line IDs
     */
    private static function taxedLines(Bill $server, Charges $charges, Money $tax): array
    {
        $taxed = $charges->taxRate->isZero() && $tax->isZero()
            ? []
            : array_map(fn (BillLine $line) => $line->lineId, array_values(array_filter($server->lines, fn (BillLine $line) => $line->taxed)));

        return $taxed === [] && ! $tax->isZero() ? array_map(fn (BillLine $line) => $line->lineId, $server->lines) : $taxed;
    }

    /** @return list<array{name: string, amount: Money}> the item discounts that came off the line */
    private static function itemDiscounts(Order $order, Bill $server, string $lineId): array
    {
        $discounts = [];
        foreach ($server->discounts as $applied) {
            if ($applied->lineId === $lineId && $applied->amount->isPositive()) {
                $discounts[] = ['name' => $order->discount($applied->discountId)?->name ?? 'Discount', 'amount' => $applied->amount];
            }
        }

        return $discounts;
    }

    /** The item's name and its options, as the receipt shows them: "Kopi O (Less sugar, 2× Extra shot)". */
    private static function description(OrderLine $line): string
    {
        $options = array_map(fn (SoldOption $option) => $option->quantity > 1 ? "{$option->quantity}× {$option->name}" : $option->name, $line->options);
        $description = $options === [] ? $line->name : $line->name.' ('.implode(', ', $options).')';

        return mb_substr($description, 0, 300);
    }

    /** LHDN's payment modes [LHDN: check]: 01 cash, 03 bank transfer (DuitNow), 04 credit card, 06 e-wallet. */
    private static function paymentMeans(Tender $tender): string
    {
        return match ($tender) {
            Tender::Cash => '01',
            Tender::DuitNow => '03',
            Tender::Card => '04',
            Tender::EWallet => '06',
        };
    }

    /** @return array<string, mixed> */
    private static function supplierParty(Supplier $supplier): array
    {
        return [
            'IndustryClassificationCode' => [['_' => $supplier->msicCode, 'name' => $supplier->businessActivity]],
            'PartyIdentification' => [
                self::identification($supplier->tin, 'TIN'),
                self::identification($supplier->idValue, $supplier->idType->value),
                self::identification($supplier->sstNo ?? self::NONE, 'SST'),
                self::identification($supplier->tourismTaxNo ?? self::NONE, 'TTX'),
            ],
            'PostalAddress' => [self::address($supplier->address)],
            'PartyLegalEntity' => [['RegistrationName' => self::value($supplier->name)]],
            'Contact' => [['Telephone' => self::value($supplier->phone), 'ElectronicMail' => self::value($supplier->email)]],
        ];
    }

    /**
     * The buyer's party; with none, General Public as LHDN has it [LHDN: check 14].
     *
     * @return array<string, mixed>
     */
    private static function buyerParty(?Buyer $buyer): array
    {
        if ($buyer === null) {
            return [
                'PartyIdentification' => [
                    self::identification(self::GENERAL_PUBLIC_TIN, 'TIN'),
                    self::identification(self::NONE, 'BRN'),
                    self::identification(self::NONE, 'SST'),
                ],
                'PostalAddress' => [self::address(new Address(self::NONE, null, null, self::NONE, self::NONE, '17', 'MYS'))],
                'PartyLegalEntity' => [['RegistrationName' => self::value(self::GENERAL_PUBLIC_NAME)]],
                'Contact' => [['Telephone' => self::value(self::NONE), 'ElectronicMail' => self::value(self::NONE)]],
            ];
        }

        return [
            'PartyIdentification' => [
                self::identification($buyer->tin, 'TIN'),
                self::identification($buyer->idValue, $buyer->idType->value),
                self::identification($buyer->sstNo ?? self::NONE, 'SST'),
            ],
            'PostalAddress' => [self::address($buyer->address)],
            'PartyLegalEntity' => [['RegistrationName' => self::value($buyer->name)]],
            'Contact' => [['Telephone' => self::value($buyer->phone), 'ElectronicMail' => self::value($buyer->email ?? self::NONE)]],
        ];
    }

    /** @return array<string, mixed> */
    private static function address(Address $address): array
    {
        return [
            'CityName' => self::value($address->city),
            'PostalZone' => self::value($address->postcode),
            'CountrySubentityCode' => self::value($address->stateCode),
            'AddressLine' => array_map(fn (string $line) => ['Line' => self::value($line)], $address->lines()),
            'Country' => [['IdentificationCode' => [['_' => $address->countryCode, 'listID' => 'ISO3166-1', 'listAgencyID' => '6']]]],
        ];
    }

    /** @return array<string, mixed> */
    private static function identification(string $id, string $scheme): array
    {
        return ['ID' => [['_' => $id, 'schemeID' => $scheme]]];
    }

    /** @return array<string, mixed> */
    private static function allowanceCharge(bool $charge, string $reason, Money $amount): array
    {
        return [
            'ChargeIndicator' => self::value($charge),
            'AllowanceChargeReason' => self::value(mb_substr($reason, 0, 300)),
            'Amount' => self::amount($amount),
        ];
    }

    /** @return array<string, mixed> */
    private static function taxSubtotal(Money $taxable, Money $tax, Rate $rate, string $category): array
    {
        return [
            'TaxableAmount' => self::amount($taxable),
            'TaxAmount' => self::amount($tax),
            'Percent' => self::value(Decimal::percent($rate)),
            'TaxCategory' => [[
                'ID' => self::value($category),
                'TaxScheme' => [['ID' => [['_' => 'OTH', 'schemeID' => 'UN/ECE 5153', 'schemeAgencyID' => '6']]]],
            ]],
        ];
    }

    /** @return list<array{_: mixed}> */
    private static function value(mixed $value): array
    {
        return [['_' => $value]];
    }

    /** @return list<array{_: Decimal, currencyID: string}> */
    private static function amount(Money $amount): array
    {
        return [['_' => Decimal::money($amount), 'currencyID' => Money::CURRENCY]];
    }
}
