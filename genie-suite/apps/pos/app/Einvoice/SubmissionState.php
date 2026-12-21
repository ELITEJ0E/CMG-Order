<?php

namespace App\Einvoice;

/**
 * Where a submission is at MyInvois (B14a) [LHDN: check]: overall `InProgress`, `Valid`, `Partially Valid` or
 * `Invalid`, and each document's UUID, our number, status (`Submitted`, `Valid`, `Invalid`, `Cancelled`) and, once
 * valid, its long ID.
 */
final readonly class SubmissionState
{
    /** @param  list<array{uuid: string, number: string|null, status: string, long_id: string|null}>  $documents */
    public function __construct(
        public string $overallStatus,
        public array $documents,
    ) {}

    /** @return array{uuid: string, number: string|null, status: string, long_id: string|null}|null */
    public function document(string $uuid): ?array
    {
        foreach ($this->documents as $document) {
            if ($document['uuid'] === $uuid) {
                return $document;
            }
        }

        return null;
    }
}
