<?php

declare(strict_types=1);

use App\Domain\BusinessDay\BusinessDayStatus;
use App\Domain\Order\LineStatus;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\CardPaymentStatus;
use App\Domain\Table\TableStatus;
use Tests\Unit\Domain\RuleCases;

/** The status enum of each machine the shared cases name. */
const MACHINES = [
    'order' => OrderStatus::class,
    'line' => LineStatus::class,
    'table' => TableStatus::class,
    'business_day' => BusinessDayStatus::class,
    'card_payment' => CardPaymentStatus::class,
];

it('moves between states as the shared cases do', function (array $case) {
    $machine = MACHINES[$case['input']['machine']];
    $from = $machine::from($case['input']['from']);
    $to = $machine::from($case['input']['to']);

    if (isset($case['error'])) {
        expect($from->canTransitionTo($to))->toBeFalse()
            ->and(RuleCases::violationOf(fn () => $from->transitionTo($to)))->toBe($case['error']);

        return;
    }

    expect($from->canTransitionTo($to))->toBeTrue()
        ->and($from->transitionTo($to)->value)->toBe($case['expected']['status']);
})->with(RuleCases::of('transitions'));

it('has a case for every pair of states of every machine', function () {
    $pairs = array_map(fn (array $case) => implode(':', $case['input']), RuleCases::read('transitions')['cases']);

    foreach (MACHINES as $name => $machine) {
        foreach ($machine::cases() as $from) {
            foreach ($machine::cases() as $to) {
                expect($pairs)->toContain("{$name}:{$from->value}:{$to->value}");
            }
        }
    }
});
