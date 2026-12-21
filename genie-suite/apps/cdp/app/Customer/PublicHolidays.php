<?php

namespace App\Customer;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Malaysia's public holidays, national and by state (HITL 3: Coming Up and the Calendar show them), from a file a
 * year in `resources/holidays`, transcribed from the gazette. The Islamic holidays move each year and are gazetted
 * then, so next year's file is added before October (a test fails from 1 October without it). A holiday over several
 * days in a row, with the same name and states, is one. A date the gazette marks subject to change (the moon sighting)
 * is provisional.
 *
 * Home's Coming Up and the Calendar list them all; a Voucher "Not on Public Holidays" skips the days most states keep
 * (`isVoucherHoliday`). The CDP's Customer API reads the list for that, so it lives here, beside BusinessDay
 * (ADR-025), and Home reads it from here. One instance is shared (a singleton), so each year's file is read once.
 */
final class PublicHolidays
{
    /** Every state and federal territory: a holiday in all of them is national. */
    public const array STATES = [
        'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah',
        'Sarawak', 'Selangor', 'Terengganu', 'Kuala Lumpur', 'Labuan', 'Putrajaya',
    ];

    /**
     * A Voucher "Not on Public Holidays" skips a holiday kept in at least this many of the 16 states: the national ones,
     * and those most states keep, Deepavali, New Year's Day and the replacement days among them (CDP prototype v1.1's
     * sample list, `voucher-data.js`). The CDP has no outlet states, so the rule is the same at every outlet.
     */
    public const int VOUCHER_HOLIDAY_STATES = 9;

    private string $directory;

    /** @var array<int, array<string, true>> by year, the dates a Voucher "Not on Public Holidays" skips */
    private array $voucherHolidays = [];

    /** @param  string|null  $directory  where the files are; `resources/holidays` */
    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? resource_path('holidays');
    }

    /** A year's file: `my-2026.json`, a list of `{date, name, states, provisional}`, `states` every state where it is kept. */
    public function path(int $year): string
    {
        return "{$this->directory}/my-{$year}.json";
    }

    /**
     * Whether a Voucher "Not on Public Holidays" skips the Malaysian day: a holiday is kept on it in at least
     * VOUCHER_HOLIDAY_STATES states. A year with no file has none (the yearly update: EventsTest fails without it).
     */
    public function isVoucherHoliday(CarbonInterface $day): bool
    {
        $year = $day->year;
        $this->voucherHolidays[$year] ??= collect($this->days($year))
            ->filter(fn (array $holiday): bool => (self::national($holiday['states']) ? count(self::STATES) : count(array_intersect(self::STATES, $holiday['states']))) >= self::VOUCHER_HOLIDAY_STATES)
            ->mapWithKeys(fn (array $holiday): array => [$holiday['date'] => true])
            ->all();

        return isset($this->voucherHolidays[$year][$day->toDateString()]);
    }

    /**
     * The holidays touching the days asked for, first first; `states` is empty for a national one.
     *
     * @return list<array{name: string, from: string, until: string, states: list<string>, provisional: bool}>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = collect(range($from->year, $to->year))
            ->flatMap(fn (int $year): array => $this->days($year))
            ->map(fn (array $day): array => ['date' => $day['date'], 'name' => $day['name'], 'states' => self::national($day['states']) ? [] : array_values($day['states']), 'provisional' => (bool) $day['provisional']])
            ->sortBy('date')
            ->values();

        $holidays = [];

        foreach ($days as $day) {
            $last = array_key_last($holidays);
            $runs = $last !== null
                && $holidays[$last]['name'] === $day['name'] && $holidays[$last]['states'] === $day['states']
                && CarbonImmutable::parse($holidays[$last]['until'])->addDay()->toDateString() === $day['date'];

            if ($runs) {
                $holidays[$last]['until'] = $day['date'];
                $holidays[$last]['provisional'] = $holidays[$last]['provisional'] || $day['provisional'];
            } else {
                $holidays[] = ['name' => $day['name'], 'from' => $day['date'], 'until' => $day['date'], 'states' => $day['states'], 'provisional' => $day['provisional']];
            }
        }

        return array_values(array_filter($holidays, fn (array $holiday): bool => $holiday['from'] <= $to->toDateString() && $holiday['until'] >= $from->toDateString()));
    }

    /**
     * A year's file as it is, or none without one.
     *
     * @return list<array{date: string, name: string, states: list<string>, provisional: bool}>
     */
    private function days(int $year): array
    {
        return is_file($this->path($year)) ? json_decode((string) file_get_contents($this->path($year)), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    /**
     * @param  list<string>  $states
     */
    private static function national(array $states): bool
    {
        return $states === [] || array_diff(self::STATES, $states) === [];
    }
}
