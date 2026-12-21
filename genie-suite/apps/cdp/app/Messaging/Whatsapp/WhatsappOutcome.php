<?php

namespace App\Messaging\Whatsapp;

/**
 * What the provider said about one phone when it was sent: accepted with its message ID, which later reports name, or
 * refused with why.
 */
final readonly class WhatsappOutcome
{
    private function __construct(public ?string $messageId, public ?WhatsappFailure $reason, public ?string $failure) {}

    public static function accepted(string $messageId): self
    {
        return new self($messageId, null, null);
    }

    public static function refused(WhatsappFailure $reason, ?string $failure = null): self
    {
        return new self(null, $reason, $failure ?? $reason->label());
    }

    public function isAccepted(): bool
    {
        return $this->messageId !== null;
    }
}
