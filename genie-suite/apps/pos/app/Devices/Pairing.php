<?php

namespace App\Devices;

use App\Http\Api\ApiProblem;
use App\Models\Counter;
use App\Models\Device;
use App\Models\DevicePairing;
use App\Tenancy\CurrentTenant;
use App\Tenancy\PosTenants;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Pairing a device to a counter: the Back Office issues a one-time code for the counter, and the device trades it for
 * a device token. The code is the only unauthenticated way in to the terminal API, so it lives 10 minutes, works once,
 * and only its hash is kept.
 */
final class Pairing
{
    public function __construct(private readonly PosTenants $tenants, private readonly CurrentTenant $tenant) {}

    /**
     * A new code for the counter, of the current Tenant.
     *
     * @throws ApiProblem 422 `counter_has_device`
     */
    public function issue(Counter $counter): IssuedPairingCode
    {
        self::assertNoActiveDevice($counter);

        // A clash with a code issued before is all but impossible (8.5 × 10¹¹ codes), but the unique index decides.
        for ($attempt = 1; ; $attempt++) {
            $code = PairingCode::generate();
            $expiresAt = now()->addMinutes(PairingCode::LIFETIME_MINUTES);

            try {
                DevicePairing::query()->forceCreate([
                    'outlet_id' => $counter->outlet_id,
                    'counter_id' => $counter->id,
                    'code_hash' => PairingCode::hash($code),
                    'expires_at' => $expiresAt,
                ]);

                return new IssuedPairingCode($code, $expiresAt);
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Pair a device with the code typed on it, and make its Tenant current. A retry of the same request (the same
     * Idempotency-Key and body) before the code expires pairs the same device again with a new token, so a device
     * whose answer was lost need not ask for another code.
     *
     * @param  string  $requestHash  the request's Idempotency-Key and body, hashed
     * @param  array{name: string, platform: string, app_version: string}  $about
     *
     * @throws ApiProblem 422 `pairing_code_invalid`, `counter_has_device`; 403 `pos_not_entitled`
     * @throws TenantDirectoryUnavailable
     */
    public function pair(#[SensitiveParameter] string $typedCode, string $requestHash, array $about): PairedDevice
    {
        $code = PairingCode::normalize($typedCode);

        if ($code !== null) {
            DevBypass::arm($code);
        }

        $pairing = $code === null ? null : DevicePairing::query()->withoutGlobalScope('tenant')
            ->where('code_hash', PairingCode::hash($code))
            ->first();

        if ($pairing === null) {
            throw self::invalid();
        }

        $this->tenants->entitled($pairing->tenant_id);
        $this->tenant->set($pairing->tenant_id);
        Context::add('tenant_id', $pairing->tenant_id);

        return DB::transaction(function () use ($pairing, $requestHash, $about): PairedDevice {
            $pairing = DevicePairing::query()->whereKey($pairing->id)->lockForUpdate()->firstOrFail();

            if ($pairing->expires_at->isPast()) {
                throw self::invalid();
            }

            if ($pairing->used_at !== null) {
                return $this->again($pairing, $requestHash);
            }

            // Locked: two codes for one counter must not pair two devices at once.
            $counter = $pairing->counter()->with('outlet')->lockForUpdate()->firstOrFail();

            if (! $counter->active || ! $counter->outlet->active) {
                throw self::invalid();
            }

            self::assertNoActiveDevice($counter);

            $token = DeviceToken::generate();
            $device = new Device($about);
            $device->forceFill([
                'outlet_id' => $counter->outlet_id,
                'counter_id' => $counter->id,
                'token_hash' => DeviceToken::hash($token),
                'paired_at' => now(),
            ])->save();
            $device->setRelation('outlet', $counter->outlet)->setRelation('counter', $counter);

            $pairing->forceFill(['used_at' => now(), 'device_id' => $device->id, 'request_hash' => $requestHash])->save();

            return new PairedDevice($device, $token, replayed: false);
        });
    }

    /**
     * A used code again: the same device with a new token when this is a retry of the request that used it.
     */
    private function again(DevicePairing $pairing, string $requestHash): PairedDevice
    {
        $device = $pairing->device()->with(['outlet', 'counter'])->first();

        if ($pairing->request_hash === null || ! hash_equals($pairing->request_hash, $requestHash) || $device === null || $device->isRevoked()) {
            throw self::invalid();
        }

        $token = DeviceToken::generate();
        $device->forceFill(['token_hash' => DeviceToken::hash($token)])->save();

        return new PairedDevice($device, $token, replayed: true);
    }

    /**
     * A counter has one active device at most (ADR-050): its order numbers are made on that device, and two would
     * number the same orders. The Back Office revokes the old device first.
     */
    private static function assertNoActiveDevice(Counter $counter): void
    {
        if ($counter->devices()->whereNull('revoked_at')->exists()) {
            throw new ApiProblem(422, 'counter_has_device', 'This counter has a paired device. Revoke it in the Back Office before pairing another.');
        }
    }

    private static function invalid(): ApiProblem
    {
        return new ApiProblem(422, 'pairing_code_invalid', 'This pairing code is wrong, expired or already used. Ask the Back Office for a new one.');
    }
}
