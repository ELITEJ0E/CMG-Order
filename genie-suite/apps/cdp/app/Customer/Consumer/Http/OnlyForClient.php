<?php

namespace App\Customer\Consumer\Http;

use App\Http\Api\ApiProblem;
use Closure;
use Genie\Auth\Tokens\ServiceToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a consumer API endpoint to one of the clients the API takes (slice 7, D5): Vouchers to the mobile app's
 * backend, and completed orders to the Mini Program Backend's, which reports them as their producer. The other client
 * gets `403` with the code given: `OnlyForClient::class.':genie-mobile-app,vouchers_app_only'`.
 */
final class OnlyForClient
{
    /**
     * @throws ApiProblem
     */
    public function handle(Request $request, Closure $next, string $client, string $code): Response
    {
        if (ServiceToken::current($request)?->clientId !== $client) {
            throw new ApiProblem(403, $code, "Only {$client} calls this endpoint.");
        }

        return $next($request);
    }
}
