<?php

declare(strict_types=1);

use App\Domain\Money\InvalidAllocation;
use App\Domain\Money\InvalidAmount;
use App\Domain\Money\InvalidRate;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;

it('adds, subtracts, multiplies and compares in whole sen', function () {
    $price = Money::sen(2580);

    expect($price->add(Money::sen(350))->sen)->toBe(2930)
        ->and($price->subtract(Money::sen(3000))->sen)->toBe(-420)
        ->and($price->multiply(2)->sen)->toBe(5160)
        ->and($price->negate()->sen)->toBe(-2580)
        ->and(Money::sum([Money::sen(1), Money::sen(2), Money::sen(3)])->sen)->toBe(6)
        ->and(Money::sum([])->isZero())->toBeTrue()
        ->and($price->isGreaterThan(Money::sen(2579)))->toBeTrue()
        ->and($price->isLessThan(Money::sen(2580)))->toBeFalse()
        ->and($price->equals(Money::sen(2580)))->toBeTrue()
        ->and($price->compareTo(Money::sen(9999)))->toBe(-1)
        ->and($price->min(Money::sen(100))->sen)->toBe(100)
        ->and($price->max(Money::sen(100))->sen)->toBe(2580)
        ->and(Money::sen(-1)->isNegative())->toBeTrue()
        ->and(Money::sen(1)->isPositive())->toBeTrue()
        ->and(Money::CURRENCY)->toBe('MYR');
});

it('applies a rate half-up to the sen, half a sen away from zero', function (int $sen, int $basisPoints, int $expected) {
    expect(Money::sen($sen)->applyRate(Rate::basisPoints($basisPoints))->sen)->toBe($expected);
})->with([
    '10% of RM 130.00' => [13000, 1000, 1300],
    '6% of RM 143.00' => [14300, 600, 858],
    '6% of RM 134.75 is 808.5 sen: up' => [13475, 600, 809],
    '6% of RM 134.74 is 808.44 sen: down' => [13474, 600, 808],
    '15% of RM 164.10 is 2461.5 sen: up' => [16410, 1500, 2462],
    'a negative half sen goes away from zero' => [-13475, 600, -809],
    '0% is nothing' => [13000, 0, 0],
    '100% is all' => [13000, 10_000, 13000],
    '1 basis point of 1 sen' => [1, 1, 0],
    '1 basis point of RM 50.00' => [5000, 1, 1],
]);

it('takes rates of 0 to 10000 basis points only', function (int $basisPoints) {
    expect(fn () => Rate::basisPoints($basisPoints))->toThrow(InvalidRate::class);
})->with([-1, 10_001]);

it('allocates by the largest remainder, ties to the earlier weight', function (int $sen, array $weights, array $expected) {
    expect(array_map(fn (Money $part) => $part->sen, Money::sen($sen)->allocate($weights)))->toBe($expected);
})->with([
    'evenly' => [300, [1, 1, 1], [100, 100, 100]],
    'a sen left over goes to the first of equal remainders' => [100, [1, 1, 1], [34, 33, 33]],
    'the largest remainder wins' => [100, [1, 2], [33, 67]],
    'a zero weight gets nothing' => [101, [0, 1, 1], [0, 51, 50]],
    'one weight takes it all' => [12345, [7], [12345]],
    'a negative amount mirrors a positive one' => [-100, [1, 1, 1], [-34, -33, -33]],
    'zero over zero weights is zeros' => [0, [0, 0], [0, 0]],
    'Senior 10% over e01\'s lines' => [1012, [3510, 3940, 1180, 1490], [351, 394, 118, 149]],
]);

it('keeps the weights\' keys and order', function () {
    $parts = Money::sen(100)->allocate(['l2' => 1, 'l1' => 1, 'l3' => 1]);

    expect(array_keys($parts))->toBe(['l2', 'l1', 'l3'])
        ->and(array_map(fn (Money $part) => $part->sen, $parts))->toBe(['l2' => 34, 'l1' => 33, 'l3' => 33]);
});

it('refuses weights it cannot allocate over', function (int $sen, array $weights) {
    expect(fn () => Money::sen($sen)->allocate($weights))->toThrow(InvalidAllocation::class);
})->with([
    'no weights' => [100, []],
    'a negative weight' => [100, [1, -1]],
    'every weight zero' => [100, [0, 0]],
]);

it('never loses or makes a sen, never goes negative, and never gives a part more than its share rounded up', function () {
    mt_srand(20261210);

    for ($run = 0; $run < 2000; $run++) {
        $sen = mt_rand(0, 1_000_000);
        $weights = array_map(fn () => mt_rand(0, 3) === 0 ? 0 : mt_rand(1, 50_000), range(1, mt_rand(1, 12)));
        if (array_sum($weights) === 0) {
            $weights[0] = 1;
        }

        $parts = array_map(fn (Money $part) => $part->sen, Money::sen($sen)->allocate($weights));
        $total = array_sum($weights);

        expect(array_sum($parts))->toBe($sen);
        foreach ($parts as $index => $part) {
            $floor = intdiv($sen * $weights[$index], $total);
            $ceil = $floor + (($sen * $weights[$index]) % $total === 0 ? 0 : 1);
            expect($part)->toBeGreaterThanOrEqual(0)
                ->and($part)->toBeGreaterThanOrEqual($floor)
                ->and($part)->toBeLessThanOrEqual($ceil);
            if ($weights[$index] === 0) {
                expect($part)->toBe(0);
            }
        }
    }
});

it('refuses a negative price, discount or cap where it is made', function () {
    expect(fn () => Money::sen(-1)->assertNotNegative('A unit price'))->toThrow(InvalidAmount::class)
        ->and(Money::sen(0)->assertNotNegative('A unit price')->sen)->toBe(0);
});
