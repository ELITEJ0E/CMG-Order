<?php

namespace App\Http\Api\Docs;

use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Validation\ValidationException;

/**
 * Documents a failed validation as the Genie POS API answers it: `400 invalid_request` with `errors` (Problems),
 * not Laravel's 422.
 */
final class ValidationProblem extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $type->isInstanceOf(ValidationException::class);
    }

    public function toResponse(Type $type): Response
    {
        return ProblemResponse::make($this->components, 400, [
            'invalid_request' => 'The request is malformed: a header is missing or wrong, or the body or query fails validation (`errors` says how).',
        ]);
    }
}
