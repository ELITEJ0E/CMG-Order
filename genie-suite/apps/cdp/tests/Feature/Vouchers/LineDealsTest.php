<?php

use App\Customer\PublicHolidays;
use App\Customer\Vouchers\DiscountType;
use App\Customer\Vouchers\NotApplicable;
use App\Customer\Vouchers\OffTheOrder;
use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\OrderLine;
use App\Customer\Vouchers\Terms;
use App\Customer\Vouchers\VoucherKind;
use Carbon\CarbonImmutable;

/**
 * The line-level Vouchers worked out on an order's lines (V13a, LineDeals), and B1's stacking per line, without the
 * database: what comes off each line, the edges of each kind, and that the lines' answers always add up.
 */

/**
 * @param  array<string, mixed>  $deal
 */
function dealTerms(VoucherKind $kind, array $deal = [], int $minSpend = 0): Terms
{
    return new Terms(...['discountType' => null, 'amount' => null, 'percent' => null, 'maxDiscount' => null, 'minSpend' => $minSpend, 'validFrom' => CarbonImmutable::parse('2026-01-01'), 'validUntil' => null, 'kind' => $kind, ...$deal]);
}

function itemTerms(DiscountType $type, int $value, array $items, ?int $max = null): Terms
{
    return new Terms($type, $type === DiscountType::Amount ? $value : null, $type === DiscountType::Percent ? $value : null, $max, 0, CarbonImmutable::parse('2026-01-01'), null, menuItemIds: $items);
}

/**
 * @param  list<array{0: string, 1: string, 2: int, 3: int, 4?: int}>  $lines  [line ID, item, qty, unit price, net]
 */
function linesOrder(array $lines, ?int $amountDue = null, int $promotion = 0): Order
{
    $lines = array_map(fn (array $line): OrderLine => new OrderLine($line[0], $line[1], $line[4] ?? $line[2] * $line[3], $line[2], $line[3]), $lines);

    return new Order('OUT-1', null, $amountDue ?? array_sum(array_map(fn (OrderLine $line): int => $line->net, $lines)), $lines, $promotion);
}

/**
 * The units a use took of each line: line ID ⇒ [units, worth in sen].
 *
 * @param  array<array-key, array{0: int, 1: int}>  $lines
 * @return array<array-key, array{units: int, worth: int}>
 */
function setsTaken(array $lines): array
{
    return array_map(fn (array $line): array => ['units' => $line[0], 'worth' => $line[1]], $lines);
}

/** Why not, on a Monday at noon, or null. */
function lineReason(Terms $terms, Order $order): ?NotApplicable
{
    return $terms->notApplicable($order, CarbonImmutable::parse('2026-12-14 12:00', 'Asia/Kuala_Lumpur'), new PublicHolidays);
}

test('spread: the largest remainder, ties in order, adds up exactly and never above a weight', function () {
    expect(OffTheOrder::spread(380, ['A' => 1290, 'B' => 590])->lines)->toBe(['A' => 261, 'B' => 119])
        // 100 over three equal weights: 33 each, the one sen left to the first.
        ->and(OffTheOrder::spread(100, ['A' => 10, 'B' => 10, 'C' => 10])->lines)->toBe(['A' => 34, 'B' => 33, 'C' => 33])
        // A share of 0 is left out; numeric line IDs stay strings on the wire.
        ->and(OffTheOrder::spread(1, ['1' => 5, '2' => 5])->linesList())->toBe([['line_id' => '1', 'discount' => 1]])
        ->and(OffTheOrder::spread(1000, ['A' => 1000, 'B' => 0])->lines)->toBe(['A' => 1000])
        ->and(OffTheOrder::spread(0, ['A' => 10])->lines)->toBe([]);
});

test('Buy 1 Free 1: two units of the item, the cheapest free, once per use; a unit is worth at most its share of the net', function () {
    $terms = dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => ['LATTE']]);

    expect(lineReason($terms, linesOrder([['L1', 'FRIES', 2, 500]])))->toBe(NotApplicable::NoEligibleItems)
        ->and(lineReason($terms, linesOrder([['L1', 'LATTE', 1, 1200], ['L2', 'FRIES', 2, 500]])))->toBe(NotApplicable::NotEnoughItems)
        ->and($terms->off(linesOrder([['L1', 'LATTE', 1, 1200], ['L2', 'LATTE', 1, 1000], ['L3', 'FRIES', 1, 600]])))->toEqual(new OffTheOrder(1000, ['L2' => 1000], setsTaken(['L1' => [1, 1200], 'L2' => [1, 1000]])))
        // Four on one line: still one free.
        ->and($terms->off(linesOrder([['L1', 'LATTE', 4, 1200]]))->total)->toBe(1200)
        // A promotion took RM6 of three: each is worth RM10 now.
        ->and($terms->off(linesOrder([['L1', 'LATTE', 3, 1200, 3000]])))->toEqual(new OffTheOrder(1000, ['L1' => 1000], setsTaken(['L1' => [2, 2000]])))
        // Equal units: the first line's.
        ->and($terms->off(linesOrder([['L1', 'LATTE', 1, 1000], ['L2', 'LATTE', 1, 1000]]))->lines)->toBe(['L1' => 1000])
        // Already free: nothing off.
        ->and(lineReason($terms, linesOrder([['L1', 'LATTE', 2, 1200, 0]])))->toBe(NotApplicable::NothingOff);
});

test('Buy X Get Y: the cheapest units got first, then the units bought among the rest; free or a percent off, rounded down', function () {
    $free = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 2, 'getItemId' => 'FRIES', 'getQty' => 1]);
    $half = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 2, 'getItemId' => 'FRIES', 'getQty' => 1, 'getPercent' => 50]);
    $same = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 2, 'getItemId' => 'BURGER', 'getQty' => 1]);
    $two = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 1, 'getItemId' => 'FRIES', 'getQty' => 2]);

    expect(lineReason($free, linesOrder([['L1', 'COLA', 1, 300]])))->toBe(NotApplicable::NoEligibleItems)
        ->and(lineReason($free, linesOrder([['L1', 'BURGER', 1, 1500], ['L2', 'FRIES', 1, 600]])))->toBe(NotApplicable::NotEnoughItems)
        // The item got is not on the order: the CDP adds no line.
        ->and(lineReason($free, linesOrder([['L1', 'BURGER', 2, 1500]])))->toBe(NotApplicable::NotEnoughItems)
        ->and($free->off(linesOrder([['L1', 'BURGER', 2, 1500], ['L2', 'FRIES', 1, 600], ['L3', 'FRIES', 1, 500]])))->toEqual(new OffTheOrder(500, ['L3' => 500], setsTaken(['L1' => [2, 3000], 'L3' => [1, 500]])))
        ->and($half->off(linesOrder([['L1', 'BURGER', 2, 1500], ['L2', 'FRIES', 1, 599]])))->toEqual(new OffTheOrder(299, ['L2' => 299], setsTaken(['L1' => [2, 3000], 'L2' => [1, 599]])))
        // The same item: 3 units, 2 bought and the cheapest got.
        ->and(lineReason($same, linesOrder([['L1', 'BURGER', 2, 1500]])))->toBe(NotApplicable::NotEnoughItems)
        ->and($same->off(linesOrder([['L1', 'BURGER', 2, 1500], ['L2', 'BURGER', 1, 1400]])))->toEqual(new OffTheOrder(1400, ['L2' => 1400], setsTaken(['L1' => [2, 3000], 'L2' => [1, 1400]])))
        // Two got, from the cheapest lines first.
        ->and($two->off(linesOrder([['L1', 'BURGER', 1, 1500], ['L2', 'FRIES', 1, 600], ['L3', 'FRIES', 3, 500]])))->toEqual(new OffTheOrder(1000, ['L3' => 1000], setsTaken(['L1' => [1, 1500], 'L3' => [2, 1000]])))
        ->and($two->off(linesOrder([['L1', 'BURGER', 1, 1500], ['L2', 'FRIES', 1, 600], ['L3', 'FRIES', 1, 500]])))->toEqual(new OffTheOrder(1100, ['L2' => 600, 'L3' => 500], setsTaken(['L1' => [1, 1500], 'L2' => [1, 600], 'L3' => [1, 500]])));
});

test('Free item: its cheapest unit free; the minimum subtotal leaves that unit out; the item must be on the order', function () {
    $terms = dealTerms(VoucherKind::FreeItem, ['dealItemIds' => ['TEA']], minSpend: 3000);

    expect(lineReason($terms, linesOrder([['L1', 'MEAL', 1, 2800], ['L2', 'TEA', 1, 400]])))->toBe(NotApplicable::MinSpendNotMet)
        ->and(lineReason($terms, linesOrder([['L1', 'MEAL', 1, 3000], ['L2', 'TEA', 1, 400]])))->toBeNull()
        ->and($terms->off(linesOrder([['L1', 'MEAL', 1, 3000], ['L2', 'TEA', 2, 400], ['L3', 'TEA', 1, 350]])))->toEqual(new OffTheOrder(350, ['L3' => 350], setsTaken(['L3' => [1, 350]])))
        ->and(lineReason($terms, linesOrder([['L1', 'MEAL', 1, 3500]])))->toBe(NotApplicable::NoEligibleItems)
        // Without quantities, the Wallet checks the whole amount due, and the lines wait for the hold.
        ->and(lineReason($terms, new Order(amountDue: 3200)))->toBeNull()
        ->and($terms->off(new Order(amountDue: 3200)))->toEqual(new OffTheOrder(0));
});

test('Member price: the dearest unit for the price; nothing off when the price is not below it', function () {
    $terms = dealTerms(VoucherKind::MemberPrice, ['dealItemIds' => ['COMBO'], 'dealPrice' => 990]);

    expect($terms->off(linesOrder([['L1', 'COMBO', 2, 1290]])))->toEqual(new OffTheOrder(300, ['L1' => 300], setsTaken(['L1' => [1, 1290]])))
        ->and($terms->off(linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'COMBO', 1, 1490]])))->toEqual(new OffTheOrder(500, ['L2' => 500], setsTaken(['L2' => [1, 1490]])))
        ->and(lineReason($terms, linesOrder([['L1', 'FRIES', 1, 500]])))->toBe(NotApplicable::NoEligibleItems)
        ->and(lineReason(dealTerms(VoucherKind::MemberPrice, ['dealItemIds' => ['COMBO'], 'dealPrice' => 1290]), linesOrder([['L1', 'COMBO', 1, 1290]])))->toBe(NotApplicable::NothingOff);
});

test('Bundle: the cheapest unit of each item for the price, spread over their lines by value; capped at the amount due', function () {
    $terms = dealTerms(VoucherKind::Bundle, ['dealItemIds' => ['COMBO', 'DRINK'], 'dealPrice' => 1500]);

    expect($terms->off(linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'DRINK', 1, 590]])))->toEqual(new OffTheOrder(380, ['L1' => 261, 'L2' => 119], setsTaken(['L1' => [1, 1290], 'L2' => [1, 590]])))
        // The cheaper drink of two lines.
        ->and($terms->off(linesOrder([['L1', 'DRINK', 1, 690], ['L2', 'COMBO', 1, 1290], ['L3', 'DRINK', 1, 590]]))->lines)->toBe(['L2' => 261, 'L3' => 119])
        // The cap cuts it, spread again by what each line had.
        ->and($terms->off(linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'DRINK', 1, 590]], amountDue: 300)))->toEqual(new OffTheOrder(300, ['L1' => 206, 'L2' => 94], setsTaken(['L1' => [1, 1290], 'L2' => [1, 590]])))
        ->and(lineReason($terms, linesOrder([['L1', 'COMBO', 1, 1290]])))->toBe(NotApplicable::NotEnoughItems)
        ->and(lineReason($terms, linesOrder([['L1', 'FRIES', 1, 500]])))->toBe(NotApplicable::NoEligibleItems)
        ->and(lineReason(dealTerms(VoucherKind::Bundle, ['dealItemIds' => ['COMBO', 'DRINK'], 'dealPrice' => 1880]), linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'DRINK', 1, 590]])))->toBe(NotApplicable::NothingOff);
});

test('a line-level Voucher counts as a discount for the promotions setting', function () {
    $terms = dealTerms(VoucherKind::FreeItem, ['dealItemIds' => ['TEA']]);
    $order = linesOrder([['L1', 'TEA', 1, 400]], promotion: 100);

    expect($terms->notApplicable($order, CarbonImmutable::parse('2026-12-14 12:00', 'Asia/Kuala_Lumpur'), new PublicHolidays, withPromotions: false))->toBe(NotApplicable::NotWithPromotions)
        ->and($terms->notApplicable($order, CarbonImmutable::parse('2026-12-14 12:00', 'Asia/Kuala_Lumpur'), new PublicHolidays))->toBeNull();
});

test('a discount on menu items answers per line by their nets; stacked, it takes from what is left of each line (B1)', function () {
    $sixty = itemTerms(DiscountType::Percent, 60, ['A']);
    $five = itemTerms(DiscountType::Amount, 500, ['A']);
    $order = linesOrder([['LA', 'A', 1, 1000], ['LB', 'B', 1, 4000]]);

    $first = $sixty->off($order);
    $left = $order->less($first->total, $first->lines);
    $second = $five->off($left);
    $gone = $left->less($second->total, $second->lines);

    expect($first)->toEqual(new OffTheOrder(600, ['LA' => 600]))
        ->and($second)->toEqual(new OffTheOrder(400, ['LA' => 400]))
        ->and($gone->amountDue)->toBe(4000)
        ->and(itemTerms(DiscountType::Percent, 100, ['A'])->notApplicableOnLines($gone))->toBe(NotApplicable::NoEligibleItems)
        // Two lines of one item: by their nets, the odd sen to the larger fraction.
        ->and(itemTerms(DiscountType::Amount, 101, ['A'])->off(linesOrder([['L1', 'A', 1, 300], ['L2', 'A', 1, 200]]))->lines)->toBe(['L1' => 61, 'L2' => 40])
        // A whole-bill discount has no lines.
        ->and((new Terms(DiscountType::Amount, 500, null, null, 0, CarbonImmutable::parse('2026-01-01'), null))->off($order))->toEqual(new OffTheOrder(500));
});

test('property: on any order and any stack, each line\'s answer is at most what is left of it, and the lines add up to the total', function () {
    mt_srand(1311);
    $items = ['A', 'B', 'C', 'D'];
    $pick = fn (array $from): string => $from[mt_rand(0, count($from) - 1)];
    $kinds = fn (): Terms => match (mt_rand(0, 7)) {
        0 => dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => [$pick($items)]]),
        1 => dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => [$pick($items)], 'buyQty' => mt_rand(1, 3), 'getItemId' => $pick($items), 'getQty' => mt_rand(1, 3), 'getPercent' => mt_rand(0, 1) === 1 ? mt_rand(1, 99) : null]),
        2 => dealTerms(VoucherKind::FreeItem, ['dealItemIds' => [$pick($items)]]),
        3 => dealTerms(VoucherKind::MemberPrice, ['dealItemIds' => [$pick($items)], 'dealPrice' => mt_rand(1, 2000)]),
        4 => dealTerms(VoucherKind::Bundle, ['dealItemIds' => ['A', $pick(['B', 'C', 'D'])], 'dealPrice' => mt_rand(1, 3000)]),
        5 => itemTerms(DiscountType::Percent, mt_rand(1, 100), [$pick($items), $pick($items)], mt_rand(0, 1) === 1 ? mt_rand(1, 3000) : null),
        6 => itemTerms(DiscountType::Amount, mt_rand(1, 5000), [$pick($items)]),
        default => new Terms(DiscountType::Amount, mt_rand(1, 5000), null, null, 0, CarbonImmutable::parse('2026-01-01'), null),
    };

    for ($run = 0; $run < 500; $run++) {
        $lines = [];

        foreach (range(1, mt_rand(1, 6)) as $n) {
            $qty = mt_rand(1, 4);
            $price = mt_rand(0, 2500);
            // A promotion may have taken some of the line.
            $lines[] = ["L{$n}", $pick($items), $qty, $price, max(0, $qty * $price - mt_rand(0, 1) * mt_rand(0, $qty * $price))];
        }

        $order = linesOrder($lines, mt_rand(0, 3) === 0 ? mt_rand(0, 3000) : null);
        $start = $order;
        $taken = 0;
        $byLine = [];

        // Up to four stacked, each off what the ones before left.
        foreach (range(1, mt_rand(1, 4)) as $ignored) {
            $off = $kinds()->off($order);
            $nets = array_column(array_map(fn (OrderLine $line): array => [$line->lineId, $line->net], $order->lines), 1, 0);

            expect($off->total)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($order->amountDue);

            if ($off->lines !== null) {
                expect(array_sum($off->lines))->toBe($off->total);

                foreach ($off->lines as $lineId => $discount) {
                    expect($discount)->toBeGreaterThan(0)->toBeLessThanOrEqual($nets[$lineId]);
                    $byLine[$lineId] = ($byLine[$lineId] ?? 0) + $discount;
                }
            }

            $taken += $off->total;
            $order = $order->less($off->total, $off->lines ?? []);
        }

        expect($taken)->toBeLessThanOrEqual($start->amountDue);

        // Together, the stack never takes more off a line than it was worth.
        foreach ($start->lines as $line) {
            expect($byLine[$line->lineId] ?? 0)->toBeLessThanOrEqual($line->net);
        }
    }
});

/**
 * `$k` uses of a stackable line-level Voucher on the order (V14), as VoucherHolds holds another use: each on what the
 * discounts before it left of the order (`$before`, held first, and the earlier uses), without the units the earlier
 * uses took. What each took off, or why the next does not apply, and none after it.
 *
 * @param  list<OffTheOrder>  $before
 * @return list<OffTheOrder|NotApplicable>
 */
function dealUses(Terms $terms, Order $order, int $k, array $before = []): array
{
    $others = array_sum(array_map(fn (OffTheOrder $off): int => $off->total, $before));
    $byLine = [];

    foreach ($before as $off) {
        foreach ($off->lines ?? [] as $lineId => $discount) {
            $byLine[$lineId] = ($byLine[$lineId] ?? 0) + $discount;
        }
    }

    $answers = [];
    $own = 0;
    $taken = [];

    for ($use = 1; $use <= $k; $use++) {
        $left = $order->less($others + $own, $byLine)->taking($taken);
        $answers[] = $off = $terms->offLeft($order, $left, $use, array_sum(array_column($taken, 'worth')));

        if ($off instanceof NotApplicable) {
            break;
        }

        $own += $off->total;

        foreach ($off->took ?? [] as $lineId => ['units' => $units, 'worth' => $worth]) {
            $taken[$lineId] = ['units' => ($taken[$lineId]['units'] ?? 0) + $units, 'worth' => ($taken[$lineId]['worth'] ?? 0) + $worth];
        }
    }

    return $answers;
}

/**
 * What each use took off in total, or why not.
 *
 * @param  list<OffTheOrder|NotApplicable>  $answers
 * @return list<int|NotApplicable>
 */
function useTotals(array $answers): array
{
    return array_map(fn (OffTheOrder|NotApplicable $answer): int|NotApplicable => $answer instanceof OffTheOrder ? $answer->total : $answer, $answers);
}

test('another use, Buy 1 Free 1: four at RM12 make two sets of RM12, then too few; over several uses the cheapest units are the free ones', function () {
    $terms = dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => ['MILO']]);

    expect(useTotals(dealUses($terms, linesOrder([['L1', 'MILO', 4, 1200]]), 3)))->toBe([1200, 1200, NotApplicable::NotEnoughItems])
        // Each set takes a whole pair: the cheapest free, the dearest left bought.
        ->and(dealUses($terms, linesOrder([['L1', 'MILO', 2, 1200], ['L2', 'MILO', 2, 1000]]), 3))->toEqual([
            new OffTheOrder(1000, ['L2' => 1000], setsTaken(['L1' => [1, 1200], 'L2' => [1, 1000]])),
            new OffTheOrder(1000, ['L2' => 1000], setsTaken(['L1' => [1, 1200], 'L2' => [1, 1000]])),
            NotApplicable::NotEnoughItems,
        ])
        // Prices 1 to 6: the three cheapest are free.
        ->and(useTotals(dealUses($terms, linesOrder(array_map(fn (int $n): array => ["L{$n}", 'MILO', 1, $n * 100], range(1, 6))), 4)))->toBe([100, 200, 300, NotApplicable::NotEnoughItems])
        // A promotion took RM8 of the four: each unit is worth RM10, use after use.
        ->and(useTotals(dealUses($terms, linesOrder([['L1', 'MILO', 4, 1200, 4000]]), 3)))->toBe([1000, 1000, NotApplicable::NotEnoughItems])
        // Five: the odd one is too few for a third set.
        ->and(useTotals(dealUses($terms, linesOrder([['L1', 'MILO', 5, 1200]]), 3)))->toBe([1200, 1200, NotApplicable::NotEnoughItems]);
});

test('another use, Buy X Get Y: buy 2 get 1 on six burgers makes two sets, the cheapest got and the dearest bought', function () {
    $terms = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 2, 'getItemId' => 'BURGER', 'getQty' => 1]);
    $fries = dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => ['BURGER'], 'buyQty' => 1, 'getItemId' => 'FRIES', 'getQty' => 1, 'getPercent' => 50]);

    expect(dealUses($terms, linesOrder([['L1', 'BURGER', 3, 1500], ['L2', 'BURGER', 3, 1200]]), 3))->toEqual([
        new OffTheOrder(1200, ['L2' => 1200], setsTaken(['L1' => [2, 3000], 'L2' => [1, 1200]])),
        new OffTheOrder(1200, ['L2' => 1200], setsTaken(['L1' => [1, 1500], 'L2' => [2, 2400]])),
        NotApplicable::NotEnoughItems,
    ])
        // Burgers bought and fries got: two fries, but three burgers, so the third use has no fries left.
        ->and(useTotals(dealUses($fries, linesOrder([['L1', 'BURGER', 3, 1500], ['L2', 'FRIES', 1, 600], ['L3', 'FRIES', 1, 501]]), 3)))->toBe([250, 300, NotApplicable::NotEnoughItems]);
});

test('another use, Free item: a unit each, and the minimum spend again for each, the free units not counted', function () {
    $terms = dealTerms(VoucherKind::FreeItem, ['dealItemIds' => ['TEA']], minSpend: 3000);

    expect(useTotals(dealUses($terms, linesOrder([['L1', 'MEAL', 2, 3000], ['L2', 'TEA', 3, 400]]), 3)))->toBe([400, 400, NotApplicable::MinSpendNotMet])
        // RM67 less two free teas is RM59: short of twice RM30.
        ->and(useTotals(dealUses($terms, linesOrder([['L1', 'MEAL', 1, 5900], ['L2', 'TEA', 2, 400]]), 2)))->toBe([400, NotApplicable::MinSpendNotMet])
        // No minimum spend: as many as there are teas.
        ->and(useTotals(dealUses(dealTerms(VoucherKind::FreeItem, ['dealItemIds' => ['TEA']]), linesOrder([['L1', 'TEA', 1, 400], ['L2', 'TEA', 1, 350]]), 3)))->toBe([350, 400, NotApplicable::NotEnoughItems]);
});

test('another use, Member price: the dearest unit, then the next', function () {
    $terms = dealTerms(VoucherKind::MemberPrice, ['dealItemIds' => ['COMBO'], 'dealPrice' => 990]);

    expect(dealUses($terms, linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'COMBO', 1, 1490], ['L3', 'COMBO', 1, 1390]]), 4))->toEqual([
        new OffTheOrder(500, ['L2' => 500], setsTaken(['L2' => [1, 1490]])),
        new OffTheOrder(400, ['L3' => 400], setsTaken(['L3' => [1, 1390]])),
        new OffTheOrder(300, ['L1' => 300], setsTaken(['L1' => [1, 1290]])),
        NotApplicable::NotEnoughItems,
    ])
        // The next unit at the member price or below: nothing off.
        ->and(useTotals(dealUses($terms, linesOrder([['L1', 'COMBO', 1, 1290], ['L2', 'COMBO', 1, 990]]), 2)))->toBe([300, NotApplicable::NothingOff]);
});

test('another use, Bundle: the cheapest unit of each item left, set after set', function () {
    $terms = dealTerms(VoucherKind::Bundle, ['dealItemIds' => ['COMBO', 'DRINK'], 'dealPrice' => 1500]);

    expect(dealUses($terms, linesOrder([['L1', 'COMBO', 2, 1290], ['L2', 'DRINK', 1, 590], ['L3', 'DRINK', 1, 690]]), 3))->toEqual([
        new OffTheOrder(380, ['L1' => 261, 'L2' => 119], setsTaken(['L1' => [1, 1290], 'L2' => [1, 590]])),
        // RM4.80 off RM12.90 and RM6.90, by the largest remainder.
        new OffTheOrder(480, ['L1' => 313, 'L3' => 167], setsTaken(['L1' => [1, 1290], 'L3' => [1, 690]])),
        NotApplicable::NotEnoughItems,
    ]);
});

test('another use stacks on what other discounts took, and is capped at what is left of the amount due', function () {
    $milo = dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => ['MILO']]);
    $order = linesOrder([['L1', 'MILO', 4, 1200], ['L2', 'MEAL', 1, 3000]], amountDue: 2000);
    $first = itemTerms(DiscountType::Amount, 400, ['MILO'])->off($order);

    // RM4 off the Milos first: each is worth RM11 for the sets; the second set gets what is left of RM20.
    expect(useTotals(dealUses($milo, $order, 3, [$first])))->toBe([1100, 500, NotApplicable::NotEnoughItems])
        ->and(dealUses($milo, $order, 2, [$first])[1]->took)->toBe(setsTaken(['L1' => [2, 2200]]));
});

test('property: k uses never take more units than the lines hold; each answer is at most what is left, and adds up', function () {
    mt_srand(1414);
    $items = ['A', 'B', 'C'];
    $pick = fn (array $from): string => $from[mt_rand(0, count($from) - 1)];
    $deals = fn (): Terms => match (mt_rand(0, 4)) {
        0 => dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => [$pick($items)]]),
        1 => dealTerms(VoucherKind::BuyXGetY, ['dealItemIds' => [$pick($items)], 'buyQty' => mt_rand(1, 3), 'getItemId' => $pick($items), 'getQty' => mt_rand(1, 3), 'getPercent' => mt_rand(0, 1) === 1 ? mt_rand(1, 99) : null]),
        2 => dealTerms(VoucherKind::FreeItem, ['dealItemIds' => [$pick($items)]], minSpend: mt_rand(0, 1) * mt_rand(0, 3000)),
        3 => dealTerms(VoucherKind::MemberPrice, ['dealItemIds' => [$pick($items)], 'dealPrice' => mt_rand(1, 2000)]),
        default => dealTerms(VoucherKind::Bundle, ['dealItemIds' => ['A', $pick(['B', 'C'])], 'dealPrice' => mt_rand(1, 3000)]),
    };
    $sets = 0;

    for ($run = 0; $run < 500; $run++) {
        $lines = [];

        foreach (range(1, mt_rand(1, 6)) as $n) {
            $qty = mt_rand(1, 8);
            $price = mt_rand(0, 2500);
            $lines[] = ["L{$n}", $pick($items), $qty, $price, max(0, $qty * $price - mt_rand(0, 1) * mt_rand(0, $qty * $price))];
        }

        $order = linesOrder($lines, mt_rand(0, 3) === 0 ? mt_rand(0, 6000) : null);
        // Sometimes another discount on the order first.
        $before = mt_rand(0, 2) === 0 ? [itemTerms(DiscountType::Percent, mt_rand(1, 100), [$pick($items)])->off($order)] : [];
        $left = array_column(array_map(fn (OrderLine $line): array => [$line->lineId, $line->net], $order->lines), 1, 0);
        $amountLeft = (int) $order->amountDue;

        foreach ($before as $off) {
            $amountLeft -= $off->total;

            foreach ($off->lines ?? [] as $lineId => $discount) {
                $left[$lineId] -= $discount;
            }
        }

        $units = [];
        $answers = dealUses($deals(), $order, mt_rand(1, 6), $before);

        foreach ($answers as $index => $off) {
            if ($off instanceof NotApplicable) {
                // Only the last may be refused.
                expect($index)->toBe(count($answers) - 1);

                continue;
            }

            $sets++;
            expect($off->total)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($amountLeft)
                ->and(array_sum($off->lines ?? []))->toBe($off->total)
                ->and(array_diff_key($off->lines ?? [], $off->took ?? []))->toBe([]);

            foreach ($off->lines ?? [] as $lineId => $discount) {
                // Non-negative, at most what is left of the line, and at most what the units it took were worth.
                expect($discount)->toBeGreaterThan(0)->toBeLessThanOrEqual($left[$lineId])->toBeLessThanOrEqual($off->took[$lineId]['worth']);
                $left[$lineId] -= $discount;
            }

            foreach ($off->took ?? [] as $lineId => ['units' => $count]) {
                $units[$lineId] = ($units[$lineId] ?? 0) + $count;
            }

            $amountLeft -= $off->total;
        }

        // Together, the uses never take more units of a line than it has, nor more off it than it was worth.
        foreach ($order->lines as $line) {
            expect($units[$line->lineId] ?? 0)->toBeLessThanOrEqual($line->qty)
                ->and($left[$line->lineId])->toBeGreaterThanOrEqual(0);
        }

        expect($amountLeft)->toBeGreaterThanOrEqual(0);
    }

    // The runs did make further uses, not only refusals.
    expect($sets)->toBeGreaterThan(500);
});

test('property: over k uses of Buy 1 Free 1 the free units are exactly the k cheapest, and the uses run to floor(n / 2) before not enough items', function () {
    mt_srand(1415);

    for ($run = 0; $run < 300; $run++) {
        $lines = [];
        $prices = [];

        foreach (range(1, mt_rand(1, 4)) as $n) {
            $qty = mt_rand(1, 6);
            $price = mt_rand(1, 2500);
            $lines[] = ["L{$n}", 'MILO', $qty, $price];
            array_push($prices, ...array_fill(0, $qty, $price));
        }

        sort($prices);
        $units = count($prices);
        $answers = dealUses(dealTerms(VoucherKind::BuyOneFreeOne, ['dealItemIds' => ['MILO']]), linesOrder($lines), $units + 1);
        $taken = array_values(array_filter($answers, fn (OffTheOrder|NotApplicable $answer): bool => $answer instanceof OffTheOrder));

        expect(count($taken))->toBe(intdiv($units, 2))
            ->and(array_sum(array_map(fn (OffTheOrder $off): int => $off->total, $taken)))->toBe(array_sum(array_slice($prices, 0, intdiv($units, 2))))
            ->and(end($answers))->toBe(NotApplicable::NotEnoughItems);
    }
});
