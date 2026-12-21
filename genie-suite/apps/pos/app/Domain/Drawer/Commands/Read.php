<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Sync\PayloadReader;

/** The limits the drawer commands share. */
final class Read
{
    /** The most cash, in sen, one drawer movement or count names (RM 10 million). */
    public const MAX_AMOUNT = 1_000_000_000;

    /** A reason's text, as the device showed it from the outlet's reasons. */
    public const MAX_REASON = 200;

    public static function reason(PayloadReader $reader): string
    {
        return $reader->string('reason', self::MAX_REASON, 1);
    }
}
