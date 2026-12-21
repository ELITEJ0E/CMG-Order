<?php

namespace App\Models;

use App\Domain\Sync\FlagCode;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something a till did that the server's records disagree with, applied and kept for the Back Office to review
 * (ADR-050): a stale price, a bill that differs, a deactivated staff member, a duplicate number.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $order_id
 * @property string $command_id the command that raised it
 * @property FlagCode $code
 * @property array<string, mixed> $detail
 * @property Carbon $created_at
 */
final class OrderFlag extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'code' => FlagCode::class, 'detail' => 'array', 'created_at' => 'datetime'];
    }
}
