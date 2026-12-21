<?php

declare(strict_types=1);

use Tests\Unit\Domain\RuleCases;

it('merges lines as the shared cases do', function (array $case) {
    $into = RuleCases::line($case['input']['into']);
    $other = RuleCases::line($case['input']['other']);

    if (isset($case['error'])) {
        expect($into->canMergeWith($other))->toBeFalse()
            ->and(RuleCases::violationOf(fn () => $into->mergeWith($other)))->toBe($case['error']);

        return;
    }

    $merged = $into->mergeWith($other);

    expect($into->canMergeWith($other))->toBeTrue()
        ->and($other->canMergeWith($into))->toBeTrue()
        ->and($merged->quantity)->toBe($case['expected']['quantity'])
        ->and($merged->id)->toBe($into->id);
})->with(RuleCases::of('merge'));
