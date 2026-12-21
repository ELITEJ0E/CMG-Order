<?php

declare(strict_types=1);

use App\Domain\Money\Money;
use App\Domain\Split\Check;
use App\Domain\Split\LineShare;
use App\Domain\Split\SplitCalculator;
use Tests\Unit\Domain\RuleCases;

it('splits bills as the shared cases do', function (array $case) {
    $input = $case['input'];
    $split = match ($input['mode']) {
        'equally' => fn () => ['parts' => array_map(
            fn (Money $part) => $part->sen,
            SplitCalculator::equally(Money::sen($input['total']), $input['parts']),
        )],
        'amount' => fn () => ['parts' => array_map(
            fn (Money $part) => $part->sen,
            SplitCalculator::byAmount(Money::sen($input['total']), array_map(Money::sen(...), $input['amounts'])),
        )],
        'item' => fn () => ['checks' => array_map(fn (Check $check) => [
            'id' => $check->id,
            'gross' => $check->gross->sen,
            'discount' => $check->discount->sen,
            'net' => $check->net->sen,
            'service_charge' => $check->serviceCharge->sen,
            'tax' => $check->tax->sen,
            'total' => $check->total->sen,
            'cash' => ['amount' => $check->cash()->amount->sen, 'adjustment' => $check->cash()->adjustment->sen],
        ], SplitCalculator::byItem(
            RuleCases::bill($input),
            $input['checks'],
            array_map(fn (array $share) => new LineShare($share['line'], $share['check'], $share['weight'] ?? 1), $input['shares']),
        ))],
    };

    if (isset($case['error'])) {
        expect(RuleCases::violationOf($split))->toBe($case['error']);

        return;
    }

    expect($split())->toBe($case['expected']);
})->with(RuleCases::of('split'));

it('splits by item into checks that add up to the bill, line by line', function (array $case) {
    $bill = RuleCases::bill($case['input']);
    $checks = SplitCalculator::byItem(
        $bill,
        $case['input']['checks'],
        array_map(fn (array $share) => new LineShare($share['line'], $share['check'], $share['weight'] ?? 1), $case['input']['shares']),
    );

    $sum = fn (callable $figure) => Money::sum(array_map($figure, $checks))->sen;
    expect($sum(fn (Check $check) => $check->gross))->toBe($bill->gross->sen)
        ->and($sum(fn (Check $check) => $check->discount))->toBe($bill->discount->sen)
        ->and($sum(fn (Check $check) => $check->serviceCharge))->toBe($bill->serviceCharge->sen)
        ->and($sum(fn (Check $check) => $check->tax))->toBe($bill->tax->sen)
        ->and($sum(fn (Check $check) => $check->total))->toBe($bill->total->sen);

    foreach ($bill->lines as $line) {
        $shares = array_merge(...array_map(
            fn (Check $check) => array_values(array_filter($check->lines, fn ($share) => $share->lineId === $line->lineId)),
            $checks,
        ));
        expect(Money::sum(array_map(fn ($share) => $share->net, $shares))->sen)->toBe($line->net->sen)
            ->and(Money::sum(array_map(fn ($share) => $share->discount, $shares))->sen)->toBe($line->discount->sen);
    }
})->with(array_filter(RuleCases::of('split'), fn (array $case) => $case[0]['input']['mode'] === 'item' && ! isset($case[0]['error'])));
