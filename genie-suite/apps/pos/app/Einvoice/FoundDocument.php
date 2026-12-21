<?php

namespace App\Einvoice;

/** A document MyInvois has under our number (B14a): found when a submission's answer was lost, or a duplicate. */
final readonly class FoundDocument
{
    public function __construct(
        public string $uuid,
        public string $submissionUid,
        public string $status,
        public ?string $longId,
    ) {}
}
