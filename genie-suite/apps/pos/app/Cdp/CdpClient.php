<?php

namespace App\Cdp;

use Closure;
use Genie\Auth\Tokens\ClientCredentialsToken;
use Genie\Auth\Tokens\TokenUnavailable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * The CDP's POS API (B11; apps/cdp/resources/contracts/genie-pos-cdp/openapi.json), called as the Keycloak client
 * `genie-pos`: one method per route the POS uses. Each call sends the service token, the Tenant (`Genie-Tenant-Id`)
 * and a request ID the CDP adopts (`Genie-Request-Id`).
 *
 * - A 401 forgets the token and tries once more with a fresh one; a till's call waits out one 429's `Retry-After`
 *   (at most its timeout) and tries once more.
 * - What leaves no usable answer (unreachable, a timeout, a 5xx, a 429, a 401 again) is CdpUnavailable; the CDP's
 *   own errors (4xx) are CdpRefused.
 * - The log has the route, the CDP's status and code, and the request ID: never a phone, a name, an email or a body.
 */
final class CdpClient
{
    public function __construct(private readonly Factory $http, private readonly Repository $cache) {}

    /**
     * The member with the mobile number, as the CDP's MemberResource; seen at the outlet.
     *
     * @return array<string, mixed>
     *
     * @throws CdpUnavailable
     * @throws CdpRefused 404 `member_not_found`, 422 `invalid_phone`, 403 `cdp_not_entitled`, ...
     */
    public function lookup(int $tenantId, string $phone, string $outletId): array
    {
        $response = $this->call('members/lookup', $tenantId, $this->timeout(), true, null, fn (PendingRequest $request) => $request->get('members/lookup', ['phone' => $phone, 'outlet_id' => $outletId]));

        return $this->body($response, 'members/lookup');
    }

    /**
     * Signs a member up, or finds the one with the number (the CDP's 201 or 200, with its MemberResource), under the
     * CDP's own idempotency.
     *
     * @param  array<string, mixed>  $body  the CDP's SignUpMemberRequest
     *
     * @throws CdpUnavailable
     * @throws CdpRefused
     */
    public function signUp(int $tenantId, array $body, string $idempotencyKey): CdpAnswer
    {
        $response = $this->call('members', $tenantId, $this->timeout(), true, null, fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('members', $body));

        return new CdpAnswer($response->status(), $this->body($response, 'members'));
    }

    /**
     * The Tenant's loyalty programme (labels, tiers, earn rate), or a 304 (null body) when `$etag` is still current.
     *
     * @throws CdpUnavailable
     * @throws CdpRefused
     */
    public function programme(int $tenantId, ?string $etag): CdpAnswer
    {
        $response = $this->call('loyalty/programme', $tenantId, $this->timeout(), true, null, fn (PendingRequest $request) => $request
            ->withHeaders($etag === null ? [] : ['If-None-Match' => $etag])
            ->get('loyalty/programme'));

        if ($response->status() === 304) {
            return new CdpAnswer(304, null, $etag);
        }

        return new CdpAnswer($response->status(), $this->body($response, 'loyalty/programme'), $response->header('ETag') ?: null);
    }

    /**
     * Sends a batch of events (at most 100): the CDP's 202 results, one per event by `index`.
     *
     * @param  list<array<string, mixed>>  $events  envelopes
     * @return list<array{index: int, event_id: string, status: string, code?: string, errors?: array<string, mixed>}>
     *
     * @throws CdpUnavailable with the 429's `Retry-After`, if any
     * @throws CdpRefused
     */
    public function sendEvents(int $tenantId, array $events, string $idempotencyKey, string $requestId): array
    {
        $response = $this->call('events', $tenantId, (int) config('cdp.events_timeout'), false, $requestId, fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('events', ['events' => $events]));

        $results = $this->body($response, 'events')['results'] ?? null;
        if ($response->status() !== 202 || ! is_array($results)) {
            Log::error('The CDP answered POST events otherwise than its contract', ['cdp_status' => $response->status()]);

            throw new CdpUnavailable("The CDP answered POST events with {$response->status()} and no results.", $response->status());
        }

        return array_values($results);
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws CdpUnavailable
     * @throws CdpRefused
     */
    private function call(string $route, int $tenantId, int $timeout, bool $waitOutRateLimit, ?string $requestId, Closure $send): Response
    {
        $url = config('cdp.url');
        if (! is_string($url) || $url === '') {
            Log::error('The CDP is not configured (cdp.url)', ['cdp_route' => $route]);

            throw new CdpUnavailable('The CDP is not configured.');
        }

        $requestId ??= Context::get('request_id') ?? (string) Str::uuid7();
        $refreshed = false;
        $waited = false;

        while (true) {
            try {
                $response = $send($this->http->baseUrl(rtrim($url, '/'))->acceptJson()->timeout($timeout)->withToken($this->token($timeout)->get())->withHeaders([
                    'Genie-Tenant-Id' => (string) $tenantId,
                    'Genie-Request-Id' => $requestId,
                ]));
            } catch (ConnectionException $exception) {
                Log::warning('The CDP is unreachable', ['cdp_route' => $route, 'reason' => $exception->getMessage()]);

                throw new CdpUnavailable('The CDP is unreachable.', previous: $exception);
            } catch (TokenUnavailable $exception) {
                Log::error('No token for the CDP', ['cdp_route' => $route, 'reason' => $exception->getMessage()]);

                throw new CdpUnavailable('Keycloak gave no token for the CDP.', previous: $exception);
            }

            $status = $response->status();

            if ($status === 401 && ! $refreshed) {
                $this->token($timeout)->forget();
                $refreshed = true;

                continue;
            }

            $retryAfter = self::retryAfter($response);
            if ($status === 429 && $waitOutRateLimit && ! $waited && $retryAfter !== null && $retryAfter <= $timeout) {
                Sleep::for($retryAfter)->seconds();
                $waited = true;

                continue;
            }

            if ($status === 401) {
                Log::error('The CDP refuses the POS\'s token', ['cdp_route' => $route, 'cdp_status' => 401]);

                throw new CdpUnavailable('The CDP refuses the POS\'s token.', 401);
            }

            if ($status === 429 || $response->serverError()) {
                Log::warning('The CDP did not answer the call', ['cdp_route' => $route, 'cdp_status' => $status, 'cdp_code' => $response->json('code')]);

                throw new CdpUnavailable("The CDP answered {$status}.", $status, $retryAfter);
            }

            if ($response->clientError()) {
                $code = $response->json('code');

                throw new CdpRefused(
                    $status,
                    is_string($code) ? $code : 'unknown',
                    is_string($response->json('detail')) ? $response->json('detail') : "The CDP answered {$status}.",
                    is_array($response->json('errors')) ? $response->json('errors') : [],
                );
            }

            return $response;
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws CdpUnavailable
     */
    private function body(Response $response, string $route): array
    {
        $body = $response->json();
        if (! is_array($body)) {
            Log::error('The CDP answered with no JSON object', ['cdp_route' => $route, 'cdp_status' => $response->status()]);

            throw new CdpUnavailable("The CDP answered {$response->status()} with no JSON object.", $response->status());
        }

        return $body;
    }

    private function token(int $timeout): ClientCredentialsToken
    {
        return new ClientCredentialsToken(
            $this->http,
            $this->cache,
            (string) config('cdp.token_url'),
            (string) config('cdp.client_id'),
            (string) config('cdp.client_secret'),
            'pos:cdp-token',
            $timeout,
        );
    }

    private function timeout(): int
    {
        return (int) config('cdp.timeout');
    }

    /** A 429's `Retry-After`, in seconds (the CDP sends seconds). */
    private static function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return is_numeric($value) ? max(0, (int) $value) : null;
    }
}
