<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Sync\Command;

/** A command about one drawer session, which DrawerReducer applies to it. All work offline: the drawer is at the till. */
interface DrawerCommand extends Command
{
    public function drawerSessionId(): string;
}
