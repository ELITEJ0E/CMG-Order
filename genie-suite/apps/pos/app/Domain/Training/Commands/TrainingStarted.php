<?php

declare(strict_types=1);

namespace App\Domain\Training\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The device turned into training mode (`start_training_mode`: a manager, or a cashier with a manager's approval), a
 * new session named by the device. Offline too. It names no business day: practice opens none.
 */
final readonly class TrainingStarted implements TrainingCommand
{
    public function __construct(public string $trainingSessionId) {}

    public static function type(): string
    {
        return 'TrainingStarted';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('training_session_id');
        $reader->finish();

        return new self($id);
    }

    public function trainingSessionId(): string
    {
        return $this->trainingSessionId;
    }
}
