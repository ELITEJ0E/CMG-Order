<?php

declare(strict_types=1);

namespace App\Domain\Clock\Commands;

use App\Domain\Sync\Command;

/** A command about one clock entry, which ClockReducer applies to it. */
interface ClockCommand extends Command
{
    public function clockEntryId(): string;
}
