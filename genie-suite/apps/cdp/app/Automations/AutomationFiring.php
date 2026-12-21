<?php

namespace App\Automations;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An Automation's one look at a Member Moment that fell due (slice 10; K8a): fired, or skipped and why. It never
 * changes, and an Automation considers a Moment once. A near-tier firing has no Moment; its occasion is the tier.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $automation_id
 * @property int $automation_run_id
 * @property int|null $moment_id the Customer API's Member Moment, null for near tier
 * @property string $member_id
 * @property Carbon $occurred_on
 * @property string|null $occasion what its once rule counts once: a birthday's year, a tier
 * @property AutomationSkip|null $skipped null when it fired
 * @property Carbon $fired_at
 */
class AutomationFiring extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'skipped' => AutomationSkip::class, 'fired_at' => 'datetime'];
    }

    /**
     * Those it fired, not skipped.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFired(Builder $query): void
    {
        $query->whereNull('skipped');
    }
}
