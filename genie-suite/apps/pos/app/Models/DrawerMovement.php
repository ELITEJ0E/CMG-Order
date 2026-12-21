<?php

namespace App\Models;

use App\Domain\Drawer\MovementKind;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of a drawer session's log, projected from its document (App\Sync\DrawerStore): named by the command that
 * made it. The amount, in sen, is never negative: its kind says which way the cash went.
 *
 * @property string $drawer_session_id
 * @property string $command_id
 * @property int $tenant_id
 * @property int $position
 * @property MovementKind $kind
 * @property int $amount
 * @property string|null $reason
 * @property string $staff_id
 * @property string|null $approved_by
 * @property Carbon $occurred_at
 */
final class DrawerMovement extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    /** Keyed by (drawer_session_id, command_id): written only by App\Sync\DrawerStore, whole with its session. */
    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'position' => 'integer',
            'kind' => MovementKind::class,
            'amount' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }
}
