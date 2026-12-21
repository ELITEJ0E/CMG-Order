<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Devices\DeviceToken;
use App\Http\Api\ApiProblem;
use App\Models\Device;
use App\Tenancy\CurrentTenant;
use App\Tenancy\PosTenants;
use Closure;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a device in to the terminal API with its bearer device token: the device, its outlet and counter, and its
 * Tenant (which must still have the POS) become the request's. A revoked device is refused at once, as the token is
 * checked against the database on every request.
 */
final class AuthenticateDevice
{
    /** How often, at most, a device's last_seen_at is written. */
    public const SEEN_EVERY_SECONDS = 60;

    public function __construct(
        private readonly PosTenants $tenants,
        private readonly CurrentTenant $tenant,
        private readonly CurrentDevice $current,
    ) {}

    /**
     * @throws ApiProblem 401 `invalid_device_token`, 403 `pos_not_entitled`
     * @throws TenantDirectoryUnavailable
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $device = $token === null || $token === '' ? null : Device::query()->withoutGlobalScope('tenant')
            ->where('token_hash', DeviceToken::hash($token))
            ->whereNull('revoked_at')
            ->first();

        if ($device === null) {
            throw new ApiProblem(401, 'invalid_device_token', 'This device is not paired, or it was revoked: pair it again.', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        $this->tenants->entitled($device->tenant_id);
        $this->tenant->set($device->tenant_id);
        Context::add(['tenant_id' => $device->tenant_id, 'device_id' => $device->id]);

        $device->load(['outlet', 'counter']);
        $this->current->set($device);
        $this->touch($device);
        $this->recordVersion($request, $device);

        return $next($request);
    }

    /**
     * Keep the build the device last called with (`Genie-App-Version`), at once: it is rarely different.
     */
    private function recordVersion(Request $request, Device $device): void
    {
        $header = $request->header(RequireMinimumVersion::HEADER);

        if (! is_string($header) || $header === '' || strlen($header) > 50 || $header === $device->app_version) {
            return;
        }

        $device->forceFill(['app_version' => $header])->save();
    }

    /**
     * Record that the device was seen, at most once a minute, so a busy device writes no row per request.
     */
    private function touch(Device $device): void
    {
        if ($device->last_seen_at !== null && $device->last_seen_at->gt(now()->subSeconds(self::SEEN_EVERY_SECONDS))) {
            return;
        }

        $device->forceFill(['last_seen_at' => now()])->save();
    }
}
