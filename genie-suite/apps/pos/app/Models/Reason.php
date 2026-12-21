<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Reason\ReasonKind;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One reason a device offers for an action ("Customer changed mind" for a cancel), one of the Tenant's. A record of
 * the action keeps the text, so changing it later changes no history.
 *
 * @property string $id
 * @property int $tenant_id
 * @property ReasonKind $kind
 * @property string $text unique in its kind
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Reason extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = ['kind', 'text', 'sort', 'active'];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'kind' => ReasonKind::class, 'sort' => 'integer', 'active' => 'boolean'];
    }
}
