<?php

namespace App\Http\Api;

use RuntimeException;

/**
 * An answer the POS APIs give as an error, with a stable `code` a client can act on. Rendered by Problems as
 * `application/problem+json`. Throw it for a domain error: the endpoint's docs list it with RespondsWithProblem.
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
