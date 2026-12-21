<?php

declare(strict_types=1);

namespace App\Domain\Training\Commands;

use App\Domain\Sync\Command;

/** A command about one training session, which TrainingReducer applies to it. */
interface TrainingCommand extends Command
{
    public function trainingSessionId(): string;
}
