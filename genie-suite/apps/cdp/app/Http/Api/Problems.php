<?php

namespace App\Http\Api;

use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Every error under /api is `application/problem+json` (RFC 9457) with the contract's `code` (§6) and the request
 * ID, so Genie POS can act on it and support can find it in the logs. An unexpected error says nothing about its
 * cause: the log has that, under the same request ID.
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
            $exception instanceof ValidationException => new ApiProblem(400, 'invalid_request', 'The request is not valid.', ['errors' => $exception->errors()]),
            $exception instanceof InvalidServiceToken => new ApiProblem(401, 'unauthenticated', $exception->getMessage(), headers: ['WWW-Authenticate' => 'Bearer']),
            $exception instanceof IssuerUnavailable, $exception instanceof TenantDirectoryUnavailable => new ApiProblem(503, 'service_unavailable', 'Keycloak cannot be reached to check this request. Try again later.'),
            $exception instanceof HttpExceptionInterface => self::fromHttp($exception),
            default => new ApiProblem(500, 'internal_error', 'Something went wrong in the CDP.'),
        });
    }

    private static function fromHttp(HttpExceptionInterface $exception): ApiProblem
    {
        $status = $exception->getStatusCode();
        /** @var array<string, string> $headers */
        $headers = $exception->getHeaders();

        return match (true) {
            $status === 404 => new ApiProblem(404, 'not_found', 'There is no such endpoint.'),
            $status === 429 => new ApiProblem(429, 'rate_limited', 'Too many requests for this Tenant. Retry after the Retry-After seconds.', headers: $headers),
            $status < 500 => new ApiProblem($status, 'invalid_request', $exception->getMessage() !== '' ? $exception->getMessage() : (Response::$statusTexts[$status] ?? 'Invalid request.'), headers: $headers),
            $status === 503 => new ApiProblem(503, 'service_unavailable', 'The CDP is unavailable. Try again later.', headers: $headers),
            default => new ApiProblem(500, 'internal_error', 'Something went wrong in the CDP.'),
        };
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
