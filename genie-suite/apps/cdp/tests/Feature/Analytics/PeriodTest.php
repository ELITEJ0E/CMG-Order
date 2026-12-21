<?php

use App\Analytics\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/*
| The period a page's URL asks for (W16, `genie/period`): `period` a PeriodToken or bare digits (the last N days, as
| older links wrote), `compare` the period before, `year` or a custom range, `align` Day of Week or Exact Date. The
| end is no later than the as-of date; the start is cut at the first order, and a compare range starting before it
| has nothing to compare with.
*/

function periodDay(string $value): CarbonImmutable
{
    return CarbonImmutable::createFromFormat('!Y-m-d', $value);
}

/**
 * The period on as-of 28 Oct 2026, with a first order on `$first`.
 */
function periodOf(?string $period, ?string $compare = null, ?string $align = null, string $first = '2024-01-01'): Period
{
    return Period::from($period, $compare, $align, periodDay('2026-10-28'), periodDay($first));
}

/**
 * @return array{0: string, 1: string}|null
 */
function compareDates(Period $period): ?array
{
    $previous = $period->previous();

    return $previous === null ? null : [$previous[0]->toDateString(), $previous[1]->toDateString()];
}

test('the last 28, 91 and 364 days compare with as many days just before, as they always have', function (string $days, string $start, array $previous) {
    $period = periodOf($days);

    expect($period->start()->toDateString())->toBe($start)
        ->and($period->end->toDateString())->toBe('2026-10-28')
        ->and($period->days())->toBe((int) $days)
        ->and(compareDates($period))->toBe($previous)
        ->and($period->dayBefore()?->toDateString())->toBe($previous[1])
        ->and($period->align->value)->toBe('weekday');
})->with([
    // 1 October to 28 October would be "to date" as a token; the last 28 days still roll by Day of Week.
    ['28', '2026-10-01', ['2026-09-03', '2026-09-30']],
    ['91', '2026-07-30', ['2026-04-30', '2026-07-29']],
    ['364', '2025-10-30', ['2024-10-31', '2025-10-29']],
]);

test('the last N days compare with the days just before even from 1 January or the 1st, never the year before', function (?string $days, string $asOf, array $period, array $previous) {
    $rolling = Period::from($days, null, null, periodDay($asOf), periodDay('2020-01-01'));

    expect([$rolling->start()->toDateString(), $rolling->end->toDateString()])->toBe($period)
        ->and(compareDates($rolling))->toBe($previous)
        ->and($rolling->dayBefore()?->toDateString())->toBe($previous[1])
        ->and($rolling->align->value)->toBe('weekday')
        ->and($rolling->query())->toBe($days === null ? [] : ['period' => $days]);
})->with([
    // 91 days from 1 January (Year to Date as a token): the 91 days before.
    ['91', '2024-03-31', ['2024-01-01', '2024-03-31'], ['2023-10-02', '2023-12-31']],
    ['91', '2025-04-01', ['2025-01-01', '2025-04-01'], ['2024-10-02', '2024-12-31']],
    ['91', '2026-04-01', ['2026-01-01', '2026-04-01'], ['2025-10-02', '2025-12-31']],
    // The default on 28 January runs from 1 January: the 28 days before.
    [null, '2026-01-28', ['2026-01-01', '2026-01-28'], ['2025-12-04', '2025-12-31']],
    // 7 days from the 1st (This Month to date as a token): the week before, not four weeks back.
    ['7', '2026-04-07', ['2026-04-01', '2026-04-07'], ['2026-03-25', '2026-03-31']],
]);

test('any other bare digits are that many days; anything else, the default 28', function () {
    expect(periodOf('30')->days())->toBe(30)
        ->and(periodOf('+91')->days())->toBe(91)
        ->and(compareDates(periodOf('30')))->toBe(['2026-08-25', '2026-09-23'])
        ->and(periodOf('0')->days())->toBe(28)
        ->and(periodOf('-5')->days())->toBe(28)
        ->and(periodOf('999999')->days())->toBe(28)
        ->and(periodOf('2026-13')->days())->toBe(28)
        ->and(periodOf('2026-02-31')->days())->toBe(28)
        ->and(periodOf('soon')->days())->toBe(28)
        ->and(periodOf('')->days())->toBe(28);
});

test('a month token is the month, compared with the weeks before by Day of Week, or the month before by Exact Date', function () {
    $september = periodOf('2026-09');

    expect($september->start()->toDateString())->toBe('2026-09-01')
        ->and($september->end->toDateString())->toBe('2026-09-30')
        ->and($september->days())->toBe(30)
        ->and(compareDates($september))->toBe(['2026-07-28', '2026-08-26'])
        ->and(compareDates(periodOf('2026-09', align: 'date')))->toBe(['2026-08-01', '2026-08-31'])
        ->and($september->toArray()['query'])->toBe(['period' => '2026-09']);
});

test('a range token is its days, earliest first; to date it opens on Exact Date, as This Month', function () {
    expect(compareDates(periodOf('2026-10-19..2026-10-25')))->toBe(['2026-10-12', '2026-10-18'])
        ->and(periodOf('2026-10-25..2026-10-19')->start()->toDateString())->toBe('2026-10-19')
        // 1 to 28 October as dates picked: This Month to date, so the same dates last month (HITL 39).
        ->and(periodOf('2026-10-01..2026-10-28')->align->value)->toBe('date')
        ->and(compareDates(periodOf('2026-10-01..2026-10-28')))->toBe(['2026-09-01', '2026-09-28'])
        // The default's days, but picked: the query keeps the token, so a link reads back as the same compare.
        ->and(periodOf('2026-10-01..2026-10-28')->query())->toBe(['period' => '2026-10-01..2026-10-28'])
        ->and(periodOf('2026-10-01..2026-10-28', align: 'weekday')->query())->toBe(['period' => '2026-10-01..2026-10-28', 'align' => 'weekday']);
});

test('Previous Year is the same weekdays a year before by Day of Week, the same dates by Exact Date', function () {
    $year = periodOf('2026-10-19..2026-10-25', 'year');

    expect($year->mode->value)->toBe('year')
        ->and(compareDates($year))->toBe(['2025-10-20', '2025-10-26'])
        ->and(compareDates(periodOf('2026-10-19..2026-10-25', 'year', 'date')))->toBe(['2025-10-19', '2025-10-25'])
        ->and($year->query())->toBe(['period' => '2026-10-19..2026-10-25', 'compare' => 'year'])
        ->and($year->toArray()['compare'])->toBe(['mode' => 'year', 'align' => 'weekday', 'start' => '2025-10-20', 'end' => '2025-10-26']);
});

test('a custom compare range is the dates picked, kept within the data, whatever Match By says', function () {
    $custom = periodOf('2026-10-19..2026-10-25', '2026-06-01..2026-06-30', 'date', first: '2026-06-10');

    expect($custom->mode->value)->toBe('custom')
        // Cut to the first order, as the prototype's picker keeps it (v1.1 shell.js:2889).
        ->and(compareDates($custom))->toBe(['2026-06-10', '2026-06-30'])
        ->and($custom->query())->toBe(['period' => '2026-10-19..2026-10-25', 'compare' => '2026-06-10..2026-06-30', 'align' => 'date'])
        // A range past the as-of date ends there.
        ->and(compareDates(periodOf('2026-10-19..2026-10-25', '2026-10-01..2026-12-31')))->toBe(['2026-10-01', '2026-10-28'])
        // Anything else is the period before.
        ->and(periodOf('2026-10-19..2026-10-25', '5,8')->mode->value)->toBe('previous')
        ->and(periodOf('2026-10-19..2026-10-25', 'previous')->query())->toBe(['period' => '2026-10-19..2026-10-25']);
});

test('a custom compare range wholly before the first order is kept as asked, and has no data', function () {
    $before = periodOf('2026-10-19..2026-10-25', '2024-01-01..2024-01-07', first: '2025-06-12');

    // Not shrunk to the first order's day, which would compare with one day and show no change and no note.
    expect($before->mode->value)->toBe('custom')
        ->and($before->previous())->toBeNull()
        ->and($before->dayBefore())->toBeNull()
        ->and($before->previousHolds('2025-06-12'))->toBeFalse()
        ->and($before->toArray()['previous'])->toBeNull()
        ->and($before->toArray()['compare'])->toMatchArray(['mode' => 'custom', 'start' => '2024-01-01', 'end' => '2024-01-07'])
        ->and($before->query())->toBe(['period' => '2026-10-19..2026-10-25', 'compare' => '2024-01-01..2024-01-07'])
        ->and($before->span())->toEqual([periodDay('2026-10-19'), periodDay('2026-10-25')])
        // One that ends on the first order's day has that day's data.
        ->and(compareDates(periodOf('2026-10-19..2026-10-25', '2024-01-01..2025-06-12', first: '2025-06-12')))->toBe(['2025-06-12', '2025-06-12']);
});

test('the end is no later than the as-of date, and a start before the first order is cut there', function () {
    $late = periodOf('2026-10-20..2026-11-30');
    $early = periodOf('2026-09', first: '2026-09-15');
    $before = periodOf('2024-01-01..2024-01-31', first: '2025-06-12');

    expect($late->end->toDateString())->toBe('2026-10-28')
        ->and($late->days())->toBe(9)
        ->and($early->start()->toDateString())->toBe('2026-09-15')
        ->and($early->isCut())->toBeTrue()
        ->and($early->days())->toBe(30)
        ->and($early->previous())->toBeNull()
        ->and($early->dayBefore())->toBeNull()
        ->and($early->toArray())->toMatchArray(['start' => '2026-09-15', 'end' => '2026-09-30', 'cut' => true, 'previous' => null, 'dayBefore' => null])
        // Wholly before the first order: no data, so the default last 28 days.
        ->and([$before->start()->toDateString(), $before->end->toDateString(), $before->isCut()])->toBe(['2026-10-01', '2026-10-28', false])
        ->and($before->days())->toBe(28)
        ->and($before->query())->toBe([]);
});

test('a compare range starting before the first order has nothing to compare with; its last day may still have', function () {
    // The 28 days before start on 3 Sep, before the first order on 10 Sep; their last day, 30 Sep, is after it.
    $period = periodOf('28', first: '2026-09-10');

    expect($period->previous())->toBeNull()
        ->and($period->dayBefore()?->toDateString())->toBe('2026-09-30')
        ->and($period->compare()[0]->toDateString())->toBe('2026-09-03')
        ->and($period->toArray()['compare'])->toBe(['mode' => 'previous', 'align' => 'weekday', 'start' => '2026-09-03', 'end' => '2026-09-30']);
});

test('a reader fetches the period, the compare range and the day before at once, and tells their days apart', function () {
    $period = periodOf('2026-10-19..2026-10-25', '2026-10-26..2026-10-28');
    $span = $period->span();

    expect([$span[0]->toDateString(), $span[1]->toDateString()])->toBe(['2026-10-19', '2026-10-28'])
        ->and($period->holds('2026-10-25'))->toBeTrue()
        ->and($period->holds('2026-10-26'))->toBeFalse()
        ->and($period->previousHolds('2026-10-26'))->toBeTrue()
        ->and($period->previousHolds('2026-10-25'))->toBeFalse()
        // Previous Year leaves a gap: none of it is the compare range's.
        ->and(periodOf('2026-10-19..2026-10-25', 'year')->previousHolds('2026-01-01'))->toBeFalse();
});

test('the query is the URL\'s short form, defaults left out', function () {
    expect(periodOf(null)->query())->toBe([])
        ->and(periodOf('28')->query())->toBe([])
        ->and(periodOf('2026-10-19..2026-10-25')->query())->toBe(['period' => '2026-10-19..2026-10-25'])
        // The last N days stay digits, so they keep rolling and keep their compare.
        ->and(periodOf('91')->query())->toBe(['period' => '91'])
        ->and(periodOf('+91')->query())->toBe(['period' => '91'])
        ->and(periodOf('28', 'year')->query())->toBe(['compare' => 'year'])
        ->and(periodOf('28', null, 'date')->query())->toBe(['align' => 'date']);
});

test('a request\'s query gives the period; a value that is not a string is not one', function () {
    $from = fn (string $uri): Period => Period::fromRequest(Request::create($uri), periodDay('2026-10-28'), periodDay('2024-01-01'));

    expect($from('/lifecycle?period=2026-09&compare=year&align=date')->query())->toBe(['period' => '2026-09', 'compare' => 'year', 'align' => 'date'])
        ->and($from('/lifecycle?period[]=2026-09')->days())->toBe(28)
        ->and(Period::fromRequest(null, periodDay('2026-10-28'), periodDay('2024-01-01'))->query())->toBe([]);
});

test('the period names the day every preset ends by, so the filter tells a preset from dates picked', function () {
    expect(periodOf('2026-09')->toArray()['today'])->toBe('2026-10-28')
        ->and(periodOf(null)->toArray()['today'])->toBe('2026-10-28')
        // The old filter's fixed presets are gone: the shared filter offers its own.
        ->and(periodOf(null)->toArray())->not->toHaveKey('options');
});
