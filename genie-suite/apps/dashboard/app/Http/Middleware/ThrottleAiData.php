<?php

namespace App\Http\Middleware;

use App\Services\AiData\Cards\AiCards;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The AI data API's rate limit (ADR-042): per Tenant, not per grant (a
 * Question's grant is new each time), counting cards, not requests: a
 * batch costs each card it asks for, every other request one. It runs after
 * the grant's guard, which names the Tenant. With no limit set, it lets
 * every request through.
 */
final class ThrottleAiData
{
    private const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $limit = config('ai_engine.data_api.per_minute');

        if ($limit === null) {
            return $next($request);
        }

        $key = 'ai-data:tenant:'.AuthorizeAiDataGrant::grant($request)->tenant_id;
        $cost = $this->cost($request);

        if (RateLimiter::attempts($key) + $cost > (int) $limit) {
            return response()->json(
                ['message' => 'Too many cards this minute for this Tenant.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))],
            );
        }

        RateLimiter::increment($key, self::DECAY_SECONDS, $cost);

        return $next($request);
    }

    /** The cards a batch asks for, at most a batch's worth; one for any other request. */
    private function cost(Request $request): int
    {
        $cards = $request->routeIs('ai.cards.batch') ? $request->input('cards') : null;

        return is_array($cards) ? max(1, min(count($cards), AiCards::MAX_BATCH)) : 1;
    }
}
