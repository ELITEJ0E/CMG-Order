<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

/** A drawer session is open from its opening float until it is counted, which closes it for good. */
enum DrawerStatus: string
{
    case Open = 'open';
    case Counted = 'counted';
}
