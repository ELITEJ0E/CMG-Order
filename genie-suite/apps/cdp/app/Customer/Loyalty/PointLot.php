<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Points credited together, by an earning or an adjustment, and what is left of them. Spending and expiry take
 * from the lots that expire first (D3). The lots' remaining points add up to the balance when it is positive, and
 * to nothing when it is not: an earning that pays back a debt (D7) credits a lot only with what is left over.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property int $point_entry_id
 * @property string|null $pos_order_id
 * @property int $points
 * @property int $remaining
 * @property Carbon|null $expires_on
 * @property Carbon $created_at
 */
class PointLot extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'remaining' => 'integer',
            'expires_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Lots with points left, the first to expire first, and those that never expire last.
     *
     * @param  Builder<PointLot>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('remaining', '>', 0)->orderByRaw('expires_on asc nulls last')->orderBy('id');
    }
}
