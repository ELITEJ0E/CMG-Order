<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Events Genie's CDP has not taken yet (App\Cdp\EventDelivery). Needs the
// scheduler running: deploy/'s api-scheduler service. A run cut short holds
// its lock for 10 minutes at most.
Schedule::command('cdp:deliver')->everyMinute()->withoutOverlapping(10);

// Points held on orders that won't use them, given back (App\Cdp\PointsReleases).
// Its own lock, held 10 minutes at most, as above.
Schedule::command('cdp:release-points')->everyMinute()->withoutOverlapping(10);
