<?php

declare(strict_types=1);

use App\Domain\Staff\Pin;
use App\Domain\Staff\PinHash;
use Tests\Unit\Domain\RuleCases;

it('takes or refuses each PIN as the shared cases do', function (array $case) {
    if (isset($case['input']['hash'])) {
        expect(PinHash::check($case['input']['pin'], $case['input']['hash']))->toBe($case['expected']['matches']);

        return;
    }

    $violation = RuleCases::violationOf(fn () => Pin::fromString($case['input']['pin']));

    expect($violation)->toBe($case['error'] ?? null);
})->with(RuleCases::of('pins'));

it('hashes a PIN with bcrypt at cost 10, in the $2b$ form, which checks it', function () {
    $hash = Pin::fromString('482915')->hash();

    expect($hash)->toStartWith('$2b$10$')
        ->toHaveLength(60)
        ->and(PinHash::check('482915', $hash))->toBeTrue()
        ->and(PinHash::check('482916', $hash))->toBeFalse()
        ->and(Pin::fromString('482915')->hash())->not->toBe($hash);
});
