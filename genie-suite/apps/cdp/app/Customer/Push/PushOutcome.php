<?php

namespace App\Customer\Push;

/**
 * What a provider said about one phone (slice 9c, D12): accepted with its message ID; rejected, the token being no
 * longer valid, so the phone is set inactive; refused, this push failing on this phone for good; or unavailable, the
 * provider not taking it now, so it is tried again later.
 */
final readonly class PushOutcome
{
    private function __construct(public PushOutcomeKind $kind, public ?string $messageId, public ?string $failure) {}

    public static function accepted(string $messageId): self
    {
        return new self(PushOutcomeKind::Accepted, $messageId, null);
    }

    public static function rejected(string $failure): self
    {
        return new self(PushOutcomeKind::Rejected, null, $failure);
    }

    public static function refused(string $failure): self
    {
        return new self(PushOutcomeKind::Refused, null, $failure);
    }

    public static function unavailable(string $failure): self
    {
        return new self(PushOutcomeKind::Unavailable, null, $failure);
    }

    public function isAccepted(): bool
    {
        return $this->kind === PushOutcomeKind::Accepted;
    }
}
