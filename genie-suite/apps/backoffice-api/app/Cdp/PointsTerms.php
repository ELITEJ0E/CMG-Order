<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\Business;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Whether, and how, a business's customers may spend points as money off on a
 * mini program order: the `points_to_cash` of the Tenant's loyalty programme on
 * the CDP (`GET /loyalty/programme`, consumer contract v0.23). The CDP answers
 * null there when the programme is off, points-to-cash is off, or points are not
 * spent on mini program orders.
 *
 * The answer is kept per Tenant for TTL seconds (a "none" too); a failure (no
 * answer, not 200, malformed, a CDP without the read) is "none", kept FAILURE_TTL
 * seconds and logged, so a CDP that hangs costs one slow request a minute. The
 * CDP gets TIMEOUT seconds: checkout waits on it.
 */
final class PointsTerms
{
    /** Seconds the CDP gets to answer. */
    public const TIMEOUT = 2;

    /** Seconds an answer is kept per Tenant. */
    public const TTL = 300;

    /** Seconds a failure is kept per Tenant. */
    public const FAILURE_TTL = 60;

    public function __construct(private readonly CdpClient $cdp)
    {
    }

    /** The business's terms now, or null: not on the CDP (no call at all), off, or the CDP failing. */
    public function for(Business $business): ?PointsToCashTerms
    {
        $tenant = $this->cdp->tenantFor($business);
        if ($tenant === null) {
            return null;
        }

        $key = "cdp:points-terms:{$tenant}";
        $kept = Cache::get($key);
        // Wrapped, so a "none" is kept too.
        if (! is_array($kept) || ! array_key_exists('terms', $kept)) {
            $kept = $this->fetch($tenant);
            Cache::put($key, ['terms' => $kept['terms']], $kept['ttl']);
        }

        return PointsToCashTerms::fromArray($kept['terms']);
    }

    /** @return array{terms: array<string, int>|null, ttl: int} */
    private function fetch(string $tenant): array
    {
        $response = $this->cdp->get($tenant, 'loyalty/programme', self::TIMEOUT);
        $body = $response?->status() === 200 ? $response->json() : null;

        if (is_array($body) && array_key_exists('points_to_cash', $body)) {
            if ($body['points_to_cash'] === null) {
                return ['terms' => null, 'ttl' => self::TTL];
            }
            if (($terms = PointsToCashTerms::fromArray($body['points_to_cash'])) !== null) {
                return ['terms' => $terms->toArray(), 'ttl' => self::TTL];
            }
        }

        $this->unavailable($tenant, $response);

        return ['terms' => null, 'ttl' => self::FAILURE_TTL];
    }

    private function unavailable(string $tenant, ?Response $response): void
    {
        logger()->warning('CDP points terms unavailable', [
            'tenant' => $tenant,
            'status' => $response?->status(),
            'problem' => $response?->json('code'),
        ]);
    }
}
