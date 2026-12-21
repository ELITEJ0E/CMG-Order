<?php

use App\Data\Shared\TrendInterval;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendPoints;
use App\Services\Dashboard\TrendSeries;
use Illuminate\Support\Carbon;

/*
 * The hi-fi v1.2 interval rule (`defView`): how many days a period has
 * decides what each point of its trend covers.
 */

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-11-12 11:42:00', 'Asia/Kuala_Lumpur')));

afterEach(fn () => Carbon::setTestNow());

function trendRange(string $start, string $end, ?string $compareStart = null, ?string $compareEnd = null): DashboardFilters
{
    return new DashboardFilters(
        period: 'custom',
        startDate: $start,
        endDate: $end,
        compareStartDate: $compareStart,
        compareEndDate: $compareEnd,
        tenantId: 1,
    );
}

test('the period length picks the interval', function (int $days, TrendInterval $interval) {
    expect(TrendInterval::forDays($days))->toBe($interval);
})->with([
    'one day' => [1, TrendInterval::Hour],
    'two days' => [2, TrendInterval::Day],
    '31 days' => [31, TrendInterval::Day],
    '32 days' => [32, TrendInterval::Week],
    '98 days' => [98, TrendInterval::Week],
    '99 days' => [99, TrendInterval::Month],
    '731 days' => [731, TrendInterval::Month],
    '732 days' => [732, TrendInterval::Year],
]);

test('weeks are counted back from the period\'s last day, so the first may be short', function () {
    // 46 days: six whole weeks back from 15 Sep, then 1-4 Aug.
    $points = TrendPoints::for(trendRange('2026-08-01', '2026-09-15'), TrendInterval::Week);

    $byPoint = $points->fold([
        '2026-08-01' => 1.0,
        '2026-08-04' => 2.0,
        '2026-08-05' => 10.0,
        '2026-09-09' => 4.0,
        '2026-09-15' => 5.0,
    ]);

    expect($byPoint)->toBe([0 => 3.0, 1 => 10.0, 6 => 9.0])
        ->and($points->period($byPoint))->toBe([3.0, 10.0, 0.0, 0.0, 0.0, 0.0, 9.0]);
});

test('months and years are the calendar\'s, cut to the period', function () {
    $months = TrendPoints::for(trendRange('2026-01-15', '2026-06-10'), TrendInterval::Month);
    $years = TrendPoints::for(trendRange('2023-07-01', '2026-06-30'), TrendInterval::Year);

    expect($months->period($months->fold([
        '2026-01-15' => 1.0,
        '2026-01-31' => 2.0,
        '2026-02-01' => 4.0,
        '2026-06-10' => 8.0,
    ])))->toBe([3.0, 4.0, 0.0, 0.0, 0.0, 8.0])
        ->and($years->period($years->fold([
            '2023-12-31' => 1.0,
            '2024-01-01' => 2.0,
            '2026-06-30' => 3.0,
        ])))->toBe([1.0, 2.0, 0.0, 3.0]);
});

test('the period runs to the point today is in; the comparison covers every point', function () {
    // This Month, 12 Nov: 12 days so far against all of October's first 30.
    $points = TrendPoints::for(trendRange('2026-11-01', '2026-11-30', '2026-10-01', '2026-10-31'), TrendInterval::Day);

    expect($points->period([]))->toHaveCount(12)
        ->and($points->comparison([]))->toHaveCount(30)
        ->and($points->comparison(null))->toBe([]);
});

test('the comparison lines up by position, day N under day N', function () {
    $points = TrendPoints::for(trendRange('2026-08-01', '2026-09-15', '2026-06-16', '2026-07-31'), TrendInterval::Week);

    // 20 Jun is day 4 of the comparison, as 5 Aug is of the period: the second week.
    expect($points->fold(['2026-06-16' => 1.0, '2026-06-20' => 2.0, '2026-08-01' => 9.0], comparison: true))
        ->toBe([0 => 1.0, 1 => 2.0])
        ->and($points->pointOfDate('2026-06-20', comparison: true))->toBe(1)
        ->and($points->pointOfDate('2026-06-15', comparison: true))->toBeNull();
});

test('a single day goes by the hour, all 24 or under Today to the hour its figures reach', function () {
    $yesterday = TrendPoints::for(trendRange('2026-11-11', '2026-11-11', '2026-11-04', '2026-11-04'), TrendInterval::Hour);
    $today = TrendPoints::for(trendRange('2026-11-12', '2026-11-12', '2026-11-05', '2026-11-05'), TrendInterval::Hour, throughHour: 11);

    expect($yesterday->period([10 => 5.0]))->toHaveCount(24)
        ->and($yesterday->comparison([]))->toHaveCount(24)
        ->and($today->period([]))->toHaveCount(12)
        ->and($today->comparison([]))->toHaveCount(12)
        ->and($today->pointOfHour(12))->toBeNull();
});

test('a single day is one point when a measure\'s marts have no hourly form (HITL 34 a)', function () {
    $series = app(TrendSeries::class);
    $day = trendRange('2026-11-11', '2026-11-11');

    expect($series->points($day, Mart::DailySales, Mart::DailyMenu)->interval)->toBe(TrendInterval::Hour)
        ->and($series->points($day, Mart::DailySales, Mart::DailySalesByCustomerSegment)->interval)->toBe(TrendInterval::Day)
        ->and($series->points($day)->interval)->toBe(TrendInterval::Day);
});

test('Members and Rewards keep a point a day whatever the period (HITL 34 b)', function () {
    $series = app(TrendSeries::class);
    $year = trendRange('2025-11-01', '2026-10-31');

    expect($series->points($year, Mart::DailySales)->interval)->toBe(TrendInterval::Month)
        ->and($series->daily($year)->interval)->toBe(TrendInterval::Day)
        ->and($series->daily($year)->period([]))->toHaveCount(365);
});
