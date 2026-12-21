<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A POST under its `Idempotency-Key`, and the response it got, kept for 72 hours (plan C7) so a retry gets the same
 * answer and has no further effect. Keys are per Tenant. App\Http\Api\RequireIdempotencyKey.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $key
 * @property string $request_hash
 * @property int|null $response_status null while the first request is still running
 * @property string|null $response_content_type
 * @property string|null $response_body
 * @property Carbon $created_at
 * @property Carbon|null $completed_at
 */
final class IdempotencyKey extends Model
{
    use BelongsToTenant;
    use MassPrunable;

    public const KEEP_HOURS = 72;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'response_status' => 'integer',
            'created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')->where('created_at', '<', now()->subHours(self::KEEP_HOURS));
    }
}
