<?php

namespace App\Customer\Moments;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A Member's rhythm, as their POS Orders now stand (slice 10, D13): kept by Rhythms whenever one of their orders
 * changes, and rebuilt from the orders by rhythms:rebuild.
 *
 * @property string $member_id
 * @property int $tenant_id
 * @property int $days_visited
 * @property Carbon $first_visit_on
 * @property Carbon $last_visit_on
 * @property string|null $usual_gap_days
 * @property Carbon|null $lapses_on
 * @property int $visits orders not voided (slice 15, D5)
 * @property int $spent in sen, what those orders collected less what was refunded
 * @property Carbon $updated_at
 */
class MemberRhythm extends CustomerModel
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    protected $primaryKey = 'member_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'days_visited' => 'integer',
            'first_visit_on' => 'date',
            'last_visit_on' => 'date',
            'visits' => 'integer',
            'spent' => 'integer',
            'lapses_on' => 'date',
        ];
    }
}
