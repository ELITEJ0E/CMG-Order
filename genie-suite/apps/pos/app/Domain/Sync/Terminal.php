<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * The device a command comes from: itself, its outlet, the counter it is paired to (whose number is in its order
 * numbers), and its open training session, if any (B15): commands are applied in the device's sequence order, so this
 * is the device's own mode at each command.
 */
final readonly class Terminal
{
    public function __construct(
        public string $deviceId,
        public string $outletId,
        public string $counterId,
        public int $counterNumber,
        public ?string $trainingSessionId = null,
    ) {}
}
