<?php

namespace App\Services\AiEngine;

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Support\Facades\Auth;

class AiEngineBearer
{
    /**
     * Mint a short-lived HS256 JWT for ai-engine. Carries tenant_id and user_id — not a
     * browser login token.
     */
    public function mint(DashboardFilters $filters, ?int $userId = null): string
    {
        $tenantId = $filters->tenantId();

        if ($tenantId === null) {
            throw new \InvalidArgumentException('Tenant id is required to mint a AI Engine bearer.');
        }

        $secret = config('ai_engine.tenant_bearer.signing_secret');

        if (! is_string($secret) || $secret === '') {
            throw new \InvalidArgumentException('AI Engine signing secret is not configured.');
        }

        $now = now()->timestamp;
        $ttl = (int) config('ai_engine.tenant_bearer.ttl_seconds', 300);

        $payload = [
            'tenant_id' => $tenantId,
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        $resolvedUserId = $userId ?? Auth::id();

        if ($resolvedUserId !== null) {
            $payload['user_id'] = (int) $resolvedUserId;
            $payload['sub'] = (int) $resolvedUserId;
        }

        return $this->encode($payload, $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload, string $secret): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', "{$header}.{$body}", $secret, true));

        return "{$header}.{$body}.{$signature}";
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
