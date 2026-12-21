<?php

namespace App\Einvoice;

/**
 * MyInvois's answer to a submission (B14a) [LHDN: check]: its UID, the documents it took (their LHDN UUIDs, by our
 * number) and those it refused at once (LHDN's error, by our number).
 */
final readonly class SubmissionAnswer
{
    /**
     * @param  array<string, string>  $accepted  LHDN UUID by number
     * @param  array<string, array{code: string, errors: list<array{code: string|null, target: string|null}>}>  $rejected  by number
     */
    public function __construct(
        public string $submissionUid,
        public array $accepted,
        public array $rejected,
    ) {}
}
