<?php

namespace App\Cdp;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;

/**
 * The Tenant's loyalty programme as the CDP last gave it (B11): its labels, tiers and earn rate, the same for every
 * device of the Tenant, so cached per Tenant with its ETag. Fresh for 5 minutes, then checked with `If-None-Match`
 * (a 304 makes it fresh again). While the CDP cannot be reached the last copy is served, for up to 7 days. A 403
 * (the Tenant lost the CDP) forgets it.
 */
final class LoyaltyProgrammeCache
{
    public const FRESH_SECONDS = 300;

    public const STALE_SECONDS = 7 * 24 * 3600;

    public function __construct(private readonly CdpClient $cdp, private readonly Repository $cache) {}

    /**
     * @return array{body: array<string, mixed>, etag: string|null}
     *
     * @throws CdpUnavailable when the CDP cannot be reached and there is no copy
     * @throws CdpRefused
     */
    public function get(int $tenantId): array
    {
        $key = "cdp:programme:{$tenantId}";
        /** @var array{body: array<string, mixed>, etag: string|null, fetched_at: int}|null $cached */
        $cached = $this->cache->get($key);

        if ($cached !== null && $cached['fetched_at'] > now()->getTimestamp() - self::FRESH_SECONDS) {
            return ['body' => $cached['body'], 'etag' => $cached['etag']];
        }

        try {
            $answer = $this->cdp->programme($tenantId, $cached['etag'] ?? null);
        } catch (CdpUnavailable $exception) {
            if ($cached === null) {
                throw $exception;
            }
            Log::warning('Serving a stale loyalty programme: the CDP is unavailable', ['tenant_id' => $tenantId]);

            return ['body' => $cached['body'], 'etag' => $cached['etag']];
        } catch (CdpRefused $exception) {
            if ($exception->status === 403) {
                $this->cache->forget($key);
            }

            throw $exception;
        }

        $copy = $answer->status === 304 && $cached !== null
            ? [...$cached, 'fetched_at' => now()->getTimestamp()]
            : ['body' => $answer->body ?? [], 'etag' => $answer->etag, 'fetched_at' => now()->getTimestamp()];
        $this->cache->put($key, $copy, self::FRESH_SECONDS + self::STALE_SECONDS);

        return ['body' => $copy['body'], 'etag' => $copy['etag']];
    }
}
