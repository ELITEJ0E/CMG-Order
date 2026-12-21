<?php

use Genie\Period\Compare;
use Genie\Period\CompareAlign;
use Genie\Period\CompareMode;
use Genie\Period\PeriodToken;

/** The cases `@genie/ui/lib/period` runs too (compare-cases.test.ts): this package owns them, so the two copies of the math cannot drift. */
function periodCases(string $section): array
{
    $cases = json_decode(file_get_contents(__DIR__.'/fixtures/compare-cases.json'), true, flags: JSON_THROW_ON_ERROR)[$section];

    return array_combine(array_map(fn ($case) => $case['name'] ?? $case['start'].' to '.$case['end'], $cases), array_map(fn ($case) => [$case], $cases));
}

it('gives the compare dates of the shared cases', function (array $case) {
    $align = CompareAlign::from($case['align']);
    $dates = ($case['rolling'] ?? false) && $case['mode'] === 'previous'
        ? Compare::previousDays($case['start'], $case['end'], $align)
        : Compare::range(CompareMode::from($case['mode']), $case['start'], $case['end'], $align, new DateTimeImmutable($case['today']));

    expect($dates)->toBe($case['compare']);
})->with(periodCases('compare'));

it('gives the defaults of the shared cases', function (array $case) {
    if ($case['rolling'] ?? false) {
        // A rolling period is never to date or a year; the client holds that, the server never sees it.
        expect($case['defaultAlign'])->toBe('weekday')->and($case['previousIsYear'])->toBeFalse();

        return;
    }

    $today = new DateTimeImmutable($case['today']);
    $isYear = Compare::previousIsYear($case['start'], $case['end'], $today);

    expect(Compare::defaultAlign($case['start'], $case['end'], $today)->value)->toBe($case['defaultAlign'])
        ->and($isYear)->toBe($case['previousIsYear'])
        ->and($isYear ? ['year', 'custom'] : ['previous', 'year', 'custom'])->toBe($case['modes']);
})->with(periodCases('defaults'));

it('writes the tokens of the shared cases', function (array $case) {
    expect(PeriodToken::format($case['start'], $case['end']))->toBe($case['token']);
})->with(periodCases('tokens'));
