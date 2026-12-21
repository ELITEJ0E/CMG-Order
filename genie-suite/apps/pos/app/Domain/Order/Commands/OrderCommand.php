<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\Command;

/** A command about one order, which OrderReducer applies to it. */
interface OrderCommand extends Command
{
    public function orderId(): string;
}
