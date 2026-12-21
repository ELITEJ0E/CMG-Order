<?php

namespace App\Home;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A record a person opened, for Home's Jump Back In (HITL 3 group A, A5): read and written only by RecentRecords.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property RecordType $type
 * @property int $record_id
 * @property Carbon $opened_at
 */
class RecentRecord extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => RecordType::class, 'opened_at' => 'datetime'];
    }
}
