<?php
// Builds B14c's golden cases in resources/contracts/einvoice/cases (consolidated, general public, credit notes):
// inputs here, expected from EinvoiceDocument (reviewed by hand). Rerun after a mapping change, then review the diff.
require $argv[1].'/vendor/autoload.php';

use App\Domain\Bill\BillCalculator;
use App\Domain\Bill\Charges;
use App\Domain\Einvoice\Buyer;
use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Einvoice\Consolidation;
use App\Domain\Einvoice\EinvoiceDocument;
use App\Domain\Einvoice\Supplier;
use App\Domain\Money\CashRounding;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\BillTotals;
use App\Domain\Order\OrderDiscount;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderLine;
use App\Domain\Payment\Tender;

$root = $argv[1];
$sync = "$root/resources/contracts/sync/cases";
$out = "$root/resources/contracts/einvoice/cases";
$read = fn (string $f) => json_decode(file_get_contents("$sync/$f.json"), true);
$find = function (string $file, string $prefix) use ($read): array {
    foreach ($read($file)['cases'] as $case) {
        if (str_starts_with($case['name'], $prefix)) {
            return $case;
        }
    }
    throw new RuntimeException("no case $prefix in $file");
};
$takeaway = json_decode(file_get_contents("$out/takeaway.json"), true);
$supplier = $takeaway['supplier'];
$buyer = $takeaway['buyer'];
$charges = $takeaway['charges'];
$noSst = [...$charges, 'tax_bp' => 0];
$toCharges = fn (array $c) => new Charges(Rate::basisPoints($c['service_charge_bp']), $c['service_charge_on_takeaway'], Rate::basisPoints($c['tax_bp']), $c['tax_on_takeaway']);
$half = fn (int $sen, int $bp) => intdiv($sen * $bp + 5000, 10000);

$T1 = '0193a000-0000-7000-8000-000000000011';
$T2 = '0193a000-0000-7000-8000-000000000012';
$prefix = [$T1 => 'T1', $T2 => 'T2'];

// A sale's entry: a takeaway (no service charge) or a dine-in (10 %), SST at the rate, a discount off the gross.
$entry = function (string $date, string $counter, int $number, int $gross, string $tender, bool $dineIn = false, int $discount = 0, int $taxBp = 600) use ($half, $prefix): array {
    $net = $gross - $discount;
    $sc = $dineIn ? $half($net, 1000) : 0;
    $tax = $half($net + $sc, $taxBp);
    $total = $net + $sc + $tax;
    $rounding = $tender === 'cash' ? CashRounding::toFiveSen(Money::sen($total))->adjustment->sen : 0;

    return [
        'business_date' => $date,
        'counter_id' => $counter,
        'number' => $number,
        'display_number' => sprintf('%s-%04d', $prefix[$counter], $number),
        'bill' => ['gross' => $gross, 'discount' => $discount, 'net' => $net, 'service_charge' => $sc, 'tax' => $tax, 'total' => $total],
        'rounding' => $rounding,
        'tenders' => [$tender],
    ];
};
$fromJson = fn (array $e) => new ConsolidatedEntry(
    $e['business_date'], $e['counter_id'], $e['number'], $e['display_number'],
    Money::sen($e['bill']['gross']), Money::sen($e['bill']['discount']), Money::sen($e['bill']['net']), Money::sen($e['bill']['service_charge']), Money::sen($e['bill']['tax']), Money::sen($e['bill']['total']),
    Money::sen($e['rounding']), array_map(fn (string $t) => Tender::from($t), $e['tenders']),
);

// An open order completed: the bill the server's working, one payment of its total.
$complete = function (array $order, array $c, string $tender) use ($toCharges): array {
    $domain = OrderDocument::fromArray($order);
    $bill = (new BillCalculator($toCharges($c)))->calculate(
        $domain->type,
        array_map(fn (OrderLine $line) => $line->toLine(), $domain->lines),
        array_map(fn (OrderDiscount $discount) => $discount->toDiscount(), $domain->discounts),
    );
    $totals = BillTotals::of($bill)->toArray();
    $order['bill'] = $totals;
    $order['server_bill'] = $totals;
    $rounding = $tender === 'cash' ? CashRounding::toFiveSen($bill->total)->adjustment->sen : 0;
    $order['payments'] = [[
        'id' => '0193b000-0000-7000-8000-00000000d0e1', 'tender' => $tender, 'amount' => $bill->total->sen, 'rounding' => $rounding,
        'received' => $tender === 'cash' ? $bill->total->sen + $rounding : null, 'change' => $tender === 'cash' ? 0 : null,
        'offline' => false, 'reason' => null, 'provider' => $tender === 'card' ? 'visa' : null, 'provider_name' => $tender === 'card' ? 'Visa' : null, 'approval_code' => $tender === 'card' ? '123456' : null, 'trace_number' => null, 'reference' => null,
        'staff_id' => '0193a000-0000-7000-8000-000000000101', 'taken_at' => '2026-12-10T06:39:05.120Z', 'business_date' => '2026-12-10',
        'counter_id' => '0193a000-0000-7000-8000-000000000011', 'drawer_session_id' => $tender === 'cash' ? '0193a000-0000-7000-8000-000000000031' : null,
        'part_id' => null, 'receipt_token' => null,
    ]];
    $order['status'] = 'completed';
    $order['closed_business_date'] = '2026-12-10';
    $order['closed_at'] = '2026-12-10T06:40:05.120Z';
    $order['closed_by'] = '0193a000-0000-7000-8000-000000000101';
    $order['changed_at'] = '2026-12-10T06:40:05.120Z';
    $order['revision']++;
    OrderDocument::fromArray($order);

    return $order;
};

$files = [];

// Consolidated invoices.
$day = [];
foreach ([1, 2, 3, 4, 5, 7, 8, 9] as $n) {
    $day[] = $entry('2026-11-03', $T1, $n, 1180 * (1 + $n % 3), $n % 2 === 0 ? 'cash' : 'card');
}
$files['consolidated-day'] = ['kind' => 'consolidated_invoice', 'description' => 'One counter, one day: receipts T1-0001 to T1-0009 but T1-0006 (a full invoice) as two runs on one line; takeaway, cash and card.', 'charges' => $charges, 'entries' => $day];

$month = [];
// A sale of October synced late, carried into November's document, its line dated with its own day.
$month[] = $entry('2026-10-31', $T2, 88, 4590, 'ewallet', dineIn: true);
// 3 November at counter 1: every other receipt (the rest full invoices), so the line passes 300 characters.
for ($n = 1; $n <= 81; $n += 2) {
    $month[] = $entry('2026-11-03', $T1, $n, 1180 + 10 * $n, $n % 3 === 0 ? 'cash' : 'card', dineIn: $n % 4 === 1);
}
// 3 November at counter 2: one run, a discount.
foreach (range(1, 6) as $n) {
    $month[] = $entry('2026-11-03', $T2, $n, 2360, 'cash', dineIn: true, discount: $n === 2 ? 236 : 0);
}
// 28 November at both counters.
foreach ([419, 420, 421, 425] as $n) {
    $month[] = $entry('2026-11-28', $T1, $n, 15158 - 100 * ($n - 419), $n === 425 ? 'ewallet' : 'cash', dineIn: true);
}
$month[] = $entry('2026-11-28', $T2, 12, 990, 'card');
$files['consolidated-month'] = ['kind' => 'consolidated_invoice', 'description' => "Two counters over several days and a late sale from October (its line dated with its own day): 3 November at counter 1 has every other receipt, cut into two lines at 300 characters; dine-in and takeaway, a discount, cash rounding, cash, card and e-wallet.", 'charges' => $charges, 'entries' => $month];

$plain = [];
foreach ([1, 2, 3, 5, 6] as $n) {
    $plain[] = $entry('2026-11-04', $T1, $n, 1180 * $n, $n === 3 ? 'cash' : 'card', taxBp: 0);
}
$files['consolidated-no-sst'] = ['kind' => 'consolidated_invoice', 'description' => 'An outlet charging no SST: every line and the document not applicable (06), no tax.', 'charges' => $noSst, 'entries' => $plain];

// Refunds of receipts 421 (twice) and 425 of 28 November.
$refund = function (array $sale, int $gross) use ($half): array {
    $sc = $sale['bill']['service_charge'] > 0 ? $half($gross, 1000) : 0;
    $tax = $half($gross + $sc, 600);
    $total = $gross + $sc + $tax;
    $rounding = $sale['tenders'][0] === 'cash' ? CashRounding::toFiveSen(Money::sen($total))->adjustment->sen : 0;

    return ['bill' => ['gross' => $gross, 'discount' => 0, 'net' => $gross, 'service_charge' => $sc, 'tax' => $tax, 'total' => $total], 'rounding' => $rounding] + $sale;
};
$sales = array_values(array_filter($month, fn (array $e) => $e['business_date'] === '2026-11-28' && $e['counter_id'] === $T1));
$files['consolidated-refund-note'] = ['kind' => 'consolidated_refund_note', 'description' => 'Refunds of two receipts in one consolidated invoice, one of them refunded twice (one number, both amounts): its lines as the invoice\'s, cash rounding, the tenders paid back by; against the invoice.', 'charges' => $charges, 'entries' => [
    $refund($sales[2], 1290),
    $refund($sales[2], 2180),
    $refund($sales[3], 1180),
]];

// The order documents.
$big = $find('complete', 'a printed receipt is recorded')['state'];
foreach ($big['lines'] as $i => $line) {
    $big['lines'][$i]['quantity'] = $line['quantity'] * 900;
}
$files['general-public'] = ['kind' => 'general_public_invoice', 'description' => 'A sale above RM 10,000 nobody asked an invoice for: its own invoice to General Public.', 'charges' => $charges, 'order' => $complete($big, $charges, 'card')];
$t3 = $find('complete', "the prototype's T3")['expected'];
$files['credit-note-whole'] = ['kind' => 'credit_note', 'description' => "The T3 sale's invoice credited whole after 72 hours: every line, the bill as sold, its cash rounding, no payment means.", 'charges' => $charges, 'order' => $t3, 'noted' => []];
$refunded = $find('refunds', 'a line refund carries its share')['expected'];
$files['credit-note-after-refund'] = ['kind' => 'credit_note', 'description' => 'The T3 sale after a line refund noted against its invoice: the credit note is the rest (the units, bill and rounding left).', 'charges' => $charges, 'order' => $refunded, 'noted' => [$refunded['refunds'][0]['id']]];

foreach ($files as $name => $file) {
    $c = $toCharges($file['charges']);
    $doc = Supplier::fromArray($supplier);
    $out_ = ['kind' => $file['kind'], 'description' => $file['description'], 'charges' => $file['charges'], 'supplier' => $supplier];
    if (isset($file['entries'])) {
        $entries = array_map($fromJson, $file['entries']);
        $label = $file['kind'] === 'consolidated_invoice' ? Consolidation::SALES : Consolidation::REFUNDS;
        $lines = Consolidation::lines($entries, $label);
        $rounding = Money::sum(array_map(fn ($e) => $e->rounding, $entries));
        $tenders = array_merge(...array_map(fn ($e) => $e->tenders, $entries));
        $out_ += ['period' => ['start' => '2026-11-01', 'end' => '2026-11-30']];
        if ($file['kind'] === 'consolidated_invoice') {
            $out_ += ['number' => 'INV-2026-00007', 'issued_at' => '2026-11-30T16:20:04.000Z', 'entries' => $file['entries']];
            $document = EinvoiceDocument::consolidated($lines, $rounding, $tenders, $c->taxRate, $doc, $out_['number'], new DateTimeImmutable($out_['issued_at']), '2026-11-01', '2026-11-30');
        } else {
            $out_ += ['number' => 'RN-2026-00003', 'issued_at' => '2026-11-30T18:05:00.000Z', 'invoice' => ['number' => 'INV-2026-00007', 'uuid' => 'F9D425P6DS7D8IUWA0V9J10QZ3'], 'entries' => $file['entries']];
            $document = EinvoiceDocument::consolidatedRefundNote($lines, $rounding, $tenders, $c->taxRate, $doc, $out_['number'], new DateTimeImmutable($out_['issued_at']), '2026-11-01', '2026-11-30', $out_['invoice']['number'], $out_['invoice']['uuid']);
        }
    } else {
        $file['order']['tax_invoice'] = null;
        $order = OrderDocument::fromArray($file['order']);
        if ($file['kind'] === 'general_public_invoice') {
            $out_ += ['number' => 'INV-2026-00008', 'issued_at' => '2026-12-11T16:20:03.000Z', 'order' => $file['order']];
            $document = EinvoiceDocument::invoice($order, $c, $doc, null, $out_['number'], new DateTimeImmutable($out_['issued_at']));
        } else {
            $file['order']['tax_invoice'] = ['id' => '0193b000-0000-7000-8000-00000000e401', 'requested_at' => '2026-12-10T06:36:05.120Z', 'requested_by' => '0193a000-0000-7000-8000-000000000102', 'approved_by' => null];
            $order = OrderDocument::fromArray($file['order']);
            $noted = array_map(fn (string $id) => $order->refund($id), $file['noted']);
            $out_ += ['buyer' => $buyer, 'number' => 'CN-2026-00001', 'issued_at' => '2026-12-14T03:10:00.000Z', 'invoice' => ['number' => 'INV-2026-00001', 'uuid' => 'QZ3T6WXQ7V8DS7D8IUWA0V9J10'], 'noted' => $file['noted'], 'order' => $file['order']];
            $document = EinvoiceDocument::creditNote($order, $noted, $c, $doc, Buyer::fromArray($buyer), $out_['number'], new DateTimeImmutable($out_['issued_at']), $out_['invoice']['number'], $out_['invoice']['uuid']);
        }
    }
    $out_['expected'] = json_decode(EinvoiceDocument::encode($document), true);
    file_put_contents("$out/$name.json", json_encode($out_, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n");
    $m = $out_['expected']['Invoice'][0]['LegalMonetaryTotal'][0];
    printf("%-26s lines %2d ext %s excl %s incl %s allow %s charge %s round %s pay %s tax %s\n", $name, count($out_['expected']['Invoice'][0]['InvoiceLine']), $m['LineExtensionAmount'][0]['_'], $m['TaxExclusiveAmount'][0]['_'], $m['TaxInclusiveAmount'][0]['_'], $m['AllowanceTotalAmount'][0]['_'], $m['ChargeTotalAmount'][0]['_'], $m['PayableRoundingAmount'][0]['_'], $m['PayableAmount'][0]['_'], $out_['expected']['Invoice'][0]['TaxTotal'][0]['TaxAmount'][0]['_']);
}
