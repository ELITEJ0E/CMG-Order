<?php

declare(strict_types=1);

namespace App\Domain\Training\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The device's training session ended (the banner's End training): by anyone signed in, with no approval. A session
 * ended already stays as it was. The session's open or held training orders stay as they are on the server; the device
 * drops them.
 */
final readonly class TrainingEnded implements TrainingCommand
{
    public function __construct(public string $trainingSessionId) {}

    public static function type(): string
    {
        return 'TrainingEnded';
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
