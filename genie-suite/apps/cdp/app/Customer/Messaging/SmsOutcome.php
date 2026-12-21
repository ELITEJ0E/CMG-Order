<?php

namespace App\Customer\Messaging;

/**
 * What a gateway said about one number: accepted with its message ID, or refused with its reason.
 */
final readonly class SmsOutcome
{
    private function __construct(public ?string $messageId, public ?string $failure) {}

    public static function accepted(string $messageId): self
    {
        return new self($messageId, null);
    }

    public static function refused(string $failure): self
    {
        return new self(null, $failure);
    }

    public function isAccepted(): bool
    {
        return $this->messageId !== null;
    }
}
