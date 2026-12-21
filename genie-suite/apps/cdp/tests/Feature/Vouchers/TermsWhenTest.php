<?php

use App\Customer\PublicHolidays;
use App\Customer\Vouchers\DiscountType;
use App\Customer\Vouchers\NotApplicable;
use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\Terms;
use Carbon\CarbonImmutable;

/**
 * When a Voucher can be used (v1.1's When It Can Be Used, V4): its times' edges, a holiday's count of states, and the
 * Malaysian day an instant falls on.
 */

/**
 * RM1 off from 1 Jan 2026, with no last day, on these days and times.
 *
 * @param  list<int>|null  $days
 * @param  list<array{starts_at: string, ends_at: string}>|null  $times
 */
function whenTerms(?array $days, ?array $times, bool $notOnPublicHolidays = false): Terms
{
    return new Terms(DiscountType::Amount, 100, null, null, 0, CarbonImmutable::parse('2026-01-01'), null, days: $days, times: $times, notOnPublicHolidays: $notOnPublicHolidays);
}

/** Why the terms do not apply to an order at a Malaysian time ('2026-12-14 14:00', a Monday), or null when they do. */
function reasonAt(Terms $terms, string $malaysian, ?PublicHolidays $holidays = null): ?string
{
    return $terms->notApplicable(new Order, CarbonImmutable::parse($malaysian, 'Asia/Kuala_Lumpur'), $holidays ?? new PublicHolidays)?->value;
}

test('a time includes its start and not its end, and one until midnight takes 23:59 and not the next day\'s 00:00', function () {
    // Mondays and Tuesdays, 2pm–5pm and 7pm–midnight; 14 Dec 2026 is a Monday.
    $terms = whenTerms([1, 2], [['starts_at' => '14:00', 'ends_at' => '17:00'], ['starts_at' => '19:00', 'ends_at' => '24:00']]);

    expect(reasonAt($terms, '2026-12-14 13:59'))->toBe('outside_hours')
        ->and(reasonAt($terms, '2026-12-14 14:00'))->toBeNull()
        ->and(reasonAt($terms, '2026-12-14 16:59:59'))->toBeNull()
        ->and(reasonAt($terms, '2026-12-14 17:00'))->toBe('outside_hours')
        ->and(reasonAt($terms, '2026-12-14 18:59'))->toBe('outside_hours')
        ->and(reasonAt($terms, '2026-12-14 19:00'))->toBeNull()
        ->and(reasonAt($terms, '2026-12-14 23:59:59'))->toBeNull()
        // Tuesday's 00:00 is the next day's, before its first time.
        ->and(reasonAt($terms, '2026-12-15 00:00'))->toBe('outside_hours')
        ->and(reasonAt($terms, '2026-12-15 15:00'))->toBeNull()
        // Wednesday is not one of its days.
        ->and(reasonAt($terms, '2026-12-16 15:00'))->toBe('outside_hours');

    // On every day, until midnight, Sunday's last minute and not Monday's first.
    $late = whenTerms(null, [['starts_at' => '22:00', 'ends_at' => '24:00']]);
    expect(reasonAt($late, '2026-12-13 23:59'))->toBeNull()
        ->and(reasonAt($late, '2026-12-14 00:00'))->toBe('outside_hours');
});

test('a Voucher not on public holidays skips a holiday kept in 9 of the 16 states, a national one, and not one kept in 8, nor two that together make 9', function () {
    $directory = sys_get_temp_dir().'/cdp-holidays-'.uniqid();
    mkdir($directory);
    $states = PublicHolidays::STATES;
    file_put_contents("{$directory}/my-2026.json", json_encode([
        ['date' => '2026-05-05', 'name' => 'Nine', 'states' => array_slice($states, 0, 9), 'provisional' => false],
        ['date' => '2026-05-06', 'name' => 'Eight', 'states' => array_slice($states, 0, 8), 'provisional' => false],
        ['date' => '2026-05-07', 'name' => 'Five', 'states' => array_slice($states, 0, 5), 'provisional' => false],
        ['date' => '2026-05-07', 'name' => 'Four', 'states' => array_slice($states, 5, 4), 'provisional' => false],
        ['date' => '2026-05-08', 'name' => 'National', 'states' => [], 'provisional' => false],
    ]));

    try {
        $holidays = new PublicHolidays($directory);
        $terms = whenTerms(null, null, notOnPublicHolidays: true);

        expect(reasonAt($terms, '2026-05-05 12:00', $holidays))->toBe(NotApplicable::PublicHoliday->value)
            ->and(reasonAt($terms, '2026-05-06 12:00', $holidays))->toBeNull()
            ->and(reasonAt($terms, '2026-05-07 12:00', $holidays))->toBeNull()
            ->and(reasonAt($terms, '2026-05-08 12:00', $holidays))->toBe(NotApplicable::PublicHoliday->value)
            ->and(reasonAt($terms, '2026-05-09 12:00', $holidays))->toBeNull()
            // Without Not on Public Holidays, a holiday is a day like any other.
            ->and(reasonAt(whenTerms(null, null), '2026-05-05 12:00', $holidays))->toBeNull();
    } finally {
        unlink("{$directory}/my-2026.json");
        rmdir($directory);
    }
});

test('the holiday and the day of the week are Malaysia\'s, 8 hours ahead of UTC: 24 Dec 2026 17:00 UTC is Christmas Day there', function () {
    $holidays = new PublicHolidays;
    $reason = fn (Terms $terms, string $utc): ?string => $terms->notApplicable(new Order, CarbonImmutable::parse($utc, 'UTC'), $holidays)?->value;
    $notOnHolidays = whenTerms(null, null, notOnPublicHolidays: true);

    // Christmas Day runs from 24 Dec 16:00 UTC to 25 Dec 16:00 UTC.
    expect($reason($notOnHolidays, '2026-12-24 15:59:59'))->toBeNull()
        ->and($reason($notOnHolidays, '2026-12-24 16:00:00'))->toBe('public_holiday')
        ->and($reason($notOnHolidays, '2026-12-24 17:00:00'))->toBe('public_holiday')
        ->and($reason($notOnHolidays, '2026-12-25 15:59:59'))->toBe('public_holiday')
        ->and($reason($notOnHolidays, '2026-12-25 16:00:00'))->toBeNull();

    // Mondays until 1am: Sunday 13 Dec 16:30 UTC is Monday 00:30 in Malaysia.
    $earlyMonday = whenTerms([1], [['starts_at' => '00:00', 'ends_at' => '01:00']]);
    expect($reason($earlyMonday, '2026-12-13 16:30:00'))->toBeNull()
        ->and($reason($earlyMonday, '2026-12-13 15:59:59'))->toBe('outside_hours')
        ->and($reason($earlyMonday, '2026-12-13 17:00:00'))->toBe('outside_hours');
});
