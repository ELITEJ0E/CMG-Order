<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * At the end of each day, by tier, the members holding it and the points they
 * hold unredeemed (step 18): Points Outstanding and Members by Tier. No outlet:
 * a balance belongs to the member, not to an outlet.
 */
class DailyPointsOutstandingByTier extends WarehouseModel
{
    protected $table = 'marts.mart_daily_points_outstanding_by_tier';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'members' => 'integer',
            'points_outstanding' => 'integer',
        ];
    }
}
