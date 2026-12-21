<?php

use Genie\Period\PeriodToken;

test('a token is a day, a whole month or a range', function (string $token, array $range) {
    expect(PeriodToken::parse($token))->toBe($range);
})->with([
    'day' => ['2026-07-14', ['2026-07-14', '2026-07-14']],
    'month' => ['2026-07', ['2026-07-01', '2026-07-31']],
    'leap February' => ['2028-02', ['2028-02-01', '2028-02-29']],
    'range' => ['2026-07-13..2026-07-19', ['2026-07-13', '2026-07-19']],
    'range written backwards' => ['2026-07-19..2026-07-13', ['2026-07-13', '2026-07-19']],
]);

test('anything else is not a token', function (?string $token) {
    expect(PeriodToken::parse($token))->toBeNull();
})->with([null, '', 'monthly', '2026-13', '2026-02-31', '2026-07-01..', '2026-7-1']);

test('format writes the shortest token and parse reads it back', function (string $start, string $end, string $token) {
    expect(PeriodToken::format($start, $end))->toBe($token)
        ->and(PeriodToken::parse($token))->toBe([$start, $end]);
})->with([
    ['2026-07-14', '2026-07-14', '2026-07-14'],
    ['2026-07-01', '2026-07-31', '2026-07'],
    ['2026-07-01', '2026-07-30', '2026-07-01..2026-07-30'],
    ['2026-07-13', '2026-07-19', '2026-07-13..2026-07-19'],
]);

test('periodFor says what the range is', function (string $start, string $end, string $period) {
    expect(PeriodToken::periodFor($start, $end))->toBe($period);
})->with([
    ['2026-07-14', '2026-07-14', 'daily'],
    ['2026-07-13', '2026-07-19', 'weekly'],
    ['2026-07-14', '2026-07-20', 'custom'],
    ['2026-07-01', '2026-07-31', 'monthly'],
    ['2026-07-01', '2026-08-31', 'custom'],
]);

test('previousYear takes 29 February back to the 28th', function () {
    expect(PeriodToken::previousYear('2028-02-01', '2028-02-29'))->toBe(['2027-02-01', '2027-02-28'])
        ->and(PeriodToken::previousYear('2026-07-13', '2026-07-19'))->toBe(['2025-07-13', '2025-07-19']);
});
