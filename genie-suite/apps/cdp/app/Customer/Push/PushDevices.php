<?php

namespace App\Customer\Push;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The phones the mobile app registers for its Members (slice 9c, D7, D20), for the rest of the Customer API. Tokens
 * never leave it.
 */
final class PushDevices
{
    /** A phone the app has not sent its token from for this long is set inactive by the weekly job (D20). */
    public const int STALE_AFTER_DAYS = 60;

    /**
     * Records the token the app sent from a phone, as the Member signed in on it now: a phone that signed in as
     * another Member moves to this one. It is active from now, whatever it was. The same token kept under another
     * device ID is the same phone, under an ID the app has since replaced, and is dropped.
     *
     * @throws InvalidArgumentException when the provider and environment do not fit the platform
     */
    public function register(Member $member, string $deviceId, DevicePlatform $platform, DeviceProvider $provider, string $token, ?ApnsEnvironment $environment): PushDevice
    {
        if ($platform === DevicePlatform::Android && $provider !== DeviceProvider::Fcm) {
            throw new InvalidArgumentException('An Android phone\'s token is always FCM\'s.');
        }

        if (($provider === DeviceProvider::Apns) !== ($environment !== null)) {
            throw new InvalidArgumentException('An APNs token needs its environment, and only an APNs token has one.');
        }

        return CustomerDatabase::transaction(function () use ($member, $deviceId, $platform, $provider, $token, $environment): PushDevice {
            CustomerDatabase::lockFor("push-device:{$member->tenant_id}:{$provider->value}:{$token}");
            CustomerDatabase::lockFor("push-device:{$member->tenant_id}:{$deviceId}");

            PushDevice::query()->where('provider', $provider->value)->where('token', $token)->where('device_id', '!=', $deviceId)->delete();

            $device = PushDevice::query()->firstOrNew(['device_id' => $deviceId]);
            $device->fill([
                'member_id' => $member->id,
                'platform' => $platform,
                'provider' => $provider,
                'environment' => $environment,
                'token' => $token,
                'last_active_at' => now(),
                'inactive_at' => null,
                'inactive_reason' => null,
            ])->save();

            return $device;
        });
    }

    /**
     * The Member signed out of the app on the phone: it gets no push until someone signs in on it again. A phone that
     * is not theirs, or not known, is left alone.
     */
    public function signOut(Member $member, string $deviceId): void
    {
        PushDevice::query()->where('member_id', $member->id)->where('device_id', $deviceId)->active()
            ->update(['inactive_at' => now(), 'inactive_reason' => InactiveReason::SignedOut->value, 'updated_at' => now()]);
    }

    /**
     * Each Member's active phones, by Member ID.
     *
     * @param  list<string>  $memberIds
     * @return Collection<string, Collection<int, PushDevice>>
     */
    public function activeFor(array $memberIds): Collection
    {
        return PushDevice::query()->whereIn('member_id', $memberIds)->active()->orderBy('id')->get()->groupBy('member_id');
    }

    /**
     * How many active phones each Member has, by Member ID; a Member with none is left out.
     *
     * @param  list<string>  $memberIds
     * @return array<string, int>
     */
    public function counts(array $memberIds): array
    {
        return PushDevice::query()->whereIn('member_id', $memberIds)->active()
            ->groupBy('member_id')->selectRaw('member_id, count(*) as devices')
            ->pluck('devices', 'member_id')->map(fn ($devices): int => (int) $devices)->all();
    }

    /**
     * Sets inactive the phones whose tokens a provider said are no longer valid.
     *
     * @param  list<int>  $deviceIds
     */
    public function rejected(array $deviceIds): void
    {
        if ($deviceIds !== []) {
            PushDevice::query()->whereKey($deviceIds)->active()
                ->update(['inactive_at' => now(), 'inactive_reason' => InactiveReason::Rejected->value, 'updated_at' => now()]);
        }
    }

    /**
     * Sets inactive, at every Tenant, the phones not heard from for STALE_AFTER_DAYS or more (D20).
     *
     * @return int the phones set inactive
     */
    public static function inactivateStale(): int
    {
        return PushDevice::query()->withoutGlobalScope('tenant')->active()
            ->where('last_active_at', '<=', now()->subDays(self::STALE_AFTER_DAYS))
            ->update(['inactive_at' => now(), 'inactive_reason' => InactiveReason::Stale->value, 'updated_at' => now()]);
    }
}
