<?php

namespace App\Devices;

use App\Console\PosDemo;
use App\Models\Counter;
use App\Models\DevicePairing;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * What development has in place of the Back Office's "make a pairing code", in the `local` environment and nowhere
 * else (`testing` included, so no test meets it by accident): a pairing code that always works.
 *
 * It pairs a device to the demo counter (PosDemo: Hungry House's Counter 1 at Mid Valley Megamall). Typed on a device,
 * it makes the one-time code the real flow needs just before Pairing::pair() looks for it, and ends the counter's
 * earlier device, so a wiped emulator or a reinstalled app pairs again without a revoke. From there it is the real
 * flow: the Tenant's entitlement, the device token, the replay of a retried request. Staff keep their own PINs.
 */
final class DevBypass
{
    public const string CODE = 'QWERASDF';

    public static function enabled(): bool
    {
        return app()->environment('local');
    }

    /**
     * Make the code good for one pairing at the demo counter, if the code typed is the bypass and the demo is there.
     * Anything else is left to Pairing::pair(), which finds no such code.
     */
    public static function arm(#[SensitiveParameter] string $code): void
    {
        if (! self::enabled() || ! hash_equals(self::CODE, $code)) {
            return;
        }

        CurrentTenant::run(PosDemo::TENANT_ID, function () use ($code): void {
            $counter = Counter::query()
                ->where('number', PosDemo::COUNTER['number'])
                ->where('active', true)
                ->whereHas('outlet', fn ($outlets) => $outlets->where('code', PosDemo::OUTLET['code'])->where('active', true))
                ->first();

            if ($counter === null) {
                return;
            }

            DB::transaction(function () use ($counter, $code): void {
                foreach ($counter->devices()->whereNull('revoked_at')->get() as $device) {
                    $device->revoke();
                }

                // The code's hash is unique, so the row an earlier pairing used goes before the new one.
                DevicePairing::query()->withoutGlobalScope('tenant')->where('code_hash', PairingCode::hash($code))->delete();
                DevicePairing::query()->forceCreate([
                    'outlet_id' => $counter->outlet_id,
                    'counter_id' => $counter->id,
                    'code_hash' => PairingCode::hash($code),
                    'expires_at' => now()->addMinutes(PairingCode::LIFETIME_MINUTES),
                ]);
            });
        });
    }
}
