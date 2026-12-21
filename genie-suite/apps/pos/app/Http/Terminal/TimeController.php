<?php

namespace App\Http\Terminal;

use Illuminate\Support\Facades\Date;

final class TimeController
{
    /**
     * The server's time.
     *
     * A device compares it with its own clock, so the times it records offline can be trusted or corrected when they
     * sync. RFC 3339 in UTC, to the millisecond.
     */
    public function __invoke(): array
    {
        return [
            /**
             * @format date-time
             *
             * @example 2026-12-10T05:16:00.123Z
             */
            'now' => Date::now('UTC')->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }
}
