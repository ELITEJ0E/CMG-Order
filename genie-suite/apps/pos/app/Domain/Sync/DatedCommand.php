<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * A sale or drawer command that files its record under a business day: the device's `business_date` when it did it
 * (the outlet's day it had open, which can run past midnight). The server takes the day's lock before applying it,
 * and opens the day if the outlet has none for the date (flagged `day_opened_by_record`), so every record lands in a
 * Z-report.
 */
interface DatedCommand extends Command
{
    /** `YYYY-MM-DD` */
    public function businessDate(): string;
}
