<?php

use App\Analytics\Period;
use App\Analytics\TrendPoints;
use App\Customer\BusinessDay;
use Carbon\CarbonImmutable;

/*
| A trend's points (HITL 54, the Dashboard's `TrendInterval::forDays`): up to 31 days by the day, up to 98 by the week,
| up to 731 by the month, longer by the year. A week counts back seven days from the period's last day; a month is
| the calendar's, cut to the period; the compare range is cut the same way from its own days and lines up point by
| point, its extras dropped and its missing points null.
*/

function trendDay(string $value): CarbonImmutable
{
    return CarbonImmutable::createFromFormat('!Y-m-d', $value);
}

/**
 * @return list<array{0: string, 1: string}>
 */
function pointDates(TrendPoints $trend, bool $previous = false): array
{
    return $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): array => [$from->toDateString(), $to->toDateString()], $previous);
}

test('the interval follows the period\'s length', function (int $days, string $interval) {
    expect(TrendPoints::intervalFor($days))->toBe($interval);
})->with([[1, 'day'], [28, 'day'], [31, 'day'], [32, 'week'], [91, 'week'], [98, 'week'], [99, 'month'], [364, 'month'], [731, 'month'], [732, 'year']]);

test('28 days are a point a day, the period before day under day', function () {
    $trend = Period::from('28', null, null, trendDay('2026-10-28'), trendDay('2026-01-01'))->trend();

    expect(pointDates($trend))->toHaveCount(28)
        ->and(pointDates($trend)[0])->toBe(['2026-10-01', '2026-10-01'])
        ->and(pointDates($trend, previous: true)[0])->toBe(['2026-09-03', '2026-09-03']);
});

test('weeks count back seven days from the last day, so a short first week takes what is left', function () {
    // Cut at the first order on 12 Aug: 78 days to 28 Oct, so 11 full weeks and one day.
    $trend = Period::from('91', null, null, trendDay('2026-10-28'), trendDay('2026-08-12'))->trend();
    $points = pointDates($trend);

    expect($trend->interval)->toBe('week')
        ->and($points)->toHaveCount(12)
        ->and($points[0])->toBe(['2026-08-12', '2026-08-12'])
        ->and($points[1])->toBe(['2026-08-13', '2026-08-19'])
        ->and($points[11])->toBe(['2026-10-22', '2026-10-28'])
        ->and($trend->previous)->toBeNull();
});

test('months are the calendar\'s, cut to the period, and the compare range\'s are its own, point under point', function () {
    $trend = Period::from('364', null, null, trendDay('2026-10-28'), trendDay('2024-01-01'))->trend();
    $points = pointDates($trend);
    $before = pointDates($trend, previous: true);

    // From 30 Oct 2025: a two-day October, then whole months, then October to the 28th.
    expect($trend->interval)->toBe('month')
        ->and($points)->toHaveCount(13)
        ->and($points[0])->toBe(['2025-10-30', '2025-10-31'])
        ->and($points[1])->toBe(['2025-11-01', '2025-11-30'])
        ->and($points[12])->toBe(['2026-10-01', '2026-10-28'])
        // 364 days earlier, 31 Oct 2024 to 29 Oct 2025, in its own calendar months: a month under a month.
        ->and($before)->toHaveCount(13)
        ->and($before[0])->toBe(['2024-10-31', '2024-10-31'])
        ->and($before[1])->toBe(['2024-11-01', '2024-11-30'])
        ->and($before[12])->toBe(['2025-10-01', '2025-10-29']);
});

test('a compare range shorter than the period leaves its last points null; a longer one drops its extras', function () {
    $asOf = trendDay('2026-10-28');
    $shorter = Period::from('2026-10-01..2026-10-10', '2026-09-01..2026-09-07', null, $asOf, trendDay('2026-01-01'))->trend();
    $longer = Period::from('2026-10-01..2026-10-05', '2026-09-01..2026-09-30', null, $asOf, trendDay('2026-01-01'))->trend();
    $sums = $shorter->fold(['2026-09-01' => 1, '2026-09-07' => 2, '2026-09-08' => 99], 0, fn (int $sum, int $value): int => $sum + $value, previous: true);

    expect(pointDates($shorter))->toHaveCount(10)
        ->and(pointDates($shorter, previous: true))->toHaveCount(10)
        ->and(pointDates($shorter, previous: true)[6])->toBe(['2026-09-07', '2026-09-07'])
        ->and(pointDates($shorter, previous: true)[7])->toBeNull()
        ->and($sums)->toBe([1, 0, 0, 0, 0, 0, 2, null, null, null])
        ->and(pointDates($longer, previous: true))->toBe([
            ['2026-09-01', '2026-09-01'], ['2026-09-02', '2026-09-02'], ['2026-09-03', '2026-09-03'], ['2026-09-04', '2026-09-04'], ['2026-09-05', '2026-09-05'],
        ]);
});

test('past 731 days a point is a calendar year, the compare range\'s its own years', function () {
    $trend = Period::from('2024-03-01..2026-10-28', 'year', 'date', trendDay('2026-10-28'), trendDay('2020-01-01'))->trend();

    expect($trend->interval)->toBe('year')
        ->and(pointDates($trend))->toBe([['2024-03-01', '2024-12-31'], ['2025-01-01', '2025-12-31'], ['2026-01-01', '2026-10-28']])
        ->and(pointDates($trend, previous: true))->toBe([['2023-03-01', '2023-12-31'], ['2024-01-01', '2024-12-31'], ['2025-01-01', '2025-10-28']]);
});

test('a flow adds its days into each point; a point with none reads the empty value', function () {
    $trend = Period::from('91', null, null, trendDay('2026-10-28'), trendDay('2026-01-01'))->trend();
    $sums = $trend->fold(['2026-07-30' => 2, '2026-08-05' => 3, '2026-10-28' => 7, '2026-07-29' => 99], 0, fn (int $sum, int $value): int => $sum + $value);

    expect($sums)->toHaveCount(13)
        ->and($sums[0])->toBe(5)
        ->and($sums[1])->toBe(0)
        ->and($sums[12])->toBe(7)
        ->and(array_sum($sums))->toBe(12);
});

test('a business day in Kuala Lumpur and a first order in UTC count as the days they name, so a cut period keeps its last day', function () {
    $asOf = CarbonImmutable::createFromFormat('!Y-m-d', '2026-11-25', BusinessDay::TIMEZONE);
    $cut = Period::from('91', null, null, $asOf, trendDay('2026-09-16'));
    $points = pointDates($cut->trend());

    expect($cut->isCut())->toBeTrue()
        // 16 Sep to 25 Nov is 71 days: ten weeks back from 25 Nov, and 16 Sep alone before them.
        ->and($points)->toHaveCount(11)
        ->and($points[10])->toBe(['2026-11-19', '2026-11-25'])
        ->and($points[0])->toBe(['2026-09-16', '2026-09-16'])
        ->and($points[1])->toBe(['2026-09-17', '2026-09-23']);

    // Starting on the first order is not cut, and the period before may start on it.
    expect(Period::from('28', null, null, $asOf, trendDay('2026-10-29'))->isCut())->toBeFalse()
        ->and(Period::from('28', null, null, $asOf, trendDay('2026-10-29'))->trend()->points)->toHaveCount(28)
        ->and(Period::from('28', null, null, CarbonImmutable::createFromFormat('!Y-m-d', '2026-10-28', BusinessDay::TIMEZONE), trendDay('2026-09-03'))->previous())->not->toBeNull();
});
