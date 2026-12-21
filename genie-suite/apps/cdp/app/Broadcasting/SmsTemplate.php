<?php

namespace App\Broadcasting;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Staff's SMS text, reused across Broadcasts, from the midfi (slice 9). Prototype v1.1 writes each message's SMS in it
 * and has no templates, so K10 retired their pages: the rows stay for the Broadcasts that name them and the Change
 * Log's names, and nothing writes them.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $body with `{brand}` for the Tenant's name; see BroadcastText
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SmsTemplate extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }
}
