<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-time handoff token for auto-login into the portal after onboarding.
 *
 * Flow:
 *   1. API issues a token for a user  -> issueFor()  (returns plaintext once)
 *   2. Browser is redirected to the portal with the plaintext token
 *   3. Portal redeems it              -> redeem()    (single use, time-bounded)
 */
#[Fillable(['user_id', 'token_hash', 'expires_at', 'consumed_at'])]
class PortalHandoffToken extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a new token for a user. Returns the PLAINTEXT token (shown once).
     */
    public static function issueFor(User $user, int $ttlSeconds = 120): string
    {
        $plain = Str::random(64);

        self::create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $plain),
            'expires_at' => Carbon::now()->addSeconds($ttlSeconds),
        ]);

        return $plain;
    }

    /**
     * Redeem a plaintext token exactly once. Returns the User or null if the
     * token is unknown, expired, or already consumed.
     *
     * Uses a conditional UPDATE to atomically consume, preventing double-use
     * from concurrent requests.
     */
    public static function redeem(string $plain): ?User
    {
        $hash = hash('sha256', $plain);
        $now = Carbon::now();

        return DB::transaction(function () use ($hash, $now): ?User {
            $token = self::query()
                ->where('token_hash', $hash)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return null;
            }

            $token->update(['consumed_at' => $now]);

            return $token->user;
        });
    }
}
