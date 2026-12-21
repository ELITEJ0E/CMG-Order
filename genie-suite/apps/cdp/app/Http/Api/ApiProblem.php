<?php

namespace App\Http\Api;

use RuntimeException;

/**
 * An answer the Genie POS API gives as an error, with the contract's stable `code` (§6). Rendered by Problems as
 * `application/problem+json`.
 */
final class ApiProblem extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extensions  more members of the problem document, e.g. `errors`
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $detail,
        public readonly array $extensions = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail);
    }
}
