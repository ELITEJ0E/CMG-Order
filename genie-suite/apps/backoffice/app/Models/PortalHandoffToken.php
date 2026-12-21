<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Portal-side view of the shared `portal_handoff_tokens` table (owned/migrated by
 * the API, but readable here because all apps share the `genie` database).
 *
 * The portal redeems a one-time token issued during landing onboarding to
 * auto-login the new owner — without calling the API, so portal login never
 * depends on API availability.
 */
class PortalHandoffToken extends Model
{
    protected $table = 'portal_handoff_tokens';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    /**
     * Atomically redeem a plaintext token exactly once. Returns the owner's user
     * id, or null if the token is unknown, expired, or already consumed.
     */
    public static function redeemUserId(string $plain): ?int
    {
        $hash = hash('sha256', $plain);
        $now = Carbon::now();

        return DB::transaction(function () use ($hash, $now): ?int {
            $token = self::query()
                ->where('token_hash', $hash)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return null;
            }

            // Set directly (not mass-assigned) to mark the token consumed.
            $token->consumed_at = $now;
            $token->save();

            return (int) $token->user_id;
        });
    }
}
