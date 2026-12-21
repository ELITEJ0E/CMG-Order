<?php

namespace App\Cdp;

use RuntimeException;

/**
 * The CDP answered the call with an error of its own (a 4xx but 401 and 429): its status, its problem `code` and, for
 * a field's error, its `errors`. Its `detail` is kept, never the request.
 */
final class CdpRefused extends RuntimeException
{
    /** @param  array<string, mixed>  $errors */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $detail, public readonly array $errors = [])
    {
        parent::__construct($detail);
    }
}
