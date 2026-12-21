<?php

namespace App\Http\Api;

use App\Domain\RuleViolation;
use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Every error under /api is `application/problem+json` (RFC 9457) with a stable `code` and the request ID, so a
 * client can act on it and support can find it in the logs. An unexpected error says nothing about its cause outside
 * debug: the log has it, under the same request ID.
 */
final class Problems
{
    public static function handles(Request $request): bool
    {
        return $request->is('api', 'api/*');
    }

    public static function render(Throwable $exception): JsonResponse
    {
        return self::response(match (true) {
            $exception instanceof ApiProblem => $exception,
            $exception instanceof ValidationException => new ApiProblem(422, 'validation_failed', 'The request is not valid: `errors` says how.', ['errors' => $exception->errors()]),
            // A broken domain rule, with the rule's own stable code (resources/contracts/rules/README.md).
            $exception instanceof RuleViolation => new ApiProblem(422, $exception->errorCode(), $exception->getMessage()),
            // Two requests creating the same thing at once: validation passed for both, the database took one.
            $exception instanceof UniqueConstraintViolationException => new ApiProblem(409, 'conflict', 'Another request changed this at the same time. Read it again and retry.'),
            $exception instanceof InvalidServiceToken => new ApiProblem(401, 'invalid_token', $exception->getMessage(), headers: ['WWW-Authenticate' => 'Bearer']),
            // Keycloak can't check the token or the Tenant now, and the POS has no recent answer: the caller retries.
            $exception instanceof IssuerUnavailable, $exception instanceof TenantDirectoryUnavailable => new ApiProblem(503, 'service_unavailable', 'Keycloak cannot be reached to check this request. Try again later.'),
            $exception instanceof HttpExceptionInterface => self::fromHttp($exception),
            default => self::serverError($exception),
        });
    }

    private static function fromHttp(HttpExceptionInterface $exception): ApiProblem
    {
        $status = $exception->getStatusCode();
        /** @var array<string, string> $headers */
        $headers = $exception->getHeaders();

        return match (true) {
            $status === 404 => new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.'),
            $status === 405 => new ApiProblem(405, 'method_not_allowed', 'The endpoint does not take this method: the Allow header lists those it does.', headers: $headers),
            $status === 429 => new ApiProblem(429, 'too_many_requests', 'Too many requests. Retry after the Retry-After seconds.', headers: $headers),
            $status === 503 => new ApiProblem(503, 'service_unavailable', 'The POS is unavailable. Try again later.', headers: $headers),
            // Any other client error is named after its status, e.g. `content_too_large`, so the code stays stable.
            $status < 500 => new ApiProblem($status, Str::slug(Response::$statusTexts[$status] ?? 'Bad Request', '_'), $exception->getMessage() !== '' ? $exception->getMessage() : (Response::$statusTexts[$status] ?? 'Bad request.'), headers: $headers),
            default => self::serverError($exception),
        };
    }

    private static function serverError(Throwable $exception): ApiProblem
    {
        return new ApiProblem(500, 'server_error', config('app.debug') ? $exception->getMessage() : 'Something went wrong in the POS.');
    }

    private static function response(ApiProblem $problem): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$problem->status] ?? 'Error',
            'status' => $problem->status,
            'detail' => $problem->getMessage(),
            'code' => $problem->errorCode,
            'request_id' => Context::get('request_id'),
            ...$problem->extensions,
        ], $problem->status, ['Content-Type' => 'application/problem+json', ...$problem->headers], JSON_UNESCAPED_SLASHES);
    }
}
