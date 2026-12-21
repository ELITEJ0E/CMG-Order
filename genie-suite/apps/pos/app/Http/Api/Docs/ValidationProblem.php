<?php

namespace App\Http\Api\Docs;

use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Validation\ValidationException;

/**
 * Documents a failed validation as the POS APIs answer it: `422 validation_failed` with `errors` (Problems), not
 * Laravel's own body.
 */
final class ValidationProblem extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $type->isInstanceOf(ValidationException::class);
    }

    public function toResponse(Type $type): Response
    {
        return ProblemResponse::make($this->components, 422, [
            'validation_failed' => 'The body or query fails validation: `errors` says how, by field.',
        ]);
    }
}
