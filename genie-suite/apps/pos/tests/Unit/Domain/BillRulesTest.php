<?php

declare(strict_types=1);

use App\Domain\Bill\AppliedDiscount;
use App\Domain\Bill\BillLine;
use Tests\Unit\Domain\RuleCases;

it('works out the bill as the shared cases do', function (array $case) {
    if (isset($case['error'])) {
        expect(RuleCases::violationOf(fn () => RuleCases::bill($case['input'])))->toBe($case['error']);

        return;
    }

    $bill = RuleCases::bill($case['input']);
    $cash = $bill->cash();

    expect([
        'gross' => $bill->gross->sen,
        'discount' => $bill->discount->sen,
        'net' => $bill->net->sen,
        'service_charge' => $bill->serviceCharge->sen,
        'tax' => $bill->tax->sen,
        'total' => $bill->total->sen,
        'cash' => ['amount' => $cash->amount->sen, 'adjustment' => $cash->adjustment->sen],
        'discounts' => array_map(fn (AppliedDiscount $discount) => [
            'id' => $discount->discountId,
            'amount' => $discount->amount->sen,
            'line' => $discount->lineId,
        ], $bill->discounts),
        'lines' => array_map(fn (BillLine $line) => [
            'id' => $line->lineId,
            'gross' => $line->gross->sen,
            'discount' => $line->discount->sen,
            'net' => $line->net->sen,
            'service_charged' => $line->serviceCharged,
            'taxed' => $line->taxed,
        ], $bill->lines),
    ])->toBe($case['expected']);
})->with(RuleCases::of('bill'));
