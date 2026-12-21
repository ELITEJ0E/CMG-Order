<?php

namespace App\Customer\Moments;

use App\Customer\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Writes the day's `lapsed` Moments for every Tenant (slice 10, D12), and those of the two days before in case a run was
 * missed, and the `birthday` and `points_expiring` Moments up to 60 days ahead (K8a). Writing one twice changes nothing.
 */
#[Signature('moments:record {--date= : The Malaysian business day to write, instead of today}')]
#[Description('Write the day\'s lapsed Member Moments, and the birthdays and expiring points ahead')]
final class RecordMoments extends Command
{
    public function handle(Moments $moments): int
    {
        $today = $this->option('date') === null
            ? BusinessDay::today()
            : CarbonImmutable::parse($this->option('date'), BusinessDay::TIMEZONE)->startOfDay();
        $written = $moments->recordDaily($today);

        $this->components->info("Wrote {$written['birthday']} birthday, {$written['points_expiring']} points expiring and {$written['lapsed']} lapsed Moments as of {$today->toDateString()}.");

        return self::SUCCESS;
    }
}
