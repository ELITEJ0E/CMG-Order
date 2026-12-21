<?php

declare(strict_types=1);

use App\Domain\Menu\InvalidModifierSelection;
use App\Domain\Menu\ModifierSelection;
use App\Domain\Menu\ModifierViolation;
use App\Domain\Money\Money;
use Tests\Unit\Domain\RuleCases;

it('validates and prices options as the shared cases do', function (array $case) {
    $input = $case['input'];
    $price = function () use ($input) {
        $selection = new ModifierSelection(RuleCases::selection($input['selection']));
        $groups = RuleCases::groups($input['groups']);
        $violations = array_map(fn (ModifierViolation $v) => [
            'code' => $v->code->value,
            'group' => $v->groupId,
            'option' => $v->optionId,
        ], $selection->validate($groups));

        try {
            $unitPrice = $selection->unitPrice(Money::sen($input['item_price']), $groups)->sen;
        } catch (InvalidModifierSelection $invalid) {
            // Pricing refuses exactly what validation reports.
            expect($invalid->violations)->toEqual($selection->validate($groups));
            $unitPrice = null;
        }

        return ['violations' => $violations, 'unit_price' => $unitPrice];
    };

    if (isset($case['error'])) {
        expect(RuleCases::violationOf($price))->toBe($case['error']);

        return;
    }

    expect($price())->toBe($case['expected']);
})->with(RuleCases::of('modifiers'));
