<?php

namespace App\Customer\Otp;

use App\Customer\CustomerModel;
use App\Customer\Members\MalaysianPhone;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Support\Carbon;

/**
 * A one-time code sent to a phone to authorise one action (ADR-030). Only the code's HMAC is kept. It
 * works once, for OtpChallenges::TTL_MINUTES and OtpChallenges::MAX_ATTEMPTS tries, and a newer challenge for the
 * same phone and purpose ends it. Kept for a day.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $phone normalised
 * @property string|null $member_id none for a Sign-in to a phone that is no Member's yet
 * @property OtpPurpose $purpose
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon $created_at
 */
class OtpChallenge extends CustomerModel
{
    use BelongsToTenant;
    use HasUuids;
    use MassPrunable;

    public const KEEP_HOURS = 24;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * The phone as the customer is shown it: its last four digits only, e.g. "••• 6789".
     */
    public static function mask(string $phone): string
    {
        return MalaysianPhone::mask($phone);
    }

    /**
     * Not used, ended, out of tries or expired.
     */
    public function isOpen(): bool
    {
        return $this->used_at === null && $this->attempts < OtpChallenges::MAX_ATTEMPTS && $this->expires_at->isFuture();
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScope('tenant')->where('created_at', '<', now()->subHours(self::KEEP_HOURS));
    }
}
