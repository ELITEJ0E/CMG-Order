<?php

use Genie\Period\Compare;
use Genie\Period\CompareAlign;
use Genie\Period\CompareMode;
use Genie\Period\PeriodToken;

/** The Guidelines' examples (§6.3, §7) are on their date: Monday 2 November 2026. */
function guidelinesToday(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-11-02');
}

/**
 * The compare dates for a period token, as the Dashboard's `?period=` reads it.
 *
 * @return array{0: string, 1: string}
 */
function compared(string $period, CompareMode $mode = CompareMode::Previous, CompareAlign $align = CompareAlign::Weekday, ?DateTimeInterface $today = null): array
{
    [$start, $end] = PeriodToken::parse($period);

    return Compare::range($mode, $start, $end, $align, $today ?? guidelinesToday());
}

test('Previous Period matches by Day of Week or Exact Date (Guidelines §6.2)', function () {
    $date = CompareAlign::Date;
    $previous = CompareMode::Previous;

    // Last 28 Days is whole weeks: the same either way.
    expect(compared('2026-10-06..2026-11-02'))->toBe(['2026-09-08', '2026-10-05'])
        ->and(compared('2026-10-06..2026-11-02', $previous, $date))->toBe(['2026-09-08', '2026-10-05'])
        // One day: the same weekday last week (D11), or the day before.
        ->and(compared('2026-11-02'))->toBe(['2026-10-26', '2026-10-26'])
        ->and(compared('2026-11-02', $previous, $date))->toBe(['2026-11-01', '2026-11-01'])
        ->and(compared('2026-10-31'))->toBe(['2026-10-24', '2026-10-24'])
        ->and(compared('2026-10-31', $previous, $date))->toBe(['2026-10-30', '2026-10-30'])
        // This Month: the same weekdays 4 weeks earlier, or the same dates last month.
        ->and(compared('2026-11-01..2026-11-02'))->toBe(['2026-10-04', '2026-10-05'])
        ->and(compared('2026-11-01..2026-11-02', $previous, $date))->toBe(['2026-10-01', '2026-10-02'])
        // A range: back by whole weeks, or as many days just before.
        ->and(compared('2026-08-03..2026-08-09'))->toBe(['2026-07-27', '2026-08-02'])
        ->and(compared('2026-07-06..2026-07-15'))->toBe(['2026-06-22', '2026-07-01'])
        ->and(compared('2026-07-06..2026-07-15', $previous, $date))->toBe(['2026-06-26', '2026-07-05'])
        // 1 to 10 July is not This Month on 2 November: a range like any other.
        ->and(compared('2026-07-01..2026-07-10', $previous, $date))->toBe(['2026-06-21', '2026-06-30'])
        // A month, or a run of them: back by whole weeks, or as many months before (HITL 38).
        ->and(compared('2026-09'))->toBe(['2026-07-28', '2026-08-26'])
        ->and(compared('2026-10'))->toBe(['2026-08-27', '2026-09-26'])
        ->and(compared('2026-09', $previous, $date))->toBe(['2026-08-01', '2026-08-31'])
        ->and(compared('2026-06-01..2026-08-31'))->toBe(['2026-02-23', '2026-05-25'])
        ->and(compared('2026-06-01..2026-08-31', $previous, $date))->toBe(['2026-03-01', '2026-05-31']);
});

test('the last 28, 91 and 364 days go back by their own length', function (int $days) {
    $end = '2026-11-02';
    $start = (new DateTimeImmutable($end))->modify('-'.($days - 1).' days')->format('Y-m-d');
    $back = fn (string $day) => (new DateTimeImmutable($day))->modify("-{$days} days")->format('Y-m-d');

    expect(Compare::previousPeriod($start, $end, CompareAlign::Weekday, guidelinesToday()))->toBe([$back($start), $back($end)]);
})->with([28, 91, 364]);

test('Previous Period is Previous Year where the two are the same (D8)', function () {
    $today = guidelinesToday();

    // Year to Date: its same days last year, matched like Previous Year.
    expect(compared('2026-01-01..2026-11-02', CompareMode::Previous, CompareAlign::Date))->toBe(['2025-01-01', '2025-11-02'])
        ->and(compared('2026-01-01..2026-11-02'))->toBe(['2025-01-02', '2025-11-03'])
        // Last 12 Months and a whole year: the twelve months before.
        ->and(compared('2025-11-01..2026-10-31'))->toBe(['2024-11-01', '2025-10-31'])
        ->and(compared('2025-01-01..2025-12-31'))->toBe(['2024-01-01', '2024-12-31'])
        ->and(Compare::previousIsYear('2026-01-01', '2026-11-02', $today))->toBeTrue()
        ->and(Compare::previousIsYear('2025-11-01', '2026-10-31', $today))->toBeTrue()
        ->and(Compare::previousIsYear('2026-01-01', '2026-10-31', $today))->toBeFalse()
        // A custom range from 1 January is a range, and so is this month in January.
        ->and(Compare::previousIsYear('2026-01-01', '2026-03-05', $today))->toBeFalse()
        ->and(Compare::previousIsYear('2026-01-01', '2026-01-20', new DateTimeImmutable('2026-01-20')))->toBeFalse();
});

test('a rolling period goes back by whole weeks or its own days, even from the 1st (previousDays)', function () {
    $weekday = CompareAlign::Weekday;
    $date = CompareAlign::Date;

    // The last 91 days to 1 April 2025 start on 1 January: the 91 days before, not the year before.
    expect(Compare::previousDays('2025-01-01', '2025-04-01', $weekday))->toBe(['2024-10-02', '2024-12-31'])
        // The last 7 days from the 1st: the week before, not four weeks back.
        ->and(Compare::previousDays('2026-04-01', '2026-04-07', $weekday))->toBe(['2026-03-25', '2026-03-31'])
        // Whole months by Exact Date: as many days just before, not the months before.
        ->and(Compare::previousDays('2026-02-01', '2026-02-28', $date))->toBe(['2026-01-04', '2026-01-31'])
        ->and(Compare::previousDays('2026-10-06', '2026-10-15', $weekday))->toBe(['2026-09-22', '2026-10-01'])
        ->and(Compare::previousDays('2026-10-06', '2026-10-15', $date))->toBe(['2026-09-26', '2026-10-05'])
        // Where previousPeriod() has no special case, the two agree.
        ->and(Compare::previousDays('2026-10-06', '2026-11-02', $weekday))->toBe(compared('2026-10-06..2026-11-02'));
});

test('Previous Year matches the ISO week and weekday, or the date (D7)', function () {
    $year = CompareMode::Year;
    $date = CompareAlign::Date;
    $weekday = CompareAlign::Weekday;

    expect(compared('2026-10-06..2026-11-02', $year))->toBe(['2025-10-07', '2025-11-03'])
        ->and(compared('2026-10-06..2026-11-02', $year, $date))->toBe(['2025-10-06', '2025-11-02'])
        ->and(compared('2026-11-02', $year))->toBe(['2025-11-03', '2025-11-03'])
        ->and(compared('2026-11-02', $year, $date))->toBe(['2025-11-02', '2025-11-02'])
        ->and(compared('2026-10-31', $year))->toBe(['2025-11-01', '2025-11-01'])
        ->and(compared('2026-08-03..2026-08-09', $year))->toBe(['2025-08-04', '2025-08-10'])
        ->and(compared('2026-08-03..2026-08-09', $year, $date))->toBe(['2025-08-03', '2025-08-09'])
        // Whole months meet the same months either way.
        ->and(compared('2026-09', $year))->toBe(['2025-09-01', '2025-09-30'])
        ->and(compared('2025-01-01..2025-12-31', $year))->toBe(['2024-01-01', '2024-12-31'])
        // After 2026's 53 weeks the same week is not 52 weeks back.
        ->and(Compare::yearBefore('2027-08-23', '2027-08-23', $weekday))->toBe(['2026-08-17', '2026-08-17'])
        // Week 53, which the year before lacks, goes 52 weeks back (HITL 40).
        ->and(Compare::yearBefore('2026-12-31', '2026-12-31', $weekday))->toBe(['2026-01-01', '2026-01-01'])
        ->and(Compare::yearBefore('2026-12-28', '2027-01-03', $weekday))->toBe(['2025-12-29', '2026-01-04'])
        // 29 February meets the 28th by date.
        ->and(Compare::yearBefore('2028-02-29', '2028-02-29', $date))->toBe(['2027-02-28', '2027-02-28']);
});

test('Custom Range compares with the dates picked, whatever Match By says', function () {
    expect(Compare::range(CompareMode::Custom, '2026-07-06', '2026-07-12', CompareAlign::Weekday, guidelinesToday(), ['2026-06-04', '2026-06-10']))
        ->toBe(['2026-06-04', '2026-06-10'])
        ->and(Compare::range(CompareMode::Custom, '2026-07-06', '2026-07-12', CompareAlign::Date, guidelinesToday(), ['2026-06-04', '2026-06-10']))
        ->toBe(['2026-06-04', '2026-06-10']);
});

test('a custom comparison needs its dates', function () {
    Compare::range(CompareMode::Custom, '2026-07-06', '2026-07-12', CompareAlign::Weekday, guidelinesToday());
})->throws(InvalidArgumentException::class);

test('This Month and Year to Date open on Exact Date, every other period on Day of Week (HITL 39)', function () {
    $today = guidelinesToday();

    expect(Compare::isToDate('2026-11-01', '2026-11-02', $today))->toBeTrue()
        ->and(Compare::defaultAlign('2026-11-01', '2026-11-02', $today))->toBe(CompareAlign::Date)
        ->and(Compare::defaultAlign('2026-01-01', '2026-11-02', $today))->toBe(CompareAlign::Date)
        // Today alone is a day, not to date; a month that ended is a month.
        ->and(Compare::isToDate('2026-11-02', '2026-11-02', $today))->toBeFalse()
        ->and(Compare::defaultAlign('2026-11-02', '2026-11-02', $today))->toBe(CompareAlign::Weekday)
        ->and(Compare::defaultAlign('2026-10-01', '2026-10-31', $today))->toBe(CompareAlign::Weekday)
        ->and(Compare::defaultAlign('2026-10-06', '2026-11-02', $today))->toBe(CompareAlign::Weekday);
});

test('today is read as the date it names, whatever its time and timezone', function () {
    $lateInKualaLumpur = new DateTimeImmutable('2026-11-02 23:59:00', new DateTimeZone('Asia/Kuala_Lumpur'));

    expect(Compare::isToDate('2026-11-01', '2026-11-02', $lateInKualaLumpur))->toBeTrue()
        ->and(compared('2026-11-01..2026-11-02', today: $lateInKualaLumpur))->toBe(['2026-10-04', '2026-10-05']);
});

test('isWholeMonths is from a month\'s first day to a month\'s last', function () {
    expect(Compare::isWholeMonths('2026-09-01', '2026-09-30'))->toBeTrue()
        ->and(Compare::isWholeMonths('2026-06-01', '2026-08-31'))->toBeTrue()
        ->and(Compare::isWholeMonths('2028-02-01', '2028-02-29'))->toBeTrue()
        ->and(Compare::isWholeMonths('2026-09-01', '2026-09-29'))->toBeFalse()
        ->and(Compare::isWholeMonths('2026-09-02', '2026-09-30'))->toBeFalse();
});
