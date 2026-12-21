<?php

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

test('fromRequest parses multiple outlets from query params', function () {
    $request = Request::create('/', 'GET', [
        'outlets' => ['outlet-a', 'outlet-b'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->outlets)->toBe(['outlet-a', 'outlet-b'])
        ->and($filters->outletIds())->toBe(['outlet-a', 'outlet-b']);
});

test('fromRequest treats outlets=all-outlets as all outlets', function () {
    $request = Request::create('/', 'GET', [
        'outlets' => ['all-outlets'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->outlets)->toBe([])
        ->and($filters->outletIds())->toBe([]);
});

test('fromRequest strips all-outlets and deduplicates outlet ids', function () {
    $request = Request::create('/', 'GET', [
        'outlets' => ['all-outlets', 'outlet-a', 'outlet-a', ''],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->outlets)->toBe(['outlet-a']);
});

test('constructor defaults to the last 28 days to today, against the 28 days before', function () {
    // A Friday in the business timezone; 23:30 UTC on Thursday is already Friday there.
    Carbon::setTestNow(Carbon::parse('2026-10-22 23:30:00', 'UTC'));

    $filters = new DashboardFilters;

    expect($filters->period)->toBe('custom')
        ->and($filters->startDate)->toBe('2026-09-26')
        ->and($filters->endDate)->toBe('2026-10-23')
        ->and($filters->compareStartDate)->toBe('2026-08-29')
        ->and($filters->compareEndDate)->toBe('2026-09-25');
});

test('fromRequest defaults to the last 28 days against the 28 days before', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'Asia/Kuala_Lumpur'));

    $filters = DashboardFilters::fromRequest(Request::create('/'));

    expect($filters->period)->toBe('custom')
        ->and($filters->startDate)->toBe('2026-09-28')
        ->and($filters->endDate)->toBe('2026-10-25')
        ->and($filters->compareStartDate)->toBe('2026-08-31')
        ->and($filters->compareEndDate)->toBe('2026-09-27')
        ->and($filters->queryParameters())->toBe([]);
});

test('lastTwentyEightDaysRanges is 28 days to the reference day, against the 28 before', function () {
    expect(DashboardFilters::lastTwentyEightDaysRanges(Carbon::parse('2026-07-31')))->toBe([
        'startDate' => '2026-07-04',
        'endDate' => '2026-07-31',
        'compareStartDate' => '2026-06-06',
        'compareEndDate' => '2026-07-03',
    ]);
});

test('fromRequest rejects a partial date range', function () {
    DashboardFilters::fromRequest(Request::create('/', 'GET', [
        'startDate' => '2026-05-01',
    ]));
})->throws(ValidationException::class);

test('toArray serializes all outlets as all-outlets for frontend round-trip', function () {
    $filters = new DashboardFilters(
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2026-04-01',
        compareEndDate: '2026-04-30',
    );

    expect($filters->toArray())->toMatchArray([
        'outlets' => ['all-outlets'],
        'channels' => ['all-channels'],
        'orderTypes' => ['all-order-types'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);
});

test('queryParameters omits dashboard defaults and writes the short form', function () {
    expect((new DashboardFilters)->queryParameters())->toBe([]);

    $custom = new DashboardFilters(
        outlets: ['outlet-1', 'outlet-2'],
        channels: ['dine-in'],
        period: 'weekly',
        startDate: '2026-05-04',
        endDate: '2026-05-10',
        compareStartDate: '2026-04-27',
        compareEndDate: '2026-05-03',
    );

    expect($custom->queryParameters())->toBe([
        'period' => '2026-05-04..2026-05-10',
        'outlets' => 'outlet-1,outlet-2',
        'channels' => 'dine-in',
    ]);
});

test('queryParameters writes compare only when it is not the previous period', function () {
    $month = fn (string $compareStart, string $compareEnd) => (new DashboardFilters(
        period: 'monthly',
        startDate: '2026-07-01',
        endDate: '2026-07-31',
        compareStartDate: $compareStart,
        compareEndDate: $compareEnd,
    ))->queryParameters();

    // June is July's Previous Period by Exact Date; by Day of Week it is five weeks back.
    expect($month('2026-06-01', '2026-06-30'))->toBe(['period' => '2026-07', 'align' => 'date'])
        ->and($month('2026-05-27', '2026-06-26'))->toBe(['period' => '2026-07'])
        ->and($month('2025-07-01', '2025-07-31'))->toBe(['period' => '2026-07', 'compare' => 'year'])
        ->and($month('2026-05-01', '2026-05-31'))->toBe(['period' => '2026-07', 'compare' => '2026-05']);
});

test('appendTo adds the short query with readable commas', function () {
    $filters = new DashboardFilters(
        outlets: ['140001', '140008'],
        period: 'monthly',
        startDate: '2026-07-01',
        endDate: '2026-07-31',
        compareStartDate: '2026-05-27',
        compareEndDate: '2026-06-26',
    );

    expect($filters->appendTo('/ask'))->toBe('/ask?period=2026-07&outlets=140001,140008')
        ->and($filters->appendTo('/outlet?id=1'))->toBe('/outlet?id=1&period=2026-07&outlets=140001,140008')
        ->and((new DashboardFilters)->appendTo('/ask'))->toBe('/ask');
});

test('fromRequest reads the short form', function () {
    $filters = DashboardFilters::fromRequest(Request::create('/', 'GET', [
        'period' => '2026-07',
        'outlets' => '140001,140008',
        'channels' => 'pos',
    ]));

    expect($filters->period)->toBe('monthly')
        ->and($filters->startDate)->toBe('2026-07-01')
        ->and($filters->endDate)->toBe('2026-07-31')
        ->and($filters->compareStartDate)->toBe('2026-05-27')
        ->and($filters->compareEndDate)->toBe('2026-06-26')
        ->and($filters->outlets)->toBe(['140001', '140008'])
        ->and($filters->channels)->toBe(['pos'])
        ->and($filters->orderTypes)->toBe([]);
});

test('fromRequest reads compare=year and a custom compare range', function () {
    $year = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-13..2026-07-19', 'compare' => 'year']));
    $custom = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-14', 'compare' => '2026-07-07']));

    expect($year->period)->toBe('weekly')
        ->and($year->compare)->toBe('year')
        // 52 weeks back, so the week starts on a Monday again
        ->and([$year->compareStartDate, $year->compareEndDate])->toBe(['2025-07-14', '2025-07-20'])
        ->and($custom->compare)->toBe('custom')
        ->and($custom->period)->toBe('daily')
        ->and([$custom->compareStartDate, $custom->compareEndDate])->toBe(['2026-07-07', '2026-07-07']);
});

test('fromRequest falls back to the default for a period that is not a token', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'Asia/Kuala_Lumpur'));

    $filters = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => 'monthly']));

    expect($filters->period)->toBe('custom')
        ->and($filters->startDate)->toBe('2026-09-28')
        ->and($filters->compareStartDate)->toBe('2026-08-31');
});

test('the short form round-trips through the request', function () {
    $filters = new DashboardFilters(
        outlets: ['140001'],
        orderTypes: ['dinein', 'takeaway'],
        period: 'custom',
        startDate: '2026-07-03',
        endDate: '2026-07-16',
        // A custom range starting on the period's weekday (Friday), as one read
        // from a link is lined up.
        compareStartDate: '2025-07-04',
        compareEndDate: '2025-07-17',
    );

    $read = DashboardFilters::fromRequest(Request::create('/', 'GET', $filters->queryParameters()));

    expect($read->toArray())->toBe($filters->toArray());
});

test('fromRequest parses multiple channels from query params', function () {
    $request = Request::create('/', 'GET', [
        'channels' => ['pos', 'grabfood'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->channels)->toBe(['pos', 'grabfood'])
        ->and($filters->channelIds())->toBe(['pos', 'grabfood']);
});

test('fromRequest treats channels=all-channels as all channels', function () {
    $request = Request::create('/', 'GET', [
        'channels' => ['all-channels'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->channels)->toBe([])
        ->and($filters->channelIds())->toBe([]);
});

test('fromRequest parses multiple order types from query params', function () {
    $request = Request::create('/', 'GET', [
        'orderTypes' => ['dine-in', 'takeaway'],
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
    ]);

    $filters = DashboardFilters::fromRequest($request);

    expect($filters->orderTypes)->toBe(['dine-in', 'takeaway'])
        ->and($filters->orderTypeIds())->toBe(['dine-in', 'takeaway']);
});

test('toArray includes concrete outlet ids for frontend round-trip', function () {
    $filters = new DashboardFilters(
        outlets: ['outlet-a', 'outlet-b'],
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2026-04-01',
        compareEndDate: '2026-04-30',
    );

    expect($filters->toArray())->toMatchArray([
        'outlets' => ['outlet-a', 'outlet-b'],
    ]);
});

test('dateRange resolves from start and end dates', function () {
    $filters = new DashboardFilters(
        period: 'daily',
        startDate: '2026-05-15',
        endDate: '2026-05-15',
        compareStartDate: '2026-05-14',
        compareEndDate: '2026-05-14',
    );

    $range = $filters->dateRange();

    expect($range)->not->toBeNull()
        ->and($range['start']->toDateString())->toBe('2026-05-15')
        ->and($range['end']->toDateString())->toBe('2026-05-15');
});

test('compareDateRange resolves from compare start and end dates', function () {
    $filters = new DashboardFilters(
        startDate: '2026-05-15',
        endDate: '2026-05-15',
        compareStartDate: '2026-05-14',
        compareEndDate: '2026-05-14',
    );

    $range = $filters->compareDateRange();

    expect($range)->not->toBeNull()
        ->and($range['start']->toDateString())->toBe('2026-05-14')
        ->and($range['end']->toDateString())->toBe('2026-05-14');
});

test('previousDateRange prefers the wire compare range', function () {
    $filters = new DashboardFilters(
        startDate: '2026-06-16',
        endDate: '2026-06-22',
        compareStartDate: '2026-06-09',
        compareEndDate: '2026-06-15',
    );

    $range = $filters->previousDateRange();

    expect($range)->not->toBeNull()
        ->and($range['start']->toDateString())->toBe('2026-06-09')
        ->and($range['end']->toDateString())->toBe('2026-06-15');
});

test('monthAnchor derives monthly mart key from startDate', function () {
    $filters = new DashboardFilters(
        period: 'monthly',
        startDate: '2026-02-01',
        endDate: '2026-02-28',
        compareStartDate: '2026-01-01',
        compareEndDate: '2026-01-31',
    );

    expect($filters->monthNumber())->toBe(2)
        ->and($filters->yearNumber())->toBe(2026)
        ->and($filters->usesMonthlyMart())->toBeTrue();
});

test('previousDateRange uses the explicit compare window', function () {
    $filters = new DashboardFilters(
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2026-04-01',
        compareEndDate: '2026-04-30',
    );

    $range = $filters->previousDateRange();

    expect($range)->not->toBeNull()
        ->and($range['start']->toDateString())->toBe('2026-04-01')
        ->and($range['end']->toDateString())->toBe('2026-04-30');
});

test('fromRequest defaults compare range for custom periods', function () {
    $filters = DashboardFilters::fromRequest(Request::create('/', 'GET', [
        'period' => 'custom',
        'startDate' => '2026-06-16',
        'endDate' => '2026-06-22',
    ]));

    expect($filters->compareStartDate)->toBe('2026-06-09')
        ->and($filters->compareEndDate)->toBe('2026-06-15');
});

test('a day compares with the same day last week by default', function () {
    $day = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-14']));

    expect($day->compare)->toBe('previous')
        ->and([$day->compareStartDate, $day->compareEndDate])->toBe(['2026-07-07', '2026-07-07'])
        ->and($day->queryParameters())->toBe(['period' => '2026-07-14']);
});

test('compare=year aligns by weekday unless align=date', function () {
    $weekday = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-14', 'compare' => 'year']));
    $date = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-14', 'compare' => 'year', 'align' => 'date']));

    expect([$weekday->compareStartDate, $weekday->align])->toBe(['2025-07-15', 'weekday'])
        ->and(Carbon::parse($weekday->compareStartDate)->dayOfWeek)->toBe(Carbon::parse('2026-07-14')->dayOfWeek)
        ->and($weekday->queryParameters())->toBe(['period' => '2026-07-14', 'compare' => 'year'])
        ->and([$date->compareStartDate, $date->align])->toBe(['2025-07-14', 'date'])
        ->and($date->queryParameters())->toBe(['period' => '2026-07-14', 'compare' => 'year', 'align' => 'date']);
});

/**
 * The Guidelines' examples (§6.3, §7), on their date: Monday 2 November 2026.
 *
 * @return array{0: string, 1: string}
 */
function comparedWith(string $period, string $mode = 'previous', string $align = 'weekday'): array
{
    $filters = DashboardFilters::fromRequest(Request::create('/', 'GET', array_filter([
        'period' => $period,
        'compare' => $mode === 'previous' ? null : $mode,
        'align' => $align,
    ])));

    return [$filters->compareStartDate, $filters->compareEndDate];
}

test('Previous Period matches by Day of Week or Exact Date (Guidelines §6.2)', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-02 11:42:00', 'Asia/Kuala_Lumpur'));

    // Last 28 Days is whole weeks: the same either way.
    expect(comparedWith('2026-10-06..2026-11-02'))->toBe(['2026-09-08', '2026-10-05'])
        ->and(comparedWith('2026-10-06..2026-11-02', align: 'date'))->toBe(['2026-09-08', '2026-10-05'])
        // One day: the same weekday last week (D11), or the day before.
        ->and(comparedWith('2026-11-02'))->toBe(['2026-10-26', '2026-10-26'])
        ->and(comparedWith('2026-11-02', align: 'date'))->toBe(['2026-11-01', '2026-11-01'])
        ->and(comparedWith('2026-10-31'))->toBe(['2026-10-24', '2026-10-24'])
        ->and(comparedWith('2026-10-31', align: 'date'))->toBe(['2026-10-30', '2026-10-30'])
        // This Month: the same weekdays 4 weeks earlier, or the same dates last month.
        ->and(comparedWith('2026-11-01..2026-11-02'))->toBe(['2026-10-04', '2026-10-05'])
        ->and(comparedWith('2026-11-01..2026-11-02', align: 'date'))->toBe(['2026-10-01', '2026-10-02'])
        // A range: back by whole weeks, or as many days just before.
        ->and(comparedWith('2026-08-03..2026-08-09'))->toBe(['2026-07-27', '2026-08-02'])
        ->and(comparedWith('2026-07-06..2026-07-15'))->toBe(['2026-06-22', '2026-07-01'])
        ->and(comparedWith('2026-07-06..2026-07-15', align: 'date'))->toBe(['2026-06-26', '2026-07-05'])
        // 1 to 10 July is not This Month on 2 November: a range like any other.
        ->and(comparedWith('2026-07-01..2026-07-10', align: 'date'))->toBe(['2026-06-21', '2026-06-30'])
        // A month, or a run of them: back by whole weeks, or as many months before (HITL 38).
        ->and(comparedWith('2026-09'))->toBe(['2026-07-28', '2026-08-26'])
        ->and(comparedWith('2026-10'))->toBe(['2026-08-27', '2026-09-26'])
        ->and(comparedWith('2026-09', align: 'date'))->toBe(['2026-08-01', '2026-08-31'])
        ->and(comparedWith('2026-06-01..2026-08-31'))->toBe(['2026-02-23', '2026-05-25'])
        ->and(comparedWith('2026-06-01..2026-08-31', align: 'date'))->toBe(['2026-03-01', '2026-05-31']);
});

test('This Month and Year to Date open on Exact Date, every other period on Day of Week (HITL 39)', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-02 11:42:00', 'Asia/Kuala_Lumpur'));
    $read = fn (array $query) => DashboardFilters::fromRequest(Request::create('/', 'GET', $query));

    $thisMonth = $read(['period' => '2026-11-01..2026-11-02']);
    $yearToDate = $read(['period' => '2026-01-01..2026-11-02', 'compare' => 'year']);
    $byWeekday = $read(['period' => '2026-11-01..2026-11-02', 'align' => 'weekday']);

    expect([$thisMonth->align, $thisMonth->compareStartDate, $thisMonth->compareEndDate])->toBe(['date', '2026-10-01', '2026-10-02'])
        ->and($thisMonth->queryParameters())->toBe(['period' => '2026-11-01..2026-11-02'])
        ->and([$yearToDate->align, $yearToDate->compareStartDate])->toBe(['date', '2025-01-01'])
        ->and([$byWeekday->align, $byWeekday->compareStartDate])->toBe(['weekday', '2026-10-04'])
        ->and($byWeekday->queryParameters())->toBe(['period' => '2026-11-01..2026-11-02', 'align' => 'weekday'])
        ->and($read(['period' => '2026-11-02'])->align)->toBe('weekday')
        ->and($read(['period' => '2026-10'])->align)->toBe('weekday')
        ->and($read([])->align)->toBe('weekday')
        ->and($read(['period' => '2026-10', 'align' => 'sideways'])->align)->toBe('weekday');
});

test('Previous Period is Previous Year where the two are the same (D8)', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-02 11:42:00', 'Asia/Kuala_Lumpur'));

    // Year to Date: its same days last year, matched like Previous Year.
    expect(comparedWith('2026-01-01..2026-11-02', align: 'date'))->toBe(['2025-01-01', '2025-11-02'])
        ->and(comparedWith('2026-01-01..2026-11-02'))->toBe(['2025-01-02', '2025-11-03'])
        // Last 12 Months and a whole year: the twelve months before.
        ->and(comparedWith('2025-11-01..2026-10-31'))->toBe(['2024-11-01', '2025-10-31'])
        ->and(comparedWith('2025-01-01..2025-12-31'))->toBe(['2024-01-01', '2024-12-31']);
    // previousIsYear's own cases are genie/period's (packages/genie-period/tests/CompareTest.php).
});

test('Previous Year matches the ISO week and weekday, or the date (D7)', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-02 11:42:00', 'Asia/Kuala_Lumpur'));

    expect(comparedWith('2026-10-06..2026-11-02', 'year'))->toBe(['2025-10-07', '2025-11-03'])
        ->and(comparedWith('2026-10-06..2026-11-02', 'year', 'date'))->toBe(['2025-10-06', '2025-11-02'])
        ->and(comparedWith('2026-11-02', 'year'))->toBe(['2025-11-03', '2025-11-03'])
        ->and(comparedWith('2026-11-02', 'year', 'date'))->toBe(['2025-11-02', '2025-11-02'])
        ->and(comparedWith('2026-10-31', 'year'))->toBe(['2025-11-01', '2025-11-01'])
        ->and(comparedWith('2026-08-03..2026-08-09', 'year'))->toBe(['2025-08-04', '2025-08-10'])
        ->and(comparedWith('2026-08-03..2026-08-09', 'year', 'date'))->toBe(['2025-08-03', '2025-08-09'])
        // Whole months meet the same months either way.
        ->and(comparedWith('2026-09', 'year'))->toBe(['2025-09-01', '2025-09-30'])
        ->and(comparedWith('2025-01-01..2025-12-31', 'year'))->toBe(['2024-01-01', '2024-12-31']);
    // The ISO-week edges (a 53-week year, week 53, 29 February) are genie/period's (CompareTest.php).
});

test('Custom Range compares with the dates picked, whatever Match By says', function () {
    $read = fn (array $query) => DashboardFilters::fromRequest(Request::create('/', 'GET', $query));

    $custom = $read(['period' => '2026-07-06..2026-07-12', 'compare' => '2026-06-04..2026-06-10']);

    expect([$custom->compare, $custom->compareStartDate, $custom->compareEndDate])->toBe(['custom', '2026-06-04', '2026-06-10'])
        ->and($custom->queryParameters())->toBe(['period' => '2026-07-06..2026-07-12', 'compare' => '2026-06-04..2026-06-10'])
        ->and($read(['period' => '2026-07', 'compare' => '2026-05-04..2026-06-02'])->compareStartDate)->toBe('2026-05-04');
});

test('the comparison scope is its own kind of period', function () {
    $month = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07', 'compare' => '2026-05-04..2026-06-02']));

    expect($month->usesMonthlyMart())->toBeTrue()
        ->and($month->comparison()?->period)->toBe('custom')
        ->and($month->comparison()?->usesMonthlyMart())->toBeFalse()
        ->and(DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07', 'align' => 'date']))->comparison()?->period)->toBe('monthly')
        ->and(DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07']))->comparison()?->period)->toBe('custom');
});

test('an older link to No comparison compares with the previous period', function () {
    $none = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07', 'compare' => 'none']));

    expect($none->compare)->toBe('previous')
        ->and([$none->compareStartDate, $none->compareEndDate])->toBe(['2026-05-27', '2026-06-26'])
        ->and($none->queryParameters())->toBe(['period' => '2026-07'])
        ->and(DashboardFilters::fromArray(['compare' => 'none'], null)->compare)->toBe('previous');
});

test('copies keep the compare mode and the alignment', function () {
    $filters = DashboardFilters::fromRequest(Request::create('/', 'GET', ['period' => '2026-07-14', 'compare' => 'year', 'align' => 'date']));

    expect($filters->withPinnedOutlet('140001')->compare)->toBe('year')
        ->and($filters->withoutOrderTypes()->align)->toBe('date')
        ->and($filters->withPinnedOutlet('140001')->outlets)->toBe(['140001'])
        ->and($filters->outlets)->toBe([]);
});
