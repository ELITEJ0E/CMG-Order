<?php

namespace App\Customer\Changes;

use App\Customer\CustomerModel;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One staff change in the CDP's change log (HITL 64): who did what, in which area, to which record, and what changed.
 * Rows are only ever added; the database refuses an update or a delete. Personal data stays out: a Member is named by
 * their Member ID, and Member edits stay in their own audit trail (MemberAudit). A retired area's rows stay in the
 * table, as every row does, but are read no more: the log reads only the areas it has (Change Tier's, HITL 64).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property ChangeArea $area
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $subject_name the record's name as it was: a Voucher's, a Segment's, a Member's ID
 * @property list<array{field: string, before: mixed, after: mixed}> $details
 * @property Carbon|null $applies_from
 * @property Carbon $recorded_at
 * @property-read User|null $user
 */
class ChangeLogEntry extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'change_log';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::addGlobalScope('areas', fn (Builder $query) => $query->whereIn('area', array_column(ChangeArea::cases(), 'value')));
    }

    protected function casts(): array
    {
        return [
            'area' => ChangeArea::class,
            'details' => 'array',
            'applies_from' => 'date:Y-m-d',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
