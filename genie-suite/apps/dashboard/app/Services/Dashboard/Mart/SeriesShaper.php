<?php

namespace App\Services\Dashboard\Mart;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pure array-shaping functions extracted from DailyMartQuery, with no DB
 * dependency. This is the array shape app/Http/Resources/** depends on for
 * chart series, so it stays byte-identical to the code it replaces.
 */
final class SeriesShaper
{
    /**
     * Positional list for every calendar day in the range (zeros for missing days).
     * Used for previous-period comparison so index N aligns with day N of the
     * current series, regardless of month length.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, list<int|float>|list<string>>
     */
    public static function positional(Collection $rows, array $metrics, string $dateColumn, Carbon $start, Carbon $end): array
    {
        $byDate = $rows->keyBy(
            fn ($row) => Carbon::parse($row->{$dateColumn})->toDateString(),
        );

        $dates = [];
        $labels = [];
        $cursor = $start->copy()->startOfDay();
        $endCursor = $end->copy()->startOfDay();

        while ($cursor->lte($endCursor)) {
            $dates[] = $cursor->toDateString();
            $labels[] = $cursor->format('j M');
            $cursor->addDay();
        }

        $series = collect($metrics)->mapWithKeys(function (array $config, string $key) use ($byDate, $dates) {
            $cast = $config['cast'] ?? 'float';

            $values = [];
            foreach ($dates as $date) {
                $raw = $byDate->get($date)?->{$key};

                $values[] = match ($cast) {
                    'int' => (int) ($raw ?? 0),
                    default => (float) ($raw ?? 0),
                };
            }

            return [$key => $values];
        })->all();

        $series['labels'] = $labels;

        return $series;
    }

    /**
     * Monthly series keyed by day-of-month (1..last day with data), not padded
     * to month end.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, array<string, int|float>|list<string>>
     */
    public static function dayKeyed(Collection $rows, array $metrics, string $dateColumn): array
    {
        $byDay = $rows->keyBy(fn ($row) => (string) Carbon::parse($row->{$dateColumn})->day);

        $lastDay = $byDay->keys()->map(fn ($day) => (int) $day)->max();

        if ($lastDay === null) {
            $empty = collect($metrics)->mapWithKeys(fn (array $config, string $key) => [$key => []])->all();
            $empty['labels'] = [];

            return $empty;
        }

        $labels = range(1, $lastDay);

        $series = collect($metrics)->mapWithKeys(function (array $config, string $key) use ($byDay, $labels) {
            $cast = $config['cast'] ?? 'float';

            $values = [];
            foreach ($labels as $day) {
                $raw = $byDay->get((string) $day)?->{$key};

                $values[(string) $day] = match ($cast) {
                    'int' => (int) ($raw ?? 0),
                    default => (float) ($raw ?? 0),
                };
            }

            return [$key => $values];
        })->all();

        $series['labels'] = array_map(strval(...), $labels);

        return $series;
    }

    /**
     * Positional list ordered by the query's own ORDER BY, with human-readable
     * date labels — used when neither dayKeyed() nor positional() padding applies.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, list<int|float>|list<string>>
     */
    public static function plain(Collection $rows, array $metrics, string $dateColumn): array
    {
        $series = collect($metrics)->mapWithKeys(function (array $config, string $key) use ($rows) {
            $cast = $config['cast'] ?? 'float';

            return [$key => $rows->map(function ($row) use ($key, $cast) {
                $raw = $row->{$key};

                return match ($cast) {
                    'int' => (int) ($raw ?? 0),
                    default => (float) ($raw ?? 0),
                };
            })->values()->all()];
        })->all();

        $series['labels'] = $rows
            ->map(fn ($row) => Carbon::parse($row->{$dateColumn})->format('j M'))
            ->values()
            ->all();

        return $series;
    }
}
