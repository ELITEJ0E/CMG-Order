<?php

declare(strict_types=1);

use App\Domain\Money\CashRounding;
use App\Domain\Money\Money;
use Tests\Unit\Domain\RuleCases;

it('rounds cash as the shared cases do', function (array $case) {
    $rounded = CashRounding::toFiveSen(Money::sen($case['input']['total']));

    expect(['amount' => $rounded->amount->sen, 'adjustment' => $rounded->adjustment->sen])->toBe($case['expected']);
})->with(RuleCases::of('rounding'));
