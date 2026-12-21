<?php

namespace App\Services\AiEngine;

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class DataScopeToken
{
    /**
     * @return array{tenant_id: int, filters: array<string, mixed>, exp: int}
     */
    public function create(DashboardFilters $filters): array
    {
        $tenantId = $filters->tenantId();

        if ($tenantId === null) {
            throw new \InvalidArgumentException('Tenant id is required to create a data scope token.');
        }

        $payload = [
            'tenant_id' => $tenantId,
            'filters' => $filters->toArray(),
            'exp' => now()->addSeconds((int) config('ai_engine.tenant_bearer.ttl_seconds', 300))->timestamp,
        ];

        return [
            'token' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'expires_at' => $payload['exp'],
        ];
    }

    /**
     * @return array{tenant_id: int, filters: array<string, mixed>, exp: int}
     */
    public function validate(string $token): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new \InvalidArgumentException('Invalid data scope token.');
        }

        if (! is_array($payload) || ! isset($payload['tenant_id'], $payload['filters'], $payload['exp'])) {
            throw new \InvalidArgumentException('Invalid data scope token payload.');
        }

        if (! is_int($payload['exp']) || $payload['exp'] < now()->timestamp) {
            throw new \InvalidArgumentException('Data scope token has expired.');
        }

        return [
            'tenant_id' => (int) $payload['tenant_id'],
            'filters' => is_array($payload['filters']) ? $payload['filters'] : [],
            'exp' => $payload['exp'],
        ];
    }
}
