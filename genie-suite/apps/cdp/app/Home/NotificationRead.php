<?php

namespace App\Home;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The alerts a person had in front of them when they last opened the notifications: read and written only by
 * Notifications.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property list<string> $seen the alerts' IDs
 * @property Carbon $read_at
 */
class NotificationRead extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen' => 'array', 'read_at' => 'datetime'];
    }
}
