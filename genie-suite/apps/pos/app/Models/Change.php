<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of an outlet's change feed (App\Sync\ChangeFeed): a record's document after a change, numbered from 1 per
 * outlet with no gaps. Pruned after KEEP_DAYS: a device whose cursor is older starts again from a snapshot.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property int $number
 * @property string $record_type "order"
 * @property string $record_id
 * @property array<string, mixed> $document
 * @property string|null $command_id
 * @property Carbon $created_at
 */
final class Change extends Model
{
    use BelongsToTenant;
    use MassPrunable;

    public const KEEP_DAYS = 14;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'number' => 'integer', 'document' => 'array', 'created_at' => 'datetime'];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
