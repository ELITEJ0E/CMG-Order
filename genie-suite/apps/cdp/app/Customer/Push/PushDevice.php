<?php

namespace App\Customer\Push;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A phone where a Member uses the mobile app, with its push token (slice 9c, D7). The app sends it at sign-in, when
 * the provider gives it a new token, and monthly in the background; a phone not heard from for 60 days is set
 * inactive by the weekly job (D20). Only an active phone is pushed to.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property string $device_id
 * @property DevicePlatform $platform
 * @property DeviceProvider $provider
 * @property ApnsEnvironment|null $environment
 * @property string $token
 * @property Carbon $last_active_at
 * @property Carbon|null $inactive_at
 * @property InactiveReason|null $inactive_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PushDevice extends CustomerModel
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'provider' => DeviceProvider::class,
            'environment' => ApnsEnvironment::class,
            'inactive_reason' => InactiveReason::class,
            'last_active_at' => 'datetime',
            'inactive_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->inactive_at === null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('inactive_at');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
