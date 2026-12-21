<?php

namespace App\Http\Api;

use Attribute;

/**
 * Documents an error an endpoint answers with, beyond the ones every endpoint can give (DocumentProblems adds those).
 * The OpenAPI document lists it under the status, with its `code`.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class RespondsWithProblem
{
    public function __construct(public int $status, public string $code, public string $when) {}
}
