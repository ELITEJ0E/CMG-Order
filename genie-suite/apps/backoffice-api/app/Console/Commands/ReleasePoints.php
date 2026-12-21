<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Cdp\PointsReleases;
use Illuminate\Console\Command;

/**
 * Gives back the points Genie's CDP holds on orders that won't use them
 * (`points_holds`, App\Cdp\PointsReleases): gives back the holds of orders
 * staff cancelled in the portal, expires the holds of unpaid orders past
 * `held_until`, and sends again the releases due after their backoff.
 * Scheduled every minute (routes/console.php).
 */
class ReleasePoints extends Command
{
    protected $signature = 'cdp:release-points';

    protected $description = 'Give back points Genie\'s CDP holds on orders that won\'t use them';

    public function handle(PointsReleases $releases): int
    {
        $cancelled = $releases->cancelled();
        if ($cancelled > 0) {
            $this->info(sprintf('%d %s of cancelled orders to give back.', $cancelled, $cancelled === 1 ? 'hold' : 'holds'));
        }

        $counts = $releases->due();

        if (array_sum($counts) > 0) {
            $this->info(sprintf(
                '%d released, %d expired, %d spent already, %d still releasing.',
                $counts['released'], $counts['expired'], $counts['spent'], $counts['releasing'],
            ));
        }

        return self::SUCCESS;
    }
}
