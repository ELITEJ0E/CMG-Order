<?php

namespace App\Http\Api;

use App\Models\IdempotencyKey;
use App\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Every `POST` to the POS's APIs carries an `Idempotency-Key` (plan C7, as the CDP's POS API), so the caller can
 * retry it safely:
 *
 * - the first request with a key runs, and its response is kept for 72 hours (a 5xx is not, so it can be retried);
 * - the same key with the same request returns that response again, with `Idempotent-Replayed: true`;
 * - the same key with another request is `409 idempotency_conflict`;
 * - the same key while the first request is still running is `409 request_in_progress`. A request that never
 *   finished (its process died) is taken over after a minute: the endpoints are safe to run again.
 *
 * Keys are per Tenant, so it runs once the Tenant is set (SetServiceTenant, AuthenticateDevice). The POS's copy of the
 * CDP's middleware (apps/cdp/app/Customer/Api): each app keeps its own, beside its own Tenant and problem documents.
 */
final class RequireIdempotencyKey
{
    public const HEADER = 'Idempotency-Key';

    public const REPLAYED_HEADER = 'Idempotent-Replayed';

    /** After this long, a request with no response is taken to have died. */
    private const ABANDONED_AFTER_SECONDS = 60;

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * The request's Idempotency-Key.
     *
     * @throws ApiProblem 400 `invalid_request` when it is missing or malformed
     */
    public static function keyFrom(Request $request): string
    {
        $key = $request->headers->get(self::HEADER);

        if (! is_string($key) || preg_match('/^[\x21-\x7E]{1,255}$/', $key) !== 1) {
            throw new ApiProblem(400, 'invalid_request', 'Send an Idempotency-Key header of 1 to 255 visible ASCII characters.');
        }

        return $key;
    }

    /**
     * @throws ApiProblem
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        $key = self::keyFrom($request);
        $hash = hash('sha256', $request->method()."\n".$request->path()."\n".$request->getContent());
        $row = $this->claim($key, $hash);

        if ($row instanceof Response) {
            return $row;
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $row->delete();

            throw $exception;
        }

        if ($response->getStatusCode() >= 500) {
            $row->delete();

            return $response;
        }

        $row->forceFill([
            'response_status' => $response->getStatusCode(),
            'response_content_type' => $response->headers->get('Content-Type'),
            'response_body' => (string) $response->getContent(),
            'completed_at' => now(),
        ])->save();

        return $response;
    }

    /**
     * The key's row, now held by this request, or the response the key already has.
     *
     * @throws ApiProblem when the key was used for another request, or its request is still running
     */
    private function claim(string $key, string $hash): IdempotencyKey|Response
    {
        $inserted = IdempotencyKey::query()->insertOrIgnore([
            'tenant_id' => $this->tenant->id(),
            'key' => $key,
            'request_hash' => $hash,
            'created_at' => now(),
        ]);
        $row = IdempotencyKey::query()->where('key', $key)->firstOrFail();

        if ($inserted === 1) {
            return $row;
        }

        if (! hash_equals($row->request_hash, $hash)) {
            throw new ApiProblem(409, 'idempotency_conflict', 'This Idempotency-Key was already used for a different request.');
        }

        if ($row->response_status !== null) {
            return new HttpResponse((string) $row->response_body, $row->response_status, array_filter([
                'Content-Type' => $row->response_content_type,
                self::REPLAYED_HEADER => 'true',
            ]));
        }

        // Take over a request that never finished, unless another retry just did.
        $taken = IdempotencyKey::query()
            ->whereKey($row->id)
            ->whereNull('response_status')
            ->where('created_at', $row->created_at)
            ->where('created_at', '<', now()->subSeconds(self::ABANDONED_AFTER_SECONDS))
            ->update(['created_at' => now()]);

        if ($taken === 1) {
            return $row->refresh();
        }

        throw new ApiProblem(409, 'request_in_progress', 'A request with this Idempotency-Key is still running. Retry shortly.');
    }
}
