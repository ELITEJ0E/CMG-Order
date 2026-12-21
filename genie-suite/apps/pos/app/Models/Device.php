<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tablet paired to a counter. Its token (DeviceToken) is its credential on the terminal API; only the token's hash
 * is kept. Revoking it stops the token at once.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $name
 * @property string $token_hash
 * @property Carbon $paired_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 * @property string|null $app_version
 * @property string|null $platform
 * @property int $last_sequence the sequence of the last command the server took from it (App\Sync\CommandProcessor)
 * @property string|null $training_session_id its open training session, if any (B15): the mode its commands are applied in
 * @property-read Outlet $outlet
 * @property-read Counter $counter
 */
final class Device extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['name', 'app_version', 'platform'];

    protected $hidden = ['token_hash'];

    protected $attributes = ['last_sequence' => 0];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'last_sequence' => 'integer',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Counter, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function revoke(): void
    {
        if (! $this->isRevoked()) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }
}
