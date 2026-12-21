<?php

declare(strict_types=1);

use App\Domain\RuleViolation;
use App\Domain\Sync\CommandRejected;
use Tests\Unit\Domain\Sync\SyncCases;

$runs = function (array $case): void {
    if (isset($case['error'])) {
        $earlier = [...$case, 'commands' => array_slice($case['commands'], 0, -1)];
        SyncCases::run($earlier);

        try {
            SyncCases::run($case);
        } catch (RuleViolation $violation) {
            expect($violation->errorCode())->toBe($case['error']);

            if (isset($case['problems'])) {
                expect($violation)->toBeInstanceOf(CommandRejected::class)
                    ->and(array_keys($violation->problems))->toEqualCanonicalizing($case['problems']);
            }

            return;
        }

        test()->fail("{$case['name']}: the last command was applied, not refused with {$case['error']}.");
    }

    $document = SyncCases::run($case);

    expect(SyncCases::canonical($document))->toBe(SyncCases::canonical($case['expected']))
        ->and(SyncCases::roundTrip($case['record'], $case['expected']))->toEqual($document);
};

foreach (SyncCases::FILES as $file) {
    it("applies commands as the shared {$file} cases do", $runs)->with(SyncCases::of($file));
}
