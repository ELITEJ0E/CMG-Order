<?php

namespace App\Einvoice;

use RuntimeException;

/**
 * MyInvois answered with an error of its own (a 4xx but 429, and 401 only after a fresh token failed too): its status
 * and LHDN's error code; the targets of its details, never a value or a document.
 */
final class MyInvoisRefused extends RuntimeException
{
    /** LHDN's code for an identical document submitted again within minutes [LHDN: check the code and the window]. */
    public const DUPLICATE = ['DuplicateSubmission', 'DS302'];

    /** @param  list<array{code: string|null, target: string|null}>  $errors */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /** Credentials missing or not authorised for the supplier (Genie not its intermediary): parked until fixed. */
    public function isAuthorisation(): bool
    {
        return in_array($this->status, [401, 403], true);
    }

    public function isDuplicate(): bool
    {
        return in_array($this->errorCode, self::DUPLICATE, true);
    }
}
