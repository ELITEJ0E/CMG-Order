<?php

namespace App\Home;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Setup Guide step a Tenant's staff marked done by hand, or skipped (CDP hi-fi `setup.html`): read and written only
 * by SetupGuide.
 *
 * @property int $id
 * @property int $tenant_id
 * @property SetupStep $step
 * @property int $ticked_by
 * @property Carbon $created_at
 */
class SetupTick extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['step' => SetupStep::class];
    }
}
