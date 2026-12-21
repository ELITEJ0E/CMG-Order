<?php

namespace App\Http\Reports;

use App\Http\Api\ApiProblem;

/**
 * A business date in a path (`2026-12-10`): the routes take only the shape, this the calendar.
 */
final class BusinessDate
{
    public const PATTERN = '\d{4}-\d{2}-\d{2}';

    /** @throws ApiProblem 404 `not_found` for a date no calendar has */
    public static function from(string $date): string
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));

        if (! checkdate($month, $day, $year)) {
            throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');
        }

        return $date;
    }
}
