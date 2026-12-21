<?php

declare(strict_types=1);

namespace App\Cdp;

use Carbon\CarbonImmutable;

/**
 * How long to wait before trying Genie's CDP again, for every outbox that
 * retries it: events (EventDelivery, `cdp_events`) and the release of points
 * held on orders (PointsReleases, `points_holds`).
 */
final class Backoff
{
    /** Minutes to wait after the 1st, 2nd, ... failed try; hourly after the last. */
    private const MINUTES = [1, 2, 5, 15, 30, 60];

    /** When something that has failed `$attempts` tries is due again (1 for one not tried yet). */
    public static function after(int $attempts, CarbonImmutable $now): CarbonImmutable
    {
        return $now->addMinutes(self::MINUTES[min(max($attempts, 1), count(self::MINUTES)) - 1]);
    }
}
