<?php

namespace App\Customer\Push;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sets inactive the phones whose app has not sent its token for 60 days (slice 9c, D20), weekly. The app sends it at
 * sign-in and monthly in the background, so such a phone has most likely lost the app.
 */
#[Signature('push:inactivate-stale')]
#[Description('Set inactive the push devices not heard from for 60 days')]
final class InactivateStaleDevices extends Command
{
    public function handle(): int
    {
        $inactive = PushDevices::inactivateStale();

        $this->components->info("Set {$inactive} push devices inactive.");

        return self::SUCCESS;
    }
}
