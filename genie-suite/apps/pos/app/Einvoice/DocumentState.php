<?php

namespace App\Einvoice;

use DateTimeImmutable;

/**
 * Where a document is at MyInvois (B14c) [LHDN: check 27], from its details: its status (`Submitted`, `Valid`,
 * `Invalid`, `Cancelled`), when its buyer asked for it to be rejected, and when it was cancelled. LHDN's reason text is
 * not kept: it is the buyer's free text.
 */
final readonly class DocumentState
{
    public function __construct(
        public string $status,
        public ?DateTimeImmutable $rejectRequestedAt = null,
        public ?DateTimeImmutable $cancelledAt = null,
    ) {}

    public function isCancelled(): bool
    {
        return $this->status === 'Cancelled' || $this->cancelledAt !== null;
    }
}
