<?php

namespace App\Http\Middleware;

use App\Models\AiDataGrant;
use App\Services\AiData\AiDataGrants;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request into /api/ai/v1 only with a live data grant as its bearer
 * (ADR-042), and hands the grant on: the route reads its Tenant from the
 * grant, never from the request.
 */
final class AuthorizeAiDataGrant
{
    public function __construct(private readonly AiDataGrants $grants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $grant = $token === null || $token === '' ? null : $this->grants->find($token);

        if ($grant === null) {
            // One answer for a missing, unknown, expired or revoked grant.
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $request->attributes->set(AiDataGrant::class, $grant);

        return $next($request);
    }

    /** The grant this request was let in with. */
    public static function grant(Request $request): AiDataGrant
    {
        return $request->attributes->get(AiDataGrant::class);
    }
}
